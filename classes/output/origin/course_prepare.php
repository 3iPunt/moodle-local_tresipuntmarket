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
 * "Prepare" one course or several (Prov-Preparar-curso, Prov-Preparar-curso-lote): only what each one lacks, what
 * needs a piece of data (duration and language) and what it cannot do on its own (image and summary).
 *
 * A plain form that posts to the page of the courses with action=prepare, sesskey and, for each course, courseids[],
 * makevisible[<id>] (1 when ticked), hours[<id>], minutes[<id>] and, for one course, lang[<id>]. origin_courses opens it
 * in a modal from the data of each row (data-prepare, see item()); without JavaScript "Prepare" goes to a page that
 * draws it. Shape of $data:
 * - courses (array[]): each as item() takes it;
 * - langs (array): code => name of the installed languages;
 * - actionurl (string|moodle_url) and sesskey (string).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_prepare implements named_templatable, renderable {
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
        return 'local_tresipuntmarket/origin_course_prepare';
    }

    /**
     * What one course needs, for the form and for data-prepare.
     *
     * @param array $course id (int), fullname (string), blockers and warnings (codes of helper::BLOCKERS and
     *     helper::WARNINGS), durationminutes (?int), lang (string, '' when not set) and editurl (string|moodle_url,
     *     its settings)
     * @return array
     */
    public static function item(array $course): array {
        $c = helper::COMPONENT;
        $blockers = (array) ($course['blockers'] ?? []);
        $warnings = (array) ($course['warnings'] ?? []);
        $minutes = isset($course['durationminutes']) ? (int) $course['durationminutes'] : null;
        $name = (string) ($course['fullname'] ?? '');

        $missing = [];
        foreach (['noimage', 'nosummary', 'noactivities'] as $code) {
            if (in_array($code, $warnings)) {
                $missing[] = get_string('origin_courseprep_missing_' . $code, $c);
            }
        }
        $publish = in_array('notpublished', $blockers);
        $makevisible = in_array('notvisible', $blockers);
        $editurl = $course['editurl'] ?? '';

        return [
            'id' => (int) ($course['id'] ?? 0),
            'name' => $name,
            'publish' => $publish,
            'makevisible' => $makevisible,
            'nothing' => !$publish && !$makevisible,
            'needsduration' => $minutes === null || $minutes <= 0,
            'hours' => $minutes ? intdiv($minutes, 60) : '',
            'minutes' => $minutes ? $minutes % 60 : '',
            'duration' => $minutes ? get_string('origin_courseprep_duration_value', $c, (object) [
                'h' => intdiv($minutes, 60),
                'min' => $minutes % 60,
            ]) : '',
            'lang' => (string) ($course['lang'] ?? ''),
            'missing' => implode(' ', $missing),
            'hasmissing' => !empty($missing),
            'editurl' => $editurl instanceof moodle_url ? $editurl->out(false) : (string) $editurl,
            'hourslabel' => get_string('origin_courseprep_hours_of', $c, $name),
            'minuteslabel' => get_string('origin_courseprep_minutes_of', $c, $name),
        ];
    }

    /**
     * Languages for the select, with the one of the course chosen.
     *
     * @param array $langs Code => name
     * @param string $current Code of the course, '' when not set
     * @return array
     */
    public static function langs(array $langs, string $current): array {
        $list = [['value' => '', 'label' => get_string('origin_courseprep_lang_none', helper::COMPONENT),
            'selected' => $current === '']];
        foreach ($langs as $code => $name) {
            $list[] = ['value' => (string) $code, 'label' => (string) $name, 'selected' => (string) $code === $current];
        }
        return $list;
    }

    /**
     * Context without a renderer. origin_courses builds the same one in the browser.
     *
     * @return array
     */
    public function export(): array {
        $c = helper::COMPONENT;
        $d = $this->data;
        $courses = [];
        foreach ($d['courses'] ?? [] as $course) {
            $item = isset($course['needsduration']) ? (array) $course : self::item((array) $course);
            $item['langs'] = self::langs((array) ($d['langs'] ?? []), $item['lang']);
            $courses[] = $item;
        }
        $count = count($courses);
        $single = $count === 1;
        $url = $d['actionurl'] ?? '';
        return [
            'single' => $single,
            'many' => !$single,
            'title' => $single ? get_string('origin_courseprep_title_one', $c, $courses[0]['name'])
                : get_string('origin_courseprep_title_many', $c, $count),
            'submitlabel' => $single ? get_string('origin_courseprep_submit', $c)
                : get_string('origin_courseprep_submit_many', $c, $count),
            'courses' => $courses,
            'course' => $single ? $courses[0] : null,
            'count' => $count,
            'actionurl' => $url instanceof moodle_url ? $url->out(false) : (string) $url,
            'sesskey' => (string) ($d['sesskey'] ?? ''),
        ];
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return $this->export();
    }
}
