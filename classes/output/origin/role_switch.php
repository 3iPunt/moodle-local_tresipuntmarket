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
 * Navigation A of the panel (Prov-Cabecera, Prov-Navegacion): the switch between "Your catalogues" and "Catalogue
 * provider" under the title, and the tabs of the provider.
 *
 * Two links with their URL, not a toggle: the active one carries aria-current. The header of the panel
 * (output/panel/header and panel_header) includes it with {{> local_tresipuntmarket/origin_role_switch}} when the
 * user has both roles; with one role there is no switch.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class role_switch implements named_templatable, renderable {
    /** @var string Role that brings courses from others (the panel of today). */
    public const DESTINATION = 'destination';

    /** @var string Role that offers its courses to other sites. */
    public const ORIGIN = 'origin';

    /** @var string[] Tabs of the provider, in order. */
    public const ORIGIN_TABS = ['summary', 'clients', 'courses', 'settings', 'health'];

    /** @var string Active role. */
    private string $active;

    /** @var array URL of each role. */
    private array $urls;

    /**
     * Constructor.
     *
     * @param string $active Active role: self::DESTINATION or self::ORIGIN
     * @param array $urls URL of the first page of each role: ['destination' => string|moodle_url,
     *     'origin' => string|moodle_url]. A role without URL is left out
     */
    public function __construct(string $active, array $urls) {
        $this->active = $active;
        $this->urls = $urls;
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/origin_role_switch';
    }

    /**
     * Context without a renderer, for panel_header.
     *
     * @return array{roles: array}
     */
    public function export(): array {
        $c = helper::COMPONENT;
        $icons = [self::DESTINATION => 't/download', self::ORIGIN => 'i/publish'];
        $roles = [];
        foreach ([self::DESTINATION, self::ORIGIN] as $role) {
            if (empty($this->urls[$role])) {
                continue;
            }
            $url = $this->urls[$role];
            $roles[] = [
                'id' => $role,
                'name' => get_string('origin_nav_' . $role, $c),
                'desc' => get_string('origin_nav_' . $role . '_desc', $c),
                'url' => $url instanceof \moodle_url ? $url->out(false) : (string) $url,
                'icon' => $icons[$role],
                'active' => $role === $this->active,
            ];
        }
        return ['roles' => $roles];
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

    /**
     * Tabs of the provider in the shape of the tabs of panel_header.
     *
     * @param string $active Active tab, one of self::ORIGIN_TABS
     * @param array $urls URL of each tab, keyed by tab; a tab without URL is left out (its page may not exist yet)
     * @param array $counts Number next to a tab: ['clients' => int, 'courses' => int]
     * @param string|null $health State of the provider for the icon of Health: ok, warning or error; null for none
     * @return array
     */
    public static function tabs(string $active, array $urls, array $counts = [], ?string $health = null): array {
        $c = helper::COMPONENT;
        $tabs = [];
        foreach (self::ORIGIN_TABS as $tab) {
            if (empty($urls[$tab])) {
                continue;
            }
            $url = $urls[$tab];
            $item = [
                'id' => 'origin-' . $tab,
                'label' => get_string('origin_tab_' . $tab, $c),
                'url' => $url instanceof \moodle_url ? $url->out(false) : (string) $url,
                'active' => $tab === $active,
                'hascount' => isset($counts[$tab]),
                'count' => (int) ($counts[$tab] ?? 0),
                'alert' => null,
                'health' => null,
            ];
            if ($tab === 'health' && $health !== null) {
                $item['health'] = [
                    'state' => $health,
                    'iserror' => $health === 'error',
                    'iswarning' => $health === 'warning',
                    'isok' => $health === 'ok',
                    'sr' => get_string('panel_health_state_' . $health, $c),
                ];
            }
            $tabs[] = $item;
        }
        return $tabs;
    }
}
