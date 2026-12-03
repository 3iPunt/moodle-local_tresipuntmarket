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

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use moodle_url;

/**
 * Header of the panel: title and tabs (Panel-Cabecera).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class header implements named_templatable, renderable {
    /** @var access Access of the user. */
    private access $access;

    /** @var string Active tab. */
    private string $active;

    /**
     * Constructor.
     *
     * @param access $access Access of the user
     * @param string $active Active tab
     */
    public function __construct(access $access, string $active) {
        $this->access = $access;
        $this->active = $active;
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/panel_header';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_tresipuntmarket';
        $site = $this->access->is_site();
        $health = $site ? health_summary::get() : null;
        $errors24h = $site ? array_sum(catalog_source::count_errors_by_catalog(time() - DAYSECS)) : 0;
        $catalogcount = count($this->access->get_catalogs());

        $tabs = [];
        foreach ($this->access->get_tabs() as $tab) {
            $item = [
                'id' => $tab,
                'label' => get_string('panel_tab_' . $tab, $component),
                'url' => (new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => $tab]))->out(false),
                'active' => $tab === $this->active,
                'hascount' => false,
                'count' => 0,
                'alert' => null,
                'health' => null,
            ];
            if ($tab === 'catalogs') {
                $item['hascount'] = true;
                $item['count'] = $catalogcount;
            } else if ($tab === 'errors' && $errors24h) {
                $item['alert'] = $errors24h;
                $item['alertsr'] = get_string('panel_tab_errors_recent', $component, $errors24h);
            } else if ($tab === 'health' && $health) {
                $state = $health['state'] === health_summary::UNKNOWN ? health_summary::WARNING : $health['state'];
                // Without catalogues there is nothing to use yet: a warning, not "everything works".
                if ($state === health_summary::OK && !$catalogcount) {
                    $state = health_summary::WARNING;
                }
                $item['health'] = [
                    'state' => $state,
                    'iserror' => $state === health_summary::ERROR,
                    'iswarning' => $state === health_summary::WARNING,
                    'isok' => $state === health_summary::OK,
                    'sr' => get_string('panel_health_state_' . $state, $component),
                ];
            }
            $tabs[] = $item;
        }

        // The title is drawn as the wordmark of the canvas, "tresipunt" and "market" in orange, from the name of the
        // plugin: no text goes into an image, and screen readers get the name as it is written.
        $title = get_string('pluginname', $component);
        $words = explode(' ', \core_text::strtolower($title), 2);
        return [
            'iconurl' => $output->image_url('icon', $component)->out(false),
            'title' => $title,
            'wordmark' => ['first' => $words[0], 'second' => $words[1] ?? ''],
            'subtitle' => get_string($site ? 'panel_title' : 'panel_subtitle_tenant', $component),
            'tenantname' => $site ? '' : $this->access->tenantname,
            'brandurl' => $output->image_url('tresipunt_logo', $component)->out(false),
            'tabs' => $tabs,
        ];
    }
}
