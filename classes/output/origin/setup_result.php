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
 * Result of "Prepare this site" or "Review and repair" (Prov-Preparar-resultado, Prov-Reparar, Prov-Reparar-ok):
 * a banner with how it went and each step with its mark (done, already in place or failed, with its reason and how
 * to fix it by hand). With mode "check", nothing had changed and nothing was touched.
 *
 * Shape of $data:
 * - mode (string): prepare, repair or check; without it, first (setup_result::export_for_template()) says prepare
 *   or repair;
 * - steps (array[]): setup_step::export_for_template() as it is, or each with label (string, what was done, in
 *   words), outcome (done, already, failed or ready; status is read too) and, optional, detail (string; error is read
 *   too), fixtext (string, how to fix it by hand), fixurl (string|moodle_url) and fixlinklabel (string);
 * - preparedon (int, check): time of the last preparation or repair, 0 if unknown;
 * - hasclients (bool): there are clients already, so "Create the first client" does not show;
 * - urls (array): summary, newclient and retry (optional: where "Retry what failed" posts, with action=prepare or
 *   action=repair as the mode);
 * - sesskey (string): for "Retry what failed".
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_result implements named_templatable, renderable {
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
        return 'local_tresipuntmarket/origin_setup_result';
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
        $mode = $d['mode'] ?? (isset($d['first']) ? (empty($d['first']) ? 'repair' : 'prepare') : 'prepare');
        $mode = in_array($mode, ['prepare', 'repair', 'check']) ? $mode : 'prepare';
        $urls = array_map(fn($u) => $u instanceof moodle_url ? $u->out(false) : (string) $u, $d['urls'] ?? []);

        $tally = ['done' => 0, 'already' => 0, 'failed' => 0, 'ready' => 0];
        $steps = [];
        foreach ($d['steps'] ?? [] as $step) {
            $step = (array) $step;
            $outcome = (string) ($step['outcome'] ?? $step['status'] ?? '');
            $outcome = isset($tally[$outcome]) ? $outcome : 'done';
            if ($mode === 'check') {
                $outcome = 'ready';
            }
            $tally[$outcome]++;
            $fixurl = $step['fixurl'] ?? '';
            $steps[] = [
                'badge' => helper::badge($outcome),
                'failed' => $outcome === 'failed',
                'label' => (string) ($step['label'] ?? ''),
                'detail' => (string) ($step['detail'] ?? $step['error'] ?? ''),
                'fixtext' => $outcome === 'failed' ? (string) ($step['fixtext'] ?? '') : '',
                'fixurl' => $fixurl instanceof moodle_url ? $fixurl->out(false) : (string) $fixurl,
                'fixlinklabel' => (string) ($step['fixlinklabel'] ?? '') ?: get_string('origin_setupresult_fixlink', $c),
            ];
        }
        $failed = $tally['failed'] > 0;

        if ($mode === 'check') {
            $tone = 'ok';
            $title = get_string('origin_setupresult_check_title', $c);
            $preparedon = (int) ($d['preparedon'] ?? 0);
            $desc = $preparedon ? get_string('origin_setupresult_check_desc', $c, (object) [
                'count' => count($steps),
                'date' => helper::date($preparedon),
            ]) : get_string('origin_setupresult_check_desc_nodate', $c, count($steps));
        } else {
            $tone = $failed ? 'warning' : 'ok';
            $title = get_string('origin_setupresult_' . $mode . ($failed ? '_fail' : '_ok') . '_title', $c);
            $desc = get_string('origin_setupresult_counts', $c, (object) $tally);
            $desc .= ' ' . get_string('origin_setupresult_' . $mode . ($failed ? '_fail' : '_ok') . '_desc', $c);
        }

        return [
            'mode' => $mode,
            'tone' => $tone,
            'iswarning' => $tone === 'warning',
            'title' => $title,
            'desc' => $desc,
            'steps' => $steps,
            'firstclient' => $mode === 'prepare' && empty($d['hasclients']),
            'retry' => $failed && $mode !== 'check' && !empty($urls['retry']),
            'retryurl' => $urls['retry'] ?? '',
            'retryaction' => $mode,
            'sesskey' => (string) ($d['sesskey'] ?? ''),
            'summaryurl' => $urls['summary'] ?? '',
            'newclienturl' => $urls['newclient'] ?? '',
        ];
    }
}
