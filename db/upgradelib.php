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

/**
 * Helpers shared by the install and upgrade of local_tresipuntmarket.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Give the Moodle Workplace "Tenant administrator" role the capabilities to use the catalogues of its tenant.
 *
 * Workplace only lets that role hold the capabilities a plugin declares in its tool_tenant class
 * (classes/tool_tenant.php). Moodle LMS has no tenants, so nothing is done there.
 *
 * @return void
 */
function local_tresipuntmarket_add_tenant_admin_capabilities(): void {
    $tenancy = '\tool_tenant\tenancy';
    if (!class_exists($tenancy) || !method_exists($tenancy, 'add_plugin_capabilities_to_tenant_admin_role')) {
        return;
    }
    \tool_tenant\tenancy::add_plugin_capabilities_to_tenant_admin_role('local_tresipuntmarket');
}
