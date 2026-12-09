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
 * "Offer in the catalogue" in a course (Prov-Curso-ofrecer, -fuera): its traffic light, Prepare, Offer or Withdraw,
 * and which clients see it. A course outside the shared category says where it is and how to offer it.
 *
 * The page is in the context of the course, outside the panel: the root carries .tpm-panel itself. Offer and Withdraw
 * post to urls.action with offer=<id> or withdraw=<id> and sesskey. Shape of $data:
 * - course (array): id, fullname, categoryname, blockers, warnings, offerstate, durationminutes, lang, editurl and
 *   canprepare, as a course of output/origin/courses;
 * - incategory (bool): it is inside the shared category or one of its subcategories;
 * - sharedname (string): name of the shared category, '' when there is none;
 * - since (int): since when it is offered, 0 if unknown; launches30 (?int);
 * - clients (array[]): the clients that are not revoked, each with name (string), state (client::get_state()), sees
 *   (bool), scope (all or selection) and url (string|moodle_url: its "What it can see");
 * - langs (array): code => name, for "Prepare";
 * - urls (array): action, courses (the list of the provider), settings (Provider › Settings, '' without permission)
 *   and prepare (page of "Prepare" without JavaScript);
 * - sesskey (string).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_page implements named_templatable, renderable {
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
        return 'local_tresipuntmarket/origin_course_page';
    }

    /**
     * URL as a string.
     *
     * @param mixed $url URL
     * @return string
     */
    private static function out($url): string {
        return $url instanceof moodle_url ? $url->out(false) : (string) $url;
    }

    /**
     * Who sees the course: each client with an icon and why.
     *
     * @param array $clients Clients, see the class comment
     * @param bool $offered Whether the course is offered
     * @return array{list: array, visible: int, active: int}
     */
    private function clients(array $clients, bool $offered): array {
        $c = helper::COMPONENT;
        $list = [];
        $visible = 0;
        $active = 0;
        foreach ($clients as $client) {
            $client = (array) $client;
            $state = in_array($client['state'] ?? '', helper::CLIENT_STATES) ? $client['state'] : 'active';
            if ($state === 'revoked') {
                continue;
            }
            $sees = $offered && !empty($client['sees']) && in_array($state, ['active', 'pending']);
            if ($state === 'active') {
                $active++;
                if ($sees) {
                    $visible++;
                }
            }
            $selection = ($client['scope'] ?? 'all') === 'selection';
            if (in_array($state, ['suspended', 'expired'])) {
                $text = get_string('origin_course_notsees_' . $state, $c);
                $icon = 'paused';
            } else if (!$offered) {
                $text = get_string('origin_course_notsees_offer', $c);
                $icon = 'paused';
            } else if ($sees) {
                $text = get_string('origin_course_sees_' . ($selection ? 'selection' : 'all'), $c);
                $icon = 'yes';
            } else {
                $text = get_string('origin_course_notsees_selection', $c);
                $icon = 'no';
            }
            $list[] = [
                'name' => (string) ($client['name'] ?? ''),
                'statelabel' => get_string('origin_state_' . $state, $c),
                'text' => $text,
                'isyes' => $icon === 'yes',
                'isno' => $icon === 'no',
                'ispaused' => $icon === 'paused',
                'scopeurl' => $offered && $selection && !$sees && in_array($state, ['active', 'pending'])
                    ? self::out($client['url'] ?? '') : '',
            ];
        }
        return ['list' => $list, 'visible' => $visible, 'active' => $active];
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
        $course = (array) ($d['course'] ?? []);
        $id = (int) ($course['id'] ?? 0);
        $urls = $d['urls'] ?? [];
        $shared = (string) ($d['sharedname'] ?? '');

        if (empty($d['incategory'])) {
            return [
                'outside' => true,
                'inside' => false,
                'outsidetext' => $shared === '' ? get_string('origin_course_noshared', $c)
                    : get_string('origin_course_outside', $c, (object) [
                        'category' => (string) ($course['categoryname'] ?? ''),
                        'shared' => $shared,
                    ]),
                'editurl' => self::out($course['editurl'] ?? ''),
                'settingsurl' => self::out($urls['settings'] ?? ''),
            ];
        }

        $state = in_array($course['offerstate'] ?? '', ['offered', 'withdrawn', 'notoffered'])
            ? $course['offerstate'] : 'notoffered';
        $offered = $state === 'offered';
        $blockers = (array) ($course['blockers'] ?? []);
        $readiness = helper::readiness($blockers, (array) ($course['warnings'] ?? []));
        $readiness['badge'] = helper::badge($readiness['level'], $readiness['badge']['label'], true);
        $who = $this->clients($d['clients'] ?? [], $offered);
        $canmanage = !empty($course['canprepare']);
        $canprepare = $canmanage && $readiness['needsprepare'];
        $since = (int) ($d['since'] ?? 0);
        $launches = isset($d['launches30']) ? (int) $d['launches30'] : null;
        $name = (string) ($course['fullname'] ?? '');

        return [
            'outside' => false,
            'inside' => true,
            'id' => $id,
            'readiness' => $readiness,
            'statebadge' => helper::badge($state, '', true),
            'canprepare' => $canprepare,
            'prepareurl' => self::out($urls['prepare'] ?? ''),
            'preparejson' => $canprepare ? helper::json(course_prepare::item($course)) : '',
            'canoffer' => $canmanage && !$offered && !in_array('notpublished', $blockers),
            'canwithdraw' => $canmanage && $offered,
            'withdrawask' => [
                'title' => get_string('origin_courses_withdraw_title', $c, $name),
                'question' => get_string('origin_courses_withdraw_question', $c),
                'label' => get_string('origin_courses_withdraw', $c),
            ],
            'offeredtext' => $offered ? get_string('origin_course_offered_since', $c, (object) [
                'date' => $since ? helper::date($since) : '—',
                'launches' => helper::figure($launches),
            ]) : '',
            'clients' => $who['list'],
            'hasclients' => !empty($who['list']),
            'whosees' => get_string('origin_course_whosees_count', $c, (object) [
                'visible' => $who['visible'],
                'total' => $who['active'],
            ]),
            'langsjson' => helper::json(course_prepare::langs((array) ($d['langs'] ?? []), '')),
            'actionurl' => self::out($urls['action'] ?? ''),
            'coursesurl' => self::out($urls['courses'] ?? ''),
            'sesskey' => (string) ($d['sesskey'] ?? ''),
        ];
    }
}
