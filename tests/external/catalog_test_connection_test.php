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

namespace local_tresipuntmarket\external;

use core_component;
use core_external\external_api;
use local_tresipuntmarket\local\catalog\catalog_manager;

/**
 * Tests of "Test connection" in the form of a catalogue: a new URL with the key left empty sends nothing.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\external\catalog_test_connection
 */
final class catalog_test_connection_test extends \advanced_testcase {
    /**
     * Changing the URL of a saved catalogue without typing its key again: the test does not run (the saved key would go
     * to the new address), says why, and the catalogue keeps its last test.
     *
     * @return void
     */
    public function test_new_url_without_the_key(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $plugins = core_component::get_plugin_list(catalog_manager::PROVIDER_TYPE);
        if (!$plugins) {
            $this->markTestSkipped('No connector installed.');
        }
        $provider = (string)array_key_first($plugins);
        $definition = catalog_manager::get_config_definition($provider);
        $config = [];
        $secrets = [];
        $form = [];
        foreach ($definition as $name => $field) {
            if ($field['type'] === 'password') {
                $secrets[$name] = 'secret-' . $name;
                $form[$name] = '';
            } else if ($field['type'] === 'url') {
                $config[$name] = 'https://catalogue.example.com';
                $form[$name] = 'https://other.example.com';
            } else if ($field['type'] === 'select') {
                $config[$name] = (string)array_key_first($field['options']);
            } else if ($field['type'] === 'int') {
                $config[$name] = '5';
            } else {
                $config[$name] = 'value';
            }
        }
        if (!$secrets || count($form) === count($secrets)) {
            $this->markTestSkipped('The connector has no URL or no key.');
        }
        $catalog = catalog_manager::create((object)[
            'provider' => $provider,
            'name' => 'Catalogue',
            'config' => $config,
            'secrets' => $secrets,
        ]);

        $result = external_api::clean_returnvalue(
            catalog_test_connection::execute_returns(),
            catalog_test_connection::execute((int)$catalog->get('id'), '', json_encode($form))
        );
        $this->assertFalse($result['ok']);
        $this->assertFalse($result['stored']);
        $this->assertSame(get_string('catalogsecret_retype', 'local_tresipuntmarket'), $result['message']);
        $this->assertSame([], $result['details']);
        $this->assertEmpty(catalog_manager::get($catalog->get('id'))->get('timelasttest'));
    }
}
