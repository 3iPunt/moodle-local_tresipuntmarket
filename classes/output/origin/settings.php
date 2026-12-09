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
 * Provider › Settings (Prov-Ajustes): what the admin settings page does not draw. The settings themselves are the
 * page local_tresipuntmarket_origin_settings (admin_write_settings(), like the Settings tab of the panel); around it go
 * the warning when the shared category changes with active clients, the preview of the identity with its contrast
 * check (panel_color_preview) and what comes next.
 *
 * Shape of $data:
 * - settingshtml (string): the form of the admin settings;
 * - identity (array): name, description and color as saved (origin_name, origin_description, origin_color);
 * - logourl (string): logo of the preview (the one of Moodle: the logo of the identity is not in this version);
 * - fields (array, optional): ids of the fields the page listens to, keyed name, description, color and category;
 *   by default the ids of the admin settings (id_s_local_tresipuntmarket_origin_name…, share_category);
 * - impact (array, optional): categoryid (int, the category saved), categoryname (string), activeclients (int),
 *   offered (int, courses offered now) and enabled (bool: ask local_tresipuntmarket_origin_category_impact when the
 *   category changes; false until the service exists).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings implements named_templatable, renderable {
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
        return 'local_tresipuntmarket/origin_settings';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $d = $this->data;
        $identity = (array) ($d['identity'] ?? []);
        $prefix = 'id_s_local_tresipuntmarket_';
        $fields = ((array) ($d['fields'] ?? [])) + [
            'name' => $prefix . 'origin_name',
            'description' => $prefix . 'origin_description',
            'color' => $prefix . 'origin_color',
            'category' => $prefix . 'share_category',
        ];
        $impact = (array) ($d['impact'] ?? []);
        return [
            'settingshtml' => (string) ($d['settingshtml'] ?? ''),
            'name' => (string) ($identity['name'] ?? ''),
            // The preview draws the description as HTML (panel_color_preview): here it is plain text.
            'description' => s((string) ($identity['description'] ?? '')),
            'color' => (string) ($identity['color'] ?? ''),
            'logourl' => (string) ($d['logourl'] ?? ''),
            'fieldsjson' => helper::json($fields),
            'impactjson' => helper::json([
                'enabled' => !empty($impact['enabled']),
                'categoryid' => (int) ($impact['categoryid'] ?? 0),
                'categoryname' => (string) ($impact['categoryname'] ?? ''),
                'activeclients' => (int) ($impact['activeclients'] ?? 0),
                'offered' => (int) ($impact['offered'] ?? 0),
            ]),
            'next' => [
                ['text' => get_string('origin_settings_next_packages', helper::COMPONENT)],
                ['text' => get_string('origin_settings_next_prices', helper::COMPONENT)],
                ['text' => get_string('origin_settings_next_usage', helper::COMPONENT)],
            ],
        ];
    }
}
