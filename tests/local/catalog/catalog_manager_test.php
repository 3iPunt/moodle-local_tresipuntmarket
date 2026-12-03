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

namespace local_tresipuntmarket\local\catalog;

use context_coursecat;
use context_system;
use core_component;
use local_tresipuntmarket\local\log\error_logger;

/**
 * Tests of the catalogue manager: visibility, permissions, tenants and management.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\catalog\catalog_manager
 */
final class catalog_manager_test extends \advanced_testcase {
    /**
     * A user with a system role that has the given capabilities.
     *
     * @param string[] $capabilities Capabilities
     * @return \stdClass User
     */
    private function create_user_with(array $capabilities): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, context_system::instance()->id, true);
        }
        role_assign($roleid, $user->id, context_system::instance()->id);
        return $user;
    }

    /**
     * An installed connector, for what needs one, or null.
     *
     * @return string|null
     */
    private function get_installed_provider(): ?string {
        $plugins = core_component::get_plugin_list(catalog_manager::PROVIDER_TYPE);
        return $plugins ? (string)array_key_first($plugins) : null;
    }

    /**
     * A user with :view uses an enabled catalogue; a disabled one only those who manage catalogues.
     *
     * @return void
     */
    public function test_require_use_and_visibility(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $enabled = $generator->create_catalog();
        $disabled = $generator->create_catalog(['enabled' => 0]);

        $viewer = $this->create_user_with([catalog_manager::CAP_VIEW]);
        $this->setUser($viewer);
        catalog_manager::require_use($enabled);
        $this->assertTrue(catalog_manager::is_visible_to_user($enabled));
        $this->assertFalse(catalog_manager::is_visible_to_user($disabled));
        try {
            catalog_manager::require_use($disabled);
            $this->fail('A disabled catalogue cannot be used');
        } catch (\moodle_exception $e) {
            // Without tenants (Moodle) the message only says it is disabled.
            $expected = catalog_manager::is_tenancy_available() ? 'catalognotavailable' : 'catalognotavailable_disabled';
            $this->assertSame($expected, $e->errorcode);
        }

        // Importing also needs :manage.
        try {
            catalog_manager::require_manage($enabled);
            $this->fail('Importing needs local/tresipuntmarket:manage');
        } catch (\required_capability_exception $e) {
            $this->assertStringContainsString(get_string('tresipuntmarket:manage', 'local_tresipuntmarket'), $e->getMessage());
        }

        $this->setAdminUser();
        catalog_manager::require_use($disabled);
        catalog_manager::require_manage($disabled);
    }

    /**
     * Without :view nothing can be used.
     *
     * @return void
     */
    public function test_require_use_without_view(): void {
        $this->resetAfterTest();
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(catalog_manager::is_visible_to_user($catalog));
        $this->expectException(\required_capability_exception::class);
        catalog_manager::require_use($catalog);
    }

    /**
     * The market only lists enabled catalogues of installed connectors.
     *
     * @return void
     */
    public function test_get_visible(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $notinstalled = $generator->create_catalog();
        $this->setAdminUser();

        $visible = catalog_manager::get_visible();
        $this->assertArrayNotHasKey($notinstalled->get('id'), $visible, 'A connector that is not installed is hidden');
        $this->assertArrayHasKey($notinstalled->get('id'), catalog_manager::get_all(), 'The panel still lists it');

        $provider = $this->get_installed_provider();
        if ($provider === null) {
            $this->markTestSkipped('No connector installed to check the visible ones.');
        }
        $installed = $generator->create_catalog(['provider' => $provider, 'sortorder' => 1]);
        $disabled = $generator->create_catalog(['provider' => $provider, 'enabled' => 0]);
        $visible = catalog_manager::get_visible();
        $this->assertArrayHasKey($installed->get('id'), $visible);
        $this->assertArrayNotHasKey($disabled->get('id'), $visible);
        $this->assertArrayHasKey($provider, catalog_manager::get_providers());
    }

    /**
     * Moodle Workplace: a catalogue of some tenants is only for their users, in the category of their tenant.
     *
     * @return void
     */
    public function test_tenant_scope(): void {
        if (!catalog_manager::is_tenancy_available()) {
            $this->markTestSkipped('Moodle Workplace tenants are not available.');
        }
        $this->resetAfterTest();

        /** @var \tool_tenant_generator $tenantgenerator */
        $tenantgenerator = $this->getDataGenerator()->get_plugin_generator('tool_tenant');
        $tenanta = $tenantgenerator->create_tenant(['categoryid' => $this->getDataGenerator()->create_category()->id]);
        $tenantb = $tenantgenerator->create_tenant(['categoryid' => $this->getDataGenerator()->create_category()->id]);

        $usera = $this->create_user_with([catalog_manager::CAP_VIEW]);
        $userb = $this->create_user_with([catalog_manager::CAP_VIEW]);
        $tenantgenerator->allocate_user($usera->id, $tenanta->id);
        $tenantgenerator->allocate_user($userb->id, $tenantb->id);

        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $catalog = $generator->create_catalog(['scope' => catalog::SCOPE_TENANTS, 'tenantids' => [$tenanta->id]]);
        $forall = $generator->create_catalog();

        $this->assertSame([(int)$tenanta->id], $catalog->get_tenant_ids());

        $this->setUser($usera);
        $this->assertTrue(catalog_manager::is_visible_to_user($catalog));
        $this->assertEquals(context_coursecat::instance($tenanta->categoryid), catalog_manager::get_context($catalog));
        $this->assertEquals(context_system::instance(), catalog_manager::get_context($forall));
        // The usage of a content is counted in the tenant of the user, whatever the scope of the catalogue.
        $this->assertEquals(context_coursecat::instance($tenanta->categoryid), catalog_manager::get_usage_context());

        $this->setUser($userb);
        $this->assertFalse(catalog_manager::is_visible_to_user($catalog));
        $this->assertTrue(catalog_manager::is_visible_to_user($forall));
        try {
            catalog_manager::require_use($catalog);
            $this->fail('A tenant cannot use the catalogue of another one');
        } catch (\moodle_exception $e) {
            $this->assertSame('catalognotavailable', $e->errorcode);
        }

        $this->assertEquals(context_coursecat::instance($tenantb->categoryid), catalog_manager::get_usage_context());

        $this->setAdminUser();
        catalog_manager::require_use($catalog);
        $this->assertArrayHasKey((int)$tenanta->id, catalog_manager::get_tenant_options());
        $this->assertEquals(context_system::instance(), catalog_manager::get_usage_context());
    }

    /**
     * Without tenants the usage of a content is counted in the whole site.
     *
     * @return void
     */
    public function test_usage_context_without_tenants(): void {
        if (catalog_manager::is_tenancy_available()) {
            $this->markTestSkipped('Moodle Workplace: test_tenant_scope covers it.');
        }
        $this->resetAfterTest();
        $this->setUser($this->create_user_with([catalog_manager::CAP_VIEW]));
        $this->assertEquals(context_system::instance(), catalog_manager::get_usage_context());
    }

    /**
     * Data is checked against the connection fields of the connector, and secrets are never required twice.
     *
     * @return void
     */
    public function test_validate_data(): void {
        $this->resetAfterTest();

        $errors = catalog_manager::validate_data((object)['provider' => 'notinstalled', 'name' => ' ', 'primarycolor' => 'red']);
        $this->assertArrayHasKey('provider', $errors);
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('primarycolor', $errors);

        $provider = $this->get_installed_provider();
        if ($provider === null) {
            $this->markTestSkipped('No connector installed to check its connection fields.');
        }
        $definition = catalog_manager::get_config_definition($provider);
        $required = array_keys(array_filter($definition, static fn(array $field): bool => !empty($field['required'])));
        $errors = catalog_manager::validate_data((object)['provider' => $provider, 'name' => 'Catalogue']);
        foreach ($required as $name) {
            $this->assertArrayHasKey($name, $errors, "Required field {$name}");
        }

        [$config, $secrets] = $this->fill_definition($definition);
        $this->assertSame([], catalog_manager::validate_data((object)[
            'provider' => $provider,
            'name' => 'Catalogue',
            'config' => $config,
            'secrets' => $secrets,
        ]));
    }

    /**
     * A new URL does not take the saved secrets with it: they have to be typed again, so a mistaken URL never gets
     * the key of the catalogue. The same URL written otherwise (final slash, case of the host) keeps them.
     *
     * @return void
     */
    public function test_new_address_needs_the_secrets_again(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $provider = $this->get_installed_provider();
        if ($provider === null) {
            $this->markTestSkipped('No connector installed to create a catalogue through the manager.');
        }
        $definition = catalog_manager::get_config_definition($provider);
        $urls = array_keys(array_filter($definition, static fn(array $field): bool => $field['type'] === 'url'));
        $keys = array_keys(array_filter($definition, static fn(array $field): bool => $field['type'] === 'password'));
        if (!$urls || !$keys) {
            $this->markTestSkipped('The connector has no URL or no key.');
        }
        [$config, $secrets] = $this->fill_definition($definition);
        $catalog = catalog_manager::create((object)[
            'provider' => $provider,
            'name' => 'Catalogue',
            'config' => $config,
            'secrets' => $secrets,
        ]);
        $empty = array_fill_keys($keys, '');

        $same = $config;
        $moved = $config;
        foreach ($urls as $name) {
            $same[$name] = 'https://Catalogue.example.com';
            $moved[$name] = 'https://other.example.com/';
        }
        $this->assertFalse(catalog_manager::changes_address($catalog, $same));
        $this->assertFalse(catalog_manager::changes_address($catalog, []));
        $this->assertSame([], catalog_manager::validate_data((object)['config' => $same, 'secrets' => $empty], $catalog));

        $this->assertTrue(catalog_manager::changes_address($catalog, $moved));
        $errors = catalog_manager::validate_data((object)['config' => $moved, 'secrets' => $empty], $catalog);
        foreach ($keys as $name) {
            $this->assertSame(get_string('catalogsecret_retype', 'local_tresipuntmarket'), $errors[$name]);
        }
        try {
            catalog_manager::update($catalog, (object)['config' => $moved, 'secrets' => $empty]);
            $this->fail('A new URL was saved with the old key');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidcatalogdata', $e->errorcode);
        }
        $saved = catalog_manager::get($catalog->get('id'));
        foreach ($urls as $name) {
            $this->assertSame($config[$name], $saved->get('config')[$name]);
        }

        // Typed again, the new URL is saved with the new key.
        $typed = array_map(static fn(string $value): string => 'new-' . $value, $secrets);
        catalog_manager::update($saved, (object)['config' => $moved, 'secrets' => $typed]);
        $saved = catalog_manager::get($catalog->get('id'));
        foreach ($keys as $name) {
            $this->assertSame('new-secret-' . $name, $saved->get_secret($name));
        }
    }

    /**
     * Create, change, enable and delete a catalogue, with their events; deleting keeps the errors without catalogue.
     *
     * @return void
     */
    public function test_create_update_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $provider = $this->get_installed_provider();
        if ($provider === null) {
            $this->markTestSkipped('No connector installed to create a catalogue through the manager.');
        }
        [$config, $secrets] = $this->fill_definition(catalog_manager::get_config_definition($provider));

        $sink = $this->redirectEvents();
        $catalog = catalog_manager::create((object)[
            'provider' => $provider,
            'name' => 'First catalogue',
            'primarycolor' => '#0F6CBF',
            'config' => $config,
            'secrets' => $secrets,
        ]);
        $events = $sink->get_events();
        $this->assertInstanceOf(\local_tresipuntmarket\event\catalog_created::class, reset($events));
        $this->assertSame('#0f6cbf', $catalog->get_primary_color());
        foreach ($secrets as $name => $value) {
            $this->assertSame($value, $catalog->get_secret($name));
        }

        // An empty secret in the form keeps the stored one.
        $sink->clear();
        catalog_manager::update($catalog, (object)[
            'name' => 'Renamed',
            'secrets' => array_fill_keys(array_keys($secrets), ''),
        ]);
        $catalog = catalog_manager::get($catalog->get('id'));
        $this->assertSame('Renamed', $catalog->get('name'));
        foreach ($secrets as $name => $value) {
            $this->assertSame($value, $catalog->get_secret($name));
        }
        catalog_manager::set_enabled($catalog, false);
        $events = $sink->get_events();
        $this->assertCount(2, $events);
        $this->assertSame(0, end($events)->other['enabled']);

        // Deleting: usage rows go, errors stay without catalogue.
        $id = (int)$catalog->get('id');
        $DB->insert_record('local_tresipuntmarket_import', (object)[
            'catalogid' => $id, 'contentid' => 'x', 'courseid' => SITEID, 'cmid' => 0, 'userid' => 0, 'timecreated' => time(),
        ]);
        $errorid = error_logger::log($id, error_logger::TYPE_API, 'Failure');
        $this->assertSame(1, catalog_manager::count_imports($catalog));

        $sink->clear();
        catalog_manager::delete($catalog);
        $this->assertFalse($DB->record_exists(catalog::TABLE, ['id' => $id]));
        $this->assertFalse($DB->record_exists('local_tresipuntmarket_import', ['catalogid' => $id]));
        $this->assertNull($DB->get_field(error_logger::TABLE, 'catalogid', ['id' => $errorid]));
        $events = $sink->get_events();
        $this->assertInstanceOf(\local_tresipuntmarket\event\catalog_deleted::class, reset($events));
        $this->assertSame($id, (int)reset($events)->objectid);
        $sink->close();
    }

    /**
     * A failed connection test stores its result, logs the error and triggers its event.
     *
     * @return void
     */
    public function test_test_connection_failure(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        // The connector of the generator is not installed: the test fails without reaching any network.
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();
        $sink = $this->redirectEvents();
        $result = catalog_manager::test_connection($catalog);
        $events = $sink->get_events();
        $sink->close();

        $this->assertFalse($result->is_ok());
        $this->assertArrayHasKey('elapsedms', $result->get_details());
        $record = $DB->get_record(catalog::TABLE, ['id' => $catalog->get('id')]);
        $this->assertGreaterThan(0, (int)$record->timelasttest);
        $this->assertSame(0, (int)$record->lasttestok);
        $this->assertTrue($DB->record_exists(error_logger::TABLE, [
            'catalogid' => $catalog->get('id'),
            'type' => error_logger::TYPE_CONNECTION,
        ]));
        $this->assertInstanceOf(\local_tresipuntmarket\event\catalog_connection_tested::class, reset($events));
        $this->assertSame(0, reset($events)->other['success']);

        // An unsaved catalogue (tested from the form) stores nothing.
        $count = $DB->count_records(error_logger::TABLE);
        $unsaved = new catalog(0, (object)['provider' => 'phpunitfake', 'name' => 'Unsaved']);
        $this->assertFalse(catalog_manager::test_connection($unsaved)->is_ok());
        $this->assertSame($count, $DB->count_records(error_logger::TABLE));
    }

    /**
     * Valid values for every connection field of a connector.
     *
     * @param array $definition Connection fields
     * @return array{0: array, 1: array} Settings and secrets
     */
    private function fill_definition(array $definition): array {
        $config = [];
        $secrets = [];
        foreach ($definition as $name => $field) {
            switch ($field['type']) {
                case 'password':
                    $secrets[$name] = 'secret-' . $name;
                    break;
                case 'url':
                    $config[$name] = 'https://catalogue.example.com/';
                    break;
                case 'int':
                    $config[$name] = '5';
                    break;
                case 'select':
                    $config[$name] = (string)array_key_first($field['options']);
                    break;
                default:
                    $config[$name] = 'value';
            }
        }
        return [$config, $secrets];
    }
}
