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
 * Wizard "New client" (Prov-Cliente-nuevo-1, -2, Prov-Kit): three steps, "Who it is", "Access" and "Kit for the
 * client".
 *
 * Steps 1 and 2 are one moodleform (origin_client_form) with a header per step; origin_client_wizard shows one at a
 * time and, without JavaScript, both show and the form works the same. The kit (step 3) is drawn in the response of
 * the POST that creates the access. Shape of $data:
 * - step (int): 1 or 2 while the form shows (2 when the server sends it back with errors there), 3 with the kit;
 * - formhtml (string, steps 1 and 2): HTML of origin_client_form;
 * - stepids (string[], optional): id of the fieldset of step 1 and of step 2 in that form, ['id_step1', 'id_step2']
 *   by default (header elements named step1 and step2);
 * - expiryoptions (int[], optional): months offered, 0 for no expiry; [3, 6, 12, 24, 0] by default. The help under the
 *   select named expirymonths (an element with data-region="tpm-origin-expiryhelp" in the form) says the date;
 * - expirywarn (int, optional): days before the expiry the warning goes, 30 by default (origin_expirywarn);
 * - urls (array): back (the list of clients);
 * - kit (array, step 3): data of output/origin/kit.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client_wizard implements named_templatable, renderable {
    /** @var int[] Months of expiry offered, 0 for none (Decision 7). */
    public const EXPIRY_OPTIONS = [3, 6, 12, 24, 0];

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
        return 'local_tresipuntmarket/origin_client_wizard';
    }

    /**
     * Help under the expiry for each option: the date it would expire, from today.
     *
     * @param int[] $options Months, 0 for none
     * @param int $warndays Days before the expiry the warning goes
     * @return array Months => text
     */
    public static function expiry_help(array $options, int $warndays): array {
        $c = helper::COMPONENT;
        $help = [];
        foreach ($options as $months) {
            $months = (int) $months;
            if ($months <= 0) {
                $help[0] = get_string('origin_wizard_expiry_never', $c);
                continue;
            }
            $date = (new \DateTimeImmutable('@' . helper::now()))->modify('+' . $months . ' months');
            $help[$months] = get_string('origin_wizard_expiry_on', $c, (object) [
                'date' => helper::date($date->getTimestamp()),
                'days' => $warndays,
            ]);
        }
        return $help;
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
        $step = max(1, min(3, (int) ($d['step'] ?? 1)));
        $names = [1 => get_string('origin_wizard_step1', $c), 2 => get_string('origin_wizard_step2', $c),
            3 => get_string('origin_wizard_step3', $c)];

        $steps = [];
        $progress = [];
        foreach ($names as $n => $name) {
            $steps[] = [
                'n' => $n,
                'name' => $name,
                'current' => $n === $step,
                'done' => $n < $step,
                'sr' => $n < $step ? get_string('origin_wizard_done', $c)
                    : ($n === $step ? get_string('origin_wizard_current', $c) : ''),
            ];
            $progress[] = get_string('origin_wizard_progress', $c, (object) ['n' => $n, 'total' => 3, 'name' => $name]);
        }

        $kit = null;
        if ($step === 3 && !empty($d['kit'])) {
            $kit = (new kit((array) $d['kit']))->export_for_template($output);
        }
        $back = $d['urls']['back'] ?? '';
        $options = $d['expiryoptions'] ?? self::EXPIRY_OPTIONS;

        return [
            'step' => $step,
            'isform' => $step < 3,
            'iskit' => $step === 3,
            'steps' => $steps,
            'progress' => $progress[$step - 1],
            'percent' => (int) round($step * 100 / 3),
            'progressjson' => helper::json($progress),
            'srdone' => get_string('origin_wizard_done', $c),
            'srcurrent' => get_string('origin_wizard_current', $c),
            'formhtml' => $step < 3 ? (string) ($d['formhtml'] ?? '') : '',
            'stepsjson' => helper::json(array_values($d['stepids'] ?? ['id_step1', 'id_step2'])),
            'expiryjson' => helper::json(self::expiry_help($options, (int) ($d['expirywarn'] ?? 30))),
            'backurl' => $back instanceof moodle_url ? $back->out(false) : (string) $back,
            'createdtitle' => $kit ? get_string('origin_wizard_created_title', $c, $kit['clientname']) : '',
            'kit' => $kit,
        ];
    }
}
