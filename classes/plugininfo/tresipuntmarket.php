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

namespace local_tresipuntmarket\plugininfo;

use admin_settingpage;
use core\exception\moodle_exception;
use moodle_url;

/**
 * Plugin info Tresipunt Market class.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tresipuntmarket extends \core\plugininfo\base {
    /**
     * Los subplugins de este tipo no deben poder desinstalarse desde interfaz.
     *
     * @return bool
     */
    public function is_uninstall_allowed(): bool {
        return true;
    }

    /**
     * Los subplugins están siempre habilitados.
     *
     * @return bool
     */
    public function is_enabled(): bool {
        return true;
    }

    /**
     * Get Settings Section Name.
     *
     * @return string
     */
    public function get_settings_section_name(): string {
        return $this->type . '_' . $this->name;
    }

    /**
     * Returns the URL of the plugin settings screen
     *
     * Null value means that the plugin either does not have the settings screen
     * or its location is not available via this library.
     *
     * @return null|moodle_url
     * @throws moodle_exception
     */
    public function get_settings_url(): ?\moodle_url {
        return new \moodle_url(
            '/admin/settings.php',
            ['section' => $this->get_settings_section_name()]
        );
    }

    /**
     * Loads the connector settings page under the connectors category.
     *
     * @param \part_of_admin_tree $adminroot Admin tree.
     * @param string $parentnodename Parent node name (unused: connectors hang from their own category).
     * @param bool $hassiteconfig Whether the user can configure the site.
     */
    public function load_settings(
        \part_of_admin_tree $adminroot,
        $parentnodename,
        $hassiteconfig
    ) {
        if (!$this->is_installed_and_upgraded()) {
            return;
        }

        if (!$hassiteconfig || !file_exists($this->full_path('settings.php'))) {
            return;
        }

        $section = $this->get_settings_section_name();

        $settings = new admin_settingpage(
            $section,
            $this->displayname
        );

        if ($adminroot->fulltree) {
            $ADMIN = $adminroot;
            $plugininfo = $this;
            include($this->full_path('settings.php'));
        }

        // Hang it from the connectors category, not from the parent node Moodle passes.
        $adminroot->add('tresipuntmarketplugins', $settings);
    }
}
