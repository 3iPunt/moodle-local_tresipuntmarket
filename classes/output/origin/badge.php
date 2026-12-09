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

/**
 * State label of the provider (Prov-Badge): icon, word and colour, so the state never depends on the colour alone.
 *
 * Types:
 * - readiness of a course: ready, warning and blocked;
 * - state of a client (client::get_state()): active, pending, suspended, expired and revoked;
 * - state of a course in the offer: offered, withdrawn and notoffered;
 * - result of a step of "Prepare this site": done, already and failed.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class badge implements named_templatable, renderable {
    /** @var array Tone and icon of each type. The icons have no colour class: they take the colour of the word. */
    public const TYPES = [
        'ready' => ['ok', 'i/checkedcircle'],
        'warning' => ['warning', 'i/warning'],
        'blocked' => ['error', 'e/cancel_solid_circle'],
        'active' => ['ok', 'i/checkedcircle'],
        'pending' => ['info', 'e/insert_time'],
        'suspended' => ['neutral', 'i/lock'],
        'expired' => ['error', 'e/cancel_solid_circle'],
        'revoked' => ['neutral', 't/block'],
        'offered' => ['info', 'i/publish'],
        'withdrawn' => ['neutral', 'i/show'],
        'notoffered' => ['outline', 'i/excluded'],
        'done' => ['ok', 'i/checkedcircle'],
        'already' => ['neutral', 't/check'],
        'failed' => ['error', 'e/cancel_solid_circle'],
    ];

    /** @var string Type. */
    private string $type;

    /** @var string Text instead of the word of the type. */
    private string $text;

    /** @var bool Larger label. */
    private bool $large;

    /**
     * Constructor.
     *
     * @param string $type One of the keys of self::TYPES; an unknown type shows as "neutral"
     * @param string $text Text instead of the word of the type ("Missing: duration"), or '' for the word
     * @param bool $large Larger label (page of a course)
     */
    public function __construct(string $type, string $text = '', bool $large = false) {
        $this->type = $type;
        $this->text = $text;
        $this->large = $large;
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/origin_badge';
    }

    /**
     * Context without a renderer, for the templates that include the badge as a partial.
     *
     * @return array{type: string, tone: string, icon: string, label: string, large: bool}
     */
    public function export(): array {
        [$tone, $icon] = self::TYPES[$this->type] ?? ['neutral', 'i/info'];
        $label = $this->text;
        if ($label === '') {
            // The states of a client keep the words of the backend (client::get_state()).
            $prefix = in_array($this->type, helper::CLIENT_STATES) ? 'origin_state_' : 'origin_badge_';
            $key = $prefix . $this->type;
            $label = get_string_manager()->string_exists($key, helper::COMPONENT)
                ? get_string($key, helper::COMPONENT) : $this->type;
        }
        return [
            'type' => $this->type,
            'tone' => $tone,
            'icon' => $icon,
            'label' => $label,
            'large' => $this->large,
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
