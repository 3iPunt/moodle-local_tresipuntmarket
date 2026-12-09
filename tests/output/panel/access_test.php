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

use context_system;
use local_tresipuntmarket\local\origin\share;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');

/**
 * Tests of who opens the panel and the search from the site administration, without moodle/site:config.
 *
 * admin_externalpage_setup() only lets in the pages it finds in the tree of the user, and checks them with
 * check_access(): what these tests ask of the tree is what the panel and the search need to open.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\output\panel\access
 */
final class access_test extends \advanced_testcase {
    /**
     * Logs in a new user with a role that has these capabilities in the system context.
     *
     * @param string[] $capabilities Capabilities
     * @return void
     */
    private function login_with(array $capabilities): void {
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $roleid = $generator->create_role();
        $systemid = context_system::instance()->id;
        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $systemid);
        }
        role_assign($roleid, $user->id, $systemid);
        $this->setUser($user);
    }

    /**
     * Whether the current user can open a page of the site administration, as admin_externalpage_setup() checks it.
     *
     * @param string $name Name of the page
     * @return bool
     */
    private function can_open(string $name): bool {
        $page = admin_get_root(true, false)->locate($name);
        return $page instanceof \admin_externalpage && $page->check_access();
    }

    /**
     * A catalogue manager who does not configure the site opens the panel in site mode, without its Settings tab.
     *
     * @return void
     */
    public function test_catalogue_manager_without_site_config(): void {
        $this->resetAfterTest();
        $this->login_with(['local/tresipuntmarket:managecatalogs']);
        $this->assertFalse(has_capability('moodle/site:config', context_system::instance()));

        $this->assertTrue($this->can_open('local_tresipuntmarket_panel'));
        $this->assertFalse($this->can_open('local_tresipuntmarket_index'));
        $this->assertNull(admin_get_root(true, false)->locate('local_tresipuntmarket_settings'));

        $access = access::get();
        $this->assertTrue($access->is_site());
        $this->assertSame(['catalogs', 'usage', 'errors', 'audit', 'health'], $access->get_tabs());
    }

    /**
     * Whoever can search the catalogues in the whole site sees the search, not the panel.
     *
     * @return void
     */
    public function test_search_without_site_config(): void {
        $this->resetAfterTest();
        $this->login_with(['local/tresipuntmarket:view']);

        $this->assertTrue($this->can_open('local_tresipuntmarket_index'));
        $this->assertFalse($this->can_open('local_tresipuntmarket_panel'));
    }

    /**
     * Without the capabilities of the plugin, neither page opens, and the panel says which capability is missing.
     *
     * @return void
     */
    public function test_user_without_capabilities(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->assertFalse($this->can_open('local_tresipuntmarket_panel'));
        $this->assertFalse($this->can_open('local_tresipuntmarket_index'));
        $this->expectException(\required_capability_exception::class);
        access::get();
    }

    /**
     * The site administrator keeps every tab, the settings included.
     *
     * @return void
     */
    public function test_site_administrator(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertTrue($this->can_open('local_tresipuntmarket_panel'));
        $this->assertTrue($this->can_open('local_tresipuntmarket_index'));
        $this->assertInstanceOf(\admin_settingpage::class, admin_get_root(true, false)->locate('local_tresipuntmarket_settings'));
        $this->assertSame(access::TABS[access::MODE_SITE], access::get()->get_tabs());
    }

    /**
     * The provider is there from the version whose upgrade creates its tables: before it, nothing of it is offered,
     * and the answer comes from the version, without asking the database about its tables.
     *
     * @return void
     */
    public function test_origin_available_by_version(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $remembered = new \ReflectionProperty(access::class, 'originavailable');
        $remembered->setValue(null, false);

        set_config('version', share::ORIGIN_VERSION - 1, share::COMPONENT);
        $this->assertFalse(access::is_origin_available());
        $this->assertFalse(access::can_manage_origin());

        set_config('version', share::ORIGIN_VERSION, share::COMPONENT);
        $this->assertTrue(access::is_origin_available());
        $this->assertTrue(access::can_manage_origin());
        $remembered->setValue(null, false);
    }
}
