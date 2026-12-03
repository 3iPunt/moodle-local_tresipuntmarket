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

namespace local_tresipuntmarket;

use dml_exception;
use local_tresipuntmarket\local\catalog\catalog_manager;
use moodle_exception;

/**
 * Manager class.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /**
     * Connector of the first catalogue of a provider the current user can use.
     *
     * Kept for the pages and services that still work by connector name until they move to the catalogue pages
     * (catalog.php?id=N). New code works with catalogues: catalog_manager::get($id)->get_provider_instance().
     *
     * @param string $providername Connector name (goodhabitz...)
     * @return provider
     * @throws moodle_exception If the connector is not installed or has no catalogue the user can use
     */
    public static function get_provider(string $providername): provider {
        // Fails with "invalidprovider" if it is not installed.
        catalog_manager::get_provider_class($providername);

        foreach (catalog_manager::get_visible() as $catalog) {
            if ($catalog->get('provider') === $providername) {
                return $catalog->get_provider_instance();
            }
        }
        throw new moodle_exception('nocatalogforprovider', 'local_tresipuntmarket', '', s($providername));
    }

    /**
     * Connectors of the catalogues the current user can use, one per catalogue.
     *
     * Kept for the pages that list providers; new code uses catalog_manager::get_visible().
     *
     * @return provider[]
     */
    public static function get_all_providers(): array {
        $providers = [];
        foreach (catalog_manager::get_visible() as $catalog) {
            try {
                $providers[] = $catalog->get_provider_instance();
            } catch (\Throwable $e) {
                debugging("Catalogue {$catalog->get('id')} ignored: {$e->getMessage()}", DEBUG_DEVELOPER);
            }
        }
        return $providers;
    }

    /**
     * Get Available Formats.
     *
     * @return array
     */
    public static function get_available_formats(): array {
        $pluginmanager = \core_plugin_manager::instance();
        $formats = $pluginmanager->get_plugins_of_type('format');
        // Only what the server accepts on deploy: allowed in the settings and enabled on the site.
        $allowed = \local_tresipuntmarket\deploy\deploy_options::get_allowed_formats();

        $formatoptions = [];
        foreach ($formats as $format) {
            if (!in_array($format->name, $allowed, true)) {
                continue;
            }
            $formatoptions[] = [
                'value' => $format->name,
                'label' => $format->displayname,
            ];
        }
        return $formatoptions;
    }

    /**
     * Returns whether completion automation is enabled on import.
     *
     * @return bool
     * @throws dml_exception
     */
    public static function is_completion_enabled(): bool {
        return ((int) get_config('local_tresipuntmarket', 'enablecompletiononimport')) === 1;
    }
}
