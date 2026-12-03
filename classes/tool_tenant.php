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

/**
 * Moodle Workplace multi-tenancy callbacks.
 *
 * Workplace only lets the "Tenant administrator" role hold the capabilities a plugin declares here. The tenant
 * administrator uses the catalogues shared with its tenant (search, import and create courses in its categories), but
 * does not create them, so local/tresipuntmarket:managecatalogs is left out. Moodle LMS never loads this class.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_tenant {
    /**
     * Capabilities allowed for the "Tenant administrator" role.
     *
     * @return array CAP_ALLOW (given on install) or CAP_INHERIT (available) keyed by capability
     */
    public static function get_tenant_admin_capabilities(): array {
        return [
            'local/tresipuntmarket:view' => CAP_ALLOW,
            'local/tresipuntmarket:manage' => CAP_ALLOW,
        ];
    }
}
