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

namespace local_tresipuntmarket\output\panel;

use core\check\check;
use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use local_tresipuntmarket\check\base;
use local_tresipuntmarket\check\manager;
use moodle_url;

/**
 * Health tab: what to review first, with its fix and its help, and what works in one line (Panel-Salud).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class health implements named_templatable, renderable {
    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/panel_health';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_tresipuntmarket';
        $providers = catalog_source::get_providers();
        $catalogs = catalog_source::get_all();

        $general = manager::get_general_checks();
        $bycatalog = [];
        foreach ($catalogs as $id => $catalog) {
            if ($catalog->get('enabled')) {
                $bycatalog[$id] = manager::get_catalog_checks($catalog);
            }
        }
        // Worked out here and kept for the other tabs (icon of the Health tab, state of each catalogue).
        health_summary::from_checks($general, $bycatalog);

        $problems = [];
        $okgroups = [];
        $this->add_group(
            $output,
            get_string('panel_health_general', $component),
            $general,
            $problems,
            $okgroups,
            get_string('panel_health_general_ok', $component)
        );
        foreach ($catalogs as $id => $catalog) {
            $name = format_string($catalog->get('name'));
            if (!$catalog->get('enabled')) {
                $okgroups[] = ['name' => $name, 'state' => get_string('panel_status_disabled', $component), 'off' => true,
                    'ok' => false];
                continue;
            }
            $this->add_group(
                $output,
                $name,
                $bycatalog[$id],
                $problems,
                $okgroups,
                get_string('panel_health_catalog_ok', $component)
            );
        }

        // Errors first, then warnings, then what was never checked.
        $order = [health_summary::ERROR => 0, health_summary::WARNING => 1, health_summary::UNKNOWN => 2];
        usort($problems, fn($a, $b) => $order[$a['state']] <=> $order[$b['state']]);
        foreach ($problems as $i => &$problem) {
            $problem['first'] = $i === 0;
        }
        unset($problem);

        $count = count($problems);
        if ($count === 1) {
            $heading = get_string('panel_health_problems_one', $component);
        } else {
            $heading = $count ? get_string('panel_health_problems', $component, $count) :
                get_string('panel_health_allok', $component);
        }
        // The last check is the last connection test of an active catalogue ("Check now" tests them all).
        $lasttest = 0;
        foreach ($catalogs as $catalog) {
            if ($catalog->get('enabled')) {
                $lasttest = max($lasttest, (int)$catalog->get('timelasttest'));
            }
        }
        $onlyempty = !empty($providers) && empty($catalogs) && !$count;
        // Without catalogues the only checks are the general ones: the empty state says whether they work.
        $nocatalogsdesc = get_string($count ? 'panel_health_nocatalogs_start' : 'panel_health_nocatalogs_desc', $component);
        return [
            'hasproviders' => !empty($providers),
            'noproviders' => empty($providers),
            'hascatalogs' => !empty($catalogs),
            'nocatalogs' => !empty($providers) && empty($catalogs),
            'nocatalogsdesc' => $nocatalogsdesc,
            'heading' => $heading,
            'onlyempty' => $onlyempty,
            'showsummary' => !$onlyempty,
            'hasproblems' => $count > 0,
            'problems' => $problems,
            'okgroups' => $okgroups,
            'hasokgroups' => !empty($okgroups) && !$onlyempty,
            'checkedtext' => $lasttest ? get_string(
                'panel_health_checkedtime',
                $component,
                userdate($lasttest, get_string('strftimedatetimeshort', 'core_langconfig'))
            ) : get_string('panel_health_nevertested', $component),
            'checknowurl' => (new moodle_url('/local/tresipuntmarket/panel/index.php'))->out(false),
            'sesskey' => sesskey(),
            'canchecknow' => !empty($bycatalog),
            // Check now, with JavaScript: the active catalogues it tests one by one, and the page that gives the notice.
            'checkids' => implode(',', array_keys($bycatalog)),
            'checkedurl' => (new moodle_url(
                '/local/tresipuntmarket/panel/index.php',
                ['tab' => 'health', 'action' => 'checked']
            ))->out(false),
            'statusreporturl' => (new moodle_url('/report/status/index.php'))->out(false),
            'createurl' => (new moodle_url('/local/tresipuntmarket/panel/catalog.php'))->out(false),
            'pluginsurl' => (new moodle_url('/admin/plugins.php'))->out(false),
        ];
    }

    /**
     * Adds a group of checks: each problem to the list and, if all are fine, the group to the line of what works.
     *
     * @param renderer_base $output Renderer
     * @param string $where Name of the group: General or the catalogue
     * @param check[] $checks Checks of the group
     * @param array $problems List of problems
     * @param array $okgroups Groups that work
     * @param string $okstate Word for a group that works
     */
    private function add_group(
        renderer_base $output,
        string $where,
        array $checks,
        array &$problems,
        array &$okgroups,
        string $okstate
    ): void {
        $component = 'local_tresipuntmarket';
        $groupok = true;
        foreach ($checks as $check) {
            $result = $check->get_result();
            $state = health_summary::state_of($result->get_status());
            if ($state === health_summary::OK) {
                continue;
            }
            $groupok = false;
            $link = $check->get_action_link();
            $help = $check instanceof base ? $check->get_help() : (string)$result->get_details();
            $id = 'tpm-panel-help-' . preg_replace('/[^a-z0-9_-]/i', '-', $check->get_ref());
            $problems[] = [
                'state' => $state,
                'iserror' => $state === health_summary::ERROR,
                'iswarning' => $state === health_summary::WARNING,
                'isunknown' => $state === health_summary::UNKNOWN,
                'statelabel' => get_string('panel_state_' . $state, $component),
                'title' => $check instanceof base ? $check->get_problem_title() : $check->get_name(),
                'where' => $where,
                'summary' => $check instanceof base ? $check->get_problem_summary() : $result->get_summary(),
                'hasaction' => $link !== null,
                'actionurl' => $link ? $link->url->out(false) : '',
                'actionlabel' => $link ? (string)$link->text : '',
                'hashelp' => trim(strip_tags($help)) !== '',
                'help' => $help,
                'helpid' => $id,
            ];
        }
        if ($groupok) {
            $okgroups[] = ['name' => $where, 'state' => $okstate, 'ok' => true, 'off' => false];
        }
    }
}
