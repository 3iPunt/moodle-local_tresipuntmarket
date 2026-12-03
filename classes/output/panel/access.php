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

use context;
use context_system;
use local_tresipuntmarket\local\catalog\catalog;
use required_capability_exception;

/**
 * Who opens the panel and what they see.
 *
 * - Site: whoever has local/tresipuntmarket:managecatalogs in the system context; sees every tab.
 * - Tenant (Workplace): whoever can use the catalogues in the category of their tenant; sees its catalogues
 *   read-only and the usage of its tenant, and cannot create or change anything.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /** @var string Site administrator. */
    public const MODE_SITE = 'site';

    /** @var string Administrator of a tenant. */
    public const MODE_TENANT = 'tenant';

    /** @var string[] Tabs of each mode, in the order of the design. */
    public const TABS = [
        self::MODE_SITE => ['catalogs', 'usage', 'errors', 'audit', 'settings', 'health'],
        self::MODE_TENANT => ['catalogs', 'usage'],
    ];

    /** @var string Mode. */
    public string $mode;

    /** @var context Context of the pages: system, or the category of the tenant. */
    public context $context;

    /** @var int Tenant id (tenant mode). */
    public int $tenantid = 0;

    /** @var string Tenant name (tenant mode). */
    public string $tenantname = '';

    /** @var int[]|null Categories of the tenant, to filter its usage; null in site mode. */
    public ?array $categoryids = null;

    /**
     * Works out the access of the current user.
     *
     * @return self
     * @throws required_capability_exception If the user can use neither mode
     */
    public static function get(): self {
        $access = new self();
        $system = context_system::instance();
        if (has_capability('local/tresipuntmarket:managecatalogs', $system)) {
            $access->mode = self::MODE_SITE;
            $access->context = $system;
            return $access;
        }
        $tenant = catalog_source::get_user_tenant();
        if ($tenant) {
            [$tenantid, $tenantname, $categorycontext] = $tenant;
            if (has_capability('local/tresipuntmarket:view', $categorycontext)) {
                $access->mode = self::MODE_TENANT;
                $access->context = $categorycontext;
                $access->tenantid = $tenantid;
                $access->tenantname = $tenantname;
                $access->categoryids = catalog_source::get_category_tree((int)$categorycontext->instanceid);
                return $access;
            }
        }
        throw new required_capability_exception($system, 'local/tresipuntmarket:managecatalogs', 'nopermissions', '');
    }

    /**
     * Whether the user is the site administrator of the panel.
     *
     * @return bool
     */
    public function is_site(): bool {
        return $this->mode === self::MODE_SITE;
    }

    /**
     * Tabs the user can open.
     *
     * @return string[]
     */
    public function get_tabs(): array {
        $tabs = self::TABS[$this->mode];
        // The settings are a page of the site administration: they need its permission.
        if (!has_capability('moodle/site:config', context_system::instance())) {
            $tabs = array_values(array_diff($tabs, ['settings']));
        }
        return $tabs;
    }

    /**
     * Tab opened when the link names none: always the catalogues (decided by the developer, 02/12/2026). The state of
     * the health checks is in the icon of its tab.
     *
     * @return string
     */
    public function get_default_tab(): string {
        return 'catalogs';
    }

    /**
     * Catalogues the user sees: all of them, or those open to the tenant.
     *
     * @return catalog[]
     */
    public function get_catalogs(): array {
        if ($this->is_site()) {
            return catalog_source::get_all();
        }
        return catalog_source::get_visible();
    }
}
