<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_tresipuntmarket\output\origin;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use moodle_url;

/**
 * Provider › Offered courses (Prov-Cursos, Prov-Movil-cursos): the courses of the shared category with their traffic
 * light ("Ready for the catalogue", with the detail unfolded under the row), their state in the offer, who sees them
 * and their launches; the filters, the search, the pagination and the actions on several courses.
 *
 * The page is one form (id tpm-origin-courses-form) that posts to urls.action with sesskey: offer=<id>,
 * withdraw=<id>, or batch=offer|withdraw with courseids[]. "Prepare" opens origin_course_prepare in a modal
 * (origin_courses) and, without JavaScript, goes to urls.prepare with ?id=. Shape of $data:
 * - category (?array): the shared category, with name (string) and subcount (int); null when there is none;
 * - courses (array[]): the page, each with id (int), fullname (string), categoryname (string), imageurl (?string),
 *   viewurl and editurl (string|moodle_url: the course and its settings), blockers and warnings (codes of
 *   helper::BLOCKERS and helper::WARNINGS, course_readiness), offerstate (offered, withdrawn or notoffered),
 *   visibleto (int, active clients that see it), launches30 (?int), durationminutes (?int), lang (string) and
 *   canprepare (bool: the permissions of the course allow it);
 * - activeclients (int): active clients, for "1 of 2 clients" (Decision 7: only the active ones count);
 * - counts (array): all, offered, notready and withdrawn;
 * - filter (string): '', offered, notready or withdrawn; search (string);
 * - from, to and total (int): for "Showing 1–8 of 28 courses";
 * - langs (array): code => name, for "Prepare";
 * - cansetup (bool): moodle/site:config, for the state without a shared category;
 * - urls (array): page, action, coursepage (origin_course.php), prepare (page of "Prepare" without JavaScript),
 *   setup and settings;
 * - sesskey (string) and pagination (string, HTML of the paging bar).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class courses implements named_templatable, renderable {
    /** @var string[] Filter chips, in order ('' is "All"). */
    public const FILTERS = ['', 'offered', 'notready', 'withdrawn'];

    /** @var array Data, see the class comment. */
    private array $data;

    /**
     * Constructor.
     *
     * @param array $data Data, see the class comment
     */
    public function __construct(array $data) {
        $this->data = $data;
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/origin_courses';
    }

    /**
     * URL as a string, with parameters.
     *
     * @param string $key Key of $data['urls']
     * @param array $params Parameters
     * @return string
     */
    private function url(string $key, array $params = []): string {
        $url = $this->data['urls'][$key] ?? '';
        if ($url === '' || $url === null) {
            return '';
        }
        $url = new moodle_url($url instanceof moodle_url ? $url : (string) $url);
        $url->params($params);
        return $url->out(false);
    }

    /**
     * One course of the list.
     *
     * @param array $course Course, see the class comment
     * @param int $active Active clients
     * @return array
     */
    private function row(array $course, int $active): array {
        $c = helper::COMPONENT;
        $id = (int) $course['id'];
        $name = (string) $course['fullname'];
        $state = in_array($course['offerstate'] ?? '', ['offered', 'withdrawn', 'notoffered'])
            ? $course['offerstate'] : 'notoffered';
        $blockers = (array) ($course['blockers'] ?? []);
        $readiness = helper::readiness($blockers, (array) ($course['warnings'] ?? []));
        $seen = helper::seen_by($state, (int) ($course['visibleto'] ?? 0), $active);
        $canprepare = !empty($course['canprepare']) && $readiness['needsprepare'];
        $view = $course['viewurl'] ?? '';
        $published = !in_array('notpublished', $blockers);

        return [
            'id' => $id,
            'name' => $name,
            'categoryname' => (string) ($course['categoryname'] ?? ''),
            'imageurl' => (string) ($course['imageurl'] ?? ''),
            'pageurl' => $this->url('coursepage', ['id' => $id]),
            'viewurl' => $view instanceof moodle_url ? $view->out(false) : (string) $view,
            'readiness' => $readiness,
            'level' => $readiness['level'],
            'statebadge' => helper::badge($state),
            'offerstate' => $state,
            'seenby' => $seen['text'],
            'nobody' => $seen['nobody'],
            'launches' => helper::figure(isset($course['launches30']) ? (int) $course['launches30'] : null),
            'canprepare' => $canprepare,
            'prepareurl' => $this->url('prepare', ['id' => $id]),
            'preparejson' => $canprepare ? helper::json(course_prepare::item($course)) : '',
            'canoffer' => !empty($course['canprepare']) && $state !== 'offered' && $published,
            'canwithdraw' => !empty($course['canprepare']) && $state === 'offered',
            'withdrawask' => [
                'title' => get_string('origin_courses_withdraw_title', $c, $name),
                'question' => get_string('origin_courses_withdraw_question', $c),
                'label' => get_string('origin_courses_withdraw', $c),
            ],
            'selectlabel' => get_string('origin_courses_select', $c, $name),
            'detaillabel' => get_string('origin_courses_detail', $c, $name),
            'openlabel' => get_string('origin_courses_open', $c, $name),
            'preparelabel' => get_string('origin_courses_prepare_of', $c, $name),
        ];
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $c = helper::COMPONENT;
        $d = $this->data;
        $category = $d['category'] ?? null;
        $counts = ($d['counts'] ?? []) + ['all' => 0, 'offered' => 0, 'notready' => 0, 'withdrawn' => 0];
        $filter = in_array($d['filter'] ?? '', self::FILTERS) ? (string) ($d['filter'] ?? '') : '';
        $search = trim((string) ($d['search'] ?? ''));
        $active = (int) ($d['activeclients'] ?? 0);

        $chips = [];
        foreach (self::FILTERS as $key) {
            $chips[] = [
                'label' => get_string('origin_courses_filter_' . ($key ?: 'all'), $c),
                'count' => (int) $counts[$key ?: 'all'],
                'url' => $this->url('page', array_filter(['filter' => $key, 'q' => $search])),
                'active' => $key === $filter,
            ];
        }

        $rows = [];
        foreach ($d['courses'] ?? [] as $course) {
            $rows[] = $this->row((array) $course, $active);
        }

        $nocategory = empty($category);
        $empty = !$nocategory && !(int) $counts['all'];
        $hasrows = !empty($rows);
        return [
            'nocategory' => $nocategory,
            'empty' => $empty,
            'haslist' => !$nocategory && !$empty,
            'intro' => $nocategory ? '' : get_string('origin_courses_intro', $c, (object) [
                'category' => (string) $category['name'],
                'subcount' => (int) ($category['subcount'] ?? 0),
            ]),
            'emptytext' => $empty ? get_string('origin_courses_empty', $c, (string) $category['name']) : '',
            'cansetup' => !empty($d['cansetup']),
            'chips' => $chips,
            'search' => $search,
            'filter' => $filter,
            'rows' => $rows,
            'hasrows' => $hasrows,
            'showing' => $hasrows ? get_string('origin_courses_showing', $c, (object) [
                'from' => (int) ($d['from'] ?? 1),
                'to' => (int) ($d['to'] ?? count($rows)),
                'total' => (int) ($d['total'] ?? count($rows)),
            ]) : '',
            'pagination' => (string) ($d['pagination'] ?? ''),
            'langsjson' => helper::json(course_prepare::langs((array) ($d['langs'] ?? []), '')),
            'pageurl' => (new moodle_url($this->url('page') ?: '/'))->out_omit_querystring(),
            'actionurl' => $this->url('action'),
            'setupurl' => $this->url('setup'),
            'settingsurl' => $this->url('settings'),
            'sesskey' => (string) ($d['sesskey'] ?? ''),
        ];
    }
}
