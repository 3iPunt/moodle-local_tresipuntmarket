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
use local_tresipuntmarket\local\origin\share;
use moodle_exception;
use moodle_url;
use required_capability_exception;

/**
 * Who opens the panel and what they see.
 *
 * Two roles (navigation A, Decision 7): "Your catalogues" (destination), the panel of the catalogues, and "Catalogue
 * provider" (origin), the pages of panel/origin*.php.
 * - Site: whoever has local/tresipuntmarket:managecatalogs in the system context; sees every tab of the destination.
 * - Tenant (Workplace): whoever can use the catalogues in the category of their tenant; sees its catalogues
 *   read-only and the usage of its tenant, and cannot create or change anything. Never the provider: it is of the site.
 * - Provider: whoever has local/tresipuntmarket:manageprovider in the system context. With only that, the panel opens
 *   on the provider and there is no switch between roles.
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

    /** @var string Role that brings courses from other sites: the panel of the catalogues. */
    public const ROLE_DESTINATION = 'destination';

    /** @var string Role that offers the courses of this site to other sites: the catalogue provider. */
    public const ROLE_ORIGIN = 'origin';

    /** @var string Capability of the catalogue provider. */
    public const ORIGIN_CAPABILITY = 'local/tresipuntmarket:manageprovider';

    /** @var string[] Pages of the tabs of the provider, in the order of the design, in panel/. */
    public const ORIGIN_PAGES = [
        'summary' => 'origin.php',
        'clients' => 'origin_clients.php',
        'courses' => 'origin_courses.php',
        'settings' => 'origin_settings.php',
        'health' => 'origin_health.php',
    ];

    /** @var bool Whether the provider was found installed in this request (only a positive answer is kept). */
    private static bool $originavailable = false;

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

    /** @var bool Whether the user can open "Your catalogues". */
    public bool $destination = true;

    /**
     * Works out the access of the current user to "Your catalogues".
     *
     * @return self
     * @throws required_capability_exception If the user can use neither mode
     */
    public static function get(): self {
        $access = self::find();
        if (!$access) {
            throw new required_capability_exception(
                context_system::instance(),
                'local/tresipuntmarket:managecatalogs',
                'nopermissions',
                ''
            );
        }
        return $access;
    }

    /**
     * The access of the current user to "Your catalogues", or null when they have none.
     *
     * @return self|null
     */
    public static function find(): ?self {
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
        return null;
    }

    /**
     * Works out the access of the current user to the catalogue provider.
     *
     * @return self In site mode; destination says whether the user can also open "Your catalogues"
     * @throws moodle_exception origin_unavailable before the upgrade that installs the provider
     * @throws required_capability_exception Without local/tresipuntmarket:manageprovider
     */
    public static function get_origin(): self {
        if (!self::is_origin_available()) {
            throw new moodle_exception('origin_unavailable', 'local_tresipuntmarket');
        }
        $system = context_system::instance();
        require_capability(self::ORIGIN_CAPABILITY, $system);
        $destination = self::find();
        $access = new self();
        $access->mode = self::MODE_SITE;
        $access->context = $system;
        // A tenant administrator never gets the switch: the provider is of the site.
        $access->destination = $destination !== null && $destination->is_site();
        return $access;
    }

    /**
     * Whether the catalogue provider is installed: the upgrade that creates its tables has run (share::ORIGIN_VERSION)
     * and its capability exists.
     *
     * Between deploying the code and running the upgrade they do not, and everything loaded on each request
     * (settings.php, lib.php, the header of the panel) must go on as before: has_capability() with a capability that
     * does not exist warns on every page. Both come from caches: no query about the structure of the database.
     *
     * @return bool
     */
    public static function is_origin_available(): bool {
        if (self::$originavailable) {
            return true;
        }
        if (!share::is_origin_installed() || !get_capability_info(self::ORIGIN_CAPABILITY)) {
            return false;
        }
        self::$originavailable = true;
        return true;
    }

    /**
     * Whether the current user can manage the catalogue provider, without warnings before the upgrade.
     *
     * @return bool
     */
    public static function can_manage_origin(): bool {
        return self::is_origin_available() && has_capability(self::ORIGIN_CAPABILITY, context_system::instance());
    }

    /**
     * URL of a tab of the provider.
     *
     * @param string $tab One of ORIGIN_PAGES
     * @param array $params Parameters
     * @return moodle_url
     */
    public static function get_origin_url(string $tab, array $params = []): moodle_url {
        $page = self::ORIGIN_PAGES[$tab] ?? self::ORIGIN_PAGES['summary'];
        return new moodle_url('/local/tresipuntmarket/panel/' . $page, $params);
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
     * Roles the user can switch between: "Your catalogues" and, of the site, the catalogue provider.
     *
     * @return string[] ROLE_* in the order of the switch
     */
    public function get_roles(): array {
        $roles = [];
        if ($this->destination) {
            $roles[] = self::ROLE_DESTINATION;
        }
        if ($this->is_site() && self::can_manage_origin()) {
            $roles[] = self::ROLE_ORIGIN;
        }
        return $roles;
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
     * Tabs of the provider the user can open.
     *
     * @return string[] Keys of ORIGIN_PAGES
     */
    public function get_origin_tabs(): array {
        $tabs = array_keys(self::ORIGIN_PAGES);
        // Provider › Settings is a page of the site administration, as the Settings tab of the panel.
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
