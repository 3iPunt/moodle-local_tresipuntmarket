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

namespace local_tresipuntmarket\output;

use context_system;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;
use moodle_url;

/**
 * Addresses and access of the pages of a catalogue: search, import and deploy.
 *
 * They live at the plugin root, outside the admin tree, so a tenant administrator in Workplace
 * reaches them with the permissions of their tenant.
 *
 * @package    local_tresipuntmarket
 * @copyright  2026 Tresipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog_pages {
    /**
     * Portal: chooses a catalogue, or opens the only one.
     *
     * @return moodle_url
     */
    public static function index_url(): moodle_url {
        return new moodle_url('/local/tresipuntmarket/index.php');
    }

    /**
     * Search page of a catalogue.
     *
     * @param int $catalogid
     * @return moodle_url
     */
    public static function search_url(int $catalogid): moodle_url {
        return new moodle_url('/local/tresipuntmarket/catalog.php', ['id' => $catalogid]);
    }

    /**
     * Import page of a catalogue.
     *
     * @param int $catalogid
     * @return moodle_url
     */
    public static function import_url(int $catalogid): moodle_url {
        return new moodle_url('/local/tresipuntmarket/import.php', ['catalog' => $catalogid]);
    }

    /**
     * Deploy page of a catalogue.
     *
     * @param int $catalogid
     * @return moodle_url
     */
    public static function deploy_url(int $catalogid): moodle_url {
        return new moodle_url('/local/tresipuntmarket/deploy.php', ['catalog' => $catalogid]);
    }

    /**
     * Loads a catalogue for one of its pages and checks the person can use it.
     *
     * @param int $catalogid
     * @param bool $manage Whether the page creates courses (import and deploy): it needs :manage.
     * @return catalog
     * @throws moodle_exception When it does not exist, is disabled, is out of the person's tenant or
     *     they lack the permission.
     */
    public static function require_catalog(int $catalogid, bool $manage = false): catalog {
        $catalog = catalog_manager::get($catalogid);

        if ($manage) {
            catalog_manager::require_manage($catalog);
        } else {
            catalog_manager::require_use($catalog);
        }

        return $catalog;
    }

    /**
     * Whether the person administers catalogues (the panel), to offer its links and error details.
     *
     * @return bool
     */
    public static function can_manage_catalogs(): bool {
        return has_capability('local/tresipuntmarket:managecatalogs', context_system::instance());
    }

    /**
     * Panel of the catalogues (line B): the list, or one catalogue's form.
     *
     * @param int|null $catalogid
     * @return moodle_url
     */
    public static function panel_url(?int $catalogid = null): moodle_url {
        if ($catalogid) {
            return new moodle_url('/local/tresipuntmarket/panel/catalog.php', ['id' => $catalogid]);
        }
        return new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'catalogs']);
    }

    /**
     * Health tab of the panel, which explains how to connect a catalogue.
     *
     * @return moodle_url
     */
    public static function panel_health_url(): moodle_url {
        return new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'health']);
    }
}
