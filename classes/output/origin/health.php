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
 * Provider › Health (Prov-Salud): what stops or worsens that the clients see and open the courses, with its fix.
 * The site at a glance, with "Prepare this site" or "Review and repair"; then the checks of the provider by group,
 * with the look of the Health of the panel (Panel-Comprobacion).
 *
 * Receives the results of the checks already worked out (check\manager::get_origin_checks()). Shape of $data:
 * - checked (int): time of the check, 0 if unknown;
 * - canchecknow (bool), checknowurl (string|moodle_url) and sesskey (string): "Check now" posts action=checknow;
 * - prepared (bool) and cansetup (bool): which fix the site offers, and whether there is a button (without
 *   moodle/site:config the fixes of the whole site show as text);
 * - site (array[]): the five parts of the site, each with label (string) and ok (bool);
 * - sitesummary (string): what fails in the site, in one sentence ('' when everything is fine);
 * - groups (array[]): each with id (role, frames, offer, clients, access or tasks) and checks (array[]), each check with
 *   state (ok, warning, error or info), title, summary (strings) and, optional, actionurl, actionlabel,
 *   secondaryurl, secondarylabel and help (HTML, the folded help);
 * - urls (array): setup, repair and statusreport.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class health implements named_templatable, renderable {
    /** @var string[] States of a check, and their icon. */
    private const ICONS = [
        'ok' => 'i/checkedcircle',
        'warning' => 'i/warning',
        'error' => 'e/cancel_solid_circle',
        'info' => 'i/circleinfo',
    ];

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
        return 'local_tresipuntmarket/origin_health';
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
        $url = fn($u) => $u instanceof moodle_url ? $u->out(false) : (string) $u;
        $urls = array_map($url, $d['urls'] ?? []);
        $errors = 0;
        $warnings = 0;

        $site = [];
        $siteok = 0;
        foreach ($d['site'] ?? [] as $part) {
            $part = (array) $part;
            $ok = !empty($part['ok']);
            $siteok += $ok ? 1 : 0;
            $site[] = ['label' => (string) ($part['label'] ?? ''), 'ok' => $ok, 'fails' => !$ok];
        }
        if ($siteok < count($site)) {
            $errors++;
        }

        $groups = [];
        $n = 0;
        foreach ($d['groups'] ?? [] as $group) {
            $group = (array) $group;
            $checks = [];
            foreach ($group['checks'] ?? [] as $check) {
                $check = (array) $check;
                $state = isset(self::ICONS[$check['state'] ?? '']) ? $check['state'] : 'info';
                $errors += $state === 'error' ? 1 : 0;
                $warnings += $state === 'warning' ? 1 : 0;
                $n++;
                $help = (string) ($check['help'] ?? '');
                $checks[] = [
                    'state' => $state,
                    'icon' => self::ICONS[$state],
                    'isproblem' => $state === 'error' || $state === 'warning',
                    'statelabel' => get_string('origin_health_state_' . $state, $c),
                    'title' => (string) ($check['title'] ?? ''),
                    'summary' => (string) ($check['summary'] ?? ''),
                    'actionurl' => $url($check['actionurl'] ?? ''),
                    'actionlabel' => (string) ($check['actionlabel'] ?? ''),
                    'primary' => $state === 'error',
                    'secondaryurl' => $url($check['secondaryurl'] ?? ''),
                    'secondarylabel' => (string) ($check['secondarylabel'] ?? ''),
                    'help' => $help,
                    'hashelp' => $help !== '',
                    'helpid' => 'tpm-origin-health-help-' . $n,
                ];
            }
            if (!$checks) {
                continue;
            }
            $id = (string) ($group['id'] ?? '');
            $key = 'origin_health_group_' . $id;
            $groups[] = [
                'id' => $id,
                'title' => get_string_manager()->string_exists($key, $c) ? get_string($key, $c) : $id,
                'checks' => $checks,
            ];
        }

        $total = $errors + $warnings;
        if (!$total) {
            $heading = get_string('origin_health_title_ok', $c);
        } else {
            $heading = $total === 1 ? get_string('origin_health_title_one', $c) : get_string('origin_health_title', $c, $total);
        }
        $checked = (int) ($d['checked'] ?? 0);
        $prepared = !empty($d['prepared']);
        $cansetup = !empty($d['cansetup']);
        $sitefails = $siteok < count($site);

        return [
            'heading' => $heading,
            'counts' => $total ? get_string('origin_health_counts', $c, (object) ['errors' => $errors,
                'warnings' => $warnings]) : '',
            'checked' => get_string('origin_health_intro', $c, $checked ? helper::datetime($checked)
                : get_string('origin_time_never', $c)),
            'canchecknow' => !empty($d['canchecknow']),
            'checknowurl' => $url($d['checknowurl'] ?? ''),
            'sesskey' => (string) ($d['sesskey'] ?? ''),
            'site' => $site,
            'sitetitle' => get_string('origin_health_site_count', $c, (object) ['ok' => $siteok, 'total' => count($site)]),
            'sitesummary' => (string) ($d['sitesummary'] ?? ''),
            'sitefails' => $sitefails,
            'sitefix' => $sitefails && $cansetup,
            'sitefixurl' => $prepared ? ($urls['repair'] ?? '') : ($urls['setup'] ?? ''),
            'sitefixlabel' => get_string($prepared ? 'origin_setup_repair' : 'origin_setup_prepare', $c),
            'sitenote' => $sitefails && !$cansetup,
            'groups' => $groups,
            'statusreporturl' => $urls['statusreport'] ?? '',
        ];
    }
}
