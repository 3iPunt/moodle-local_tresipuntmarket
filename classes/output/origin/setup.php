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
 * "Prepare this site" and "Review and repair the settings", on their own page (Prov-Preparar, Prov-Reparar): only
 * what is missing or has changed, what stays as it is and the warning that settings of the whole site change.
 *
 * Shape of $data:
 * - mode (string): prepare or repair;
 * - cansetup (bool): the user has moodle/site:config; without it there is no button, only a note;
 * - steps (array[]): the steps of site_setup::get_steps(), each with id, label and reason (strings), ok (bool),
 *   optional (bool) and, in repair, fix (string, what will be done; "It will be set as it was" by default). Prepare
 *   lists the mandatory ones that are not ok; repair, the ones that are not ok. The technical name of each step comes
 *   from the string origin_setup_tech_<id>, when it exists;
 * - formhtml (string, optional, prepare): the moodleform with the category, the optional boxes and the buttons
 *   (origin_setup_form). Without it, the page draws its own form with "Prepare" or "Repair";
 * - preparedon (int, repair): time of the last preparation or repair (origin_prepared), 0 if unknown;
 * - urls (array): cancel (the summary) and action (where the own form posts: action=prepare or action=repair);
 * - sesskey (string): for the own form.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup implements named_templatable, renderable {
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
        return 'local_tresipuntmarket/origin_setup';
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
        $repair = ($d['mode'] ?? 'prepare') === 'repair';
        $urls = array_map(fn($u) => $u instanceof moodle_url ? $u->out(false) : (string) $u, $d['urls'] ?? []);

        $todo = [];
        $fine = [];
        $technical = [];
        foreach ($d['steps'] ?? [] as $step) {
            $step = (array) $step;
            $ok = !empty($step['ok']);
            $optional = !empty($step['optional']);
            if ($ok || (!$repair && $optional)) {
                if ($ok && !$optional) {
                    $fine[] = (string) $step['label'];
                }
                continue;
            }
            $todo[] = [
                'n' => count($todo) + 1,
                'id' => (string) ($step['id'] ?? ''),
                'label' => (string) ($step['label'] ?? ''),
                'reason' => (string) ($step['reason'] ?? ''),
                'fix' => (string) ($step['fix'] ?? '') ?: get_string('origin_setup_willfix', $c),
            ];
            $key = 'origin_setup_tech_' . ($step['id'] ?? '');
            if (get_string_manager()->string_exists($key, $c)) {
                $technical[] = get_string($key, $c);
            }
        }

        $preparedon = (int) ($d['preparedon'] ?? 0);
        if (!$repair) {
            $title = get_string('origin_setup_prepare', $c);
            $intro = get_string('origin_setup_intro_prepare', $c);
        } else {
            $title = get_string('origin_setup_repair', $c);
            $intro = $preparedon ? get_string('origin_setup_intro_repair', $c, helper::date($preparedon))
                : get_string('origin_setup_intro_repair_nodate', $c);
        }

        $count = count($todo);
        $cansetup = !empty($d['cansetup']);
        $formhtml = (string) ($d['formhtml'] ?? '');
        return [
            'prepare' => !$repair,
            'repair' => $repair,
            'title' => $title,
            'intro' => $intro,
            'cansetup' => $cansetup,
            'todo' => $todo,
            'count' => $count,
            'hastodo' => $count > 0,
            'nothing' => $repair && !$count,
            'fine' => $fine,
            'finecount' => count($fine),
            'hasfine' => !empty($fine),
            'finetext' => $fine ? get_string('origin_setup_already', $c, implode(', ', $fine)) : '',
            'technical' => $technical,
            'hastechnical' => !empty($technical),
            'formhtml' => $cansetup ? $formhtml : '',
            'ownform' => $cansetup && $formhtml === '' && ($count > 0 || !$repair),
            'submitlabel' => !$repair ? get_string('origin_setup_submit_prepare', $c)
                : ($count === 1 ? get_string('origin_setup_submit_repair_one', $c)
                    : get_string('origin_setup_submit_repair', $c, $count)),
            'action' => $repair ? 'repair' : 'prepare',
            'actionurl' => $urls['action'] ?? '',
            'cancelurl' => $urls['cancel'] ?? '',
            'sesskey' => (string) ($d['sesskey'] ?? ''),
        ];
    }
}
