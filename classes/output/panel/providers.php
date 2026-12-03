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
 * New catalogue, step 1 of 2: choose the provider (Panel-Proveedor).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class providers implements named_templatable, renderable {
    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/panel_providers';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_tresipuntmarket';
        $providers = [];
        $first = true;
        foreach (catalog_source::get_providers() as $provider) {
            $count = (int)$provider->count;
            $sm = get_string_manager();
            $providers[] = [
                'name' => $provider->name,
                'label' => $provider->label,
                // The kind of provider is chosen here: its icon, not the logo a catalogue may replace.
                'iconurl' => $provider->iconurl,
                'description' => $sm->string_exists('catalog_desc', 'tresipuntmarket_' . $provider->name) ?
                    get_string('catalog_desc', 'tresipuntmarket_' . $provider->name) : '',
                'count' => $this->get_count_text($count),
                'checked' => $first && $provider->cancreate,
                'disabled' => !$provider->cancreate,
                'notmultiple' => !$provider->cancreate,
            ];
            $first = $first && !$provider->cancreate;
        }
        return [
            'actionurl' => (new moodle_url('/local/tresipuntmarket/panel/catalog.php'))->out(false),
            'cancelurl' => (new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'catalogs']))->out(false),
            'providers' => $providers,
            'hasproviders' => !empty($providers),
        ];
    }

    /**
     * How many catalogues a provider has: "1 catalogue created", "3 catalogues created" or none yet.
     *
     * @param int $count Catalogues of the provider
     * @return string
     */
    private function get_count_text(int $count): string {
        $component = 'local_tresipuntmarket';
        if (!$count) {
            return get_string('panel_providers_count_none', $component);
        }
        return $count === 1 ? get_string('panel_providers_count_one', $component) :
            get_string('panel_providers_count', $component, $count);
    }
}
