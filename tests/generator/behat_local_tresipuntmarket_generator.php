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

use local_tresipuntmarket\local\catalog\catalog;

/**
 * Behat data generator of local_tresipuntmarket.
 *
 * Enables «the following "local_tresipuntmarket > …" exist:»:
 *
 *   And the following "local_tresipuntmarket > catalogs" exist:
 *     | name             | url                        | ltitool         | enabled |
 *     | Corporate campus | https://campus.example.com | Campus LTI tool | 1       |
 *   And the following "local_tresipuntmarket > errors" exist:
 *     | catalog          | type       | message                       | timecreated     |
 *     | Corporate campus | connection | The remote site did not reply | ##2 days ago##  |
 *   And the following "local_tresipuntmarket > cached courses" exist:
 *     | catalog          | name         | minutes |
 *     | Corporate campus | Team meeting | 30      |
 *   And the following "local_tresipuntmarket > clients" exist:
 *     | name         | url                       | status    | registration |
 *     | Campus Norte | https://norte.example.com | suspended | complete     |
 *   And the following "local_tresipuntmarket > published courses" exist:
 *     | fullname    | shortname | category | status   |
 *     | Spreadsheet | sheet     | SHARED   | disabled |
 *
 * Catalogues are of the Moodle connector unless the table names another provider; ltitool is the name of a site
 * LTI tool (mod_lti > tool types); mode is origin unless it says core. Errors take the catalogue by its name and the
 * user by its username. Cached courses go to the cached catalogue of a catalogue in the core mode, so its search
 * page never calls the remote site. Clients of the catalogue provider take their service user by its username (a new
 * one if missing) and their status as active, suspended or revoked; their LTI registration is complete unless the
 * table says draft or none. Published courses take their category by its idnumber, and the status of their
 * publication as enabled (offered) or disabled (withdrawn).
 *
 * @package     local_tresipuntmarket
 * @category    test
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_tresipuntmarket_generator extends behat_generator_base {
    /** @var string Connector of the catalogues of the features: the one that ships with the plugin. */
    private const PROVIDER = 'moodle';

    /** @var string Address of a catalogue when the table gives none. It is never called: no step tests a connection. */
    private const DEFAULT_URL = 'https://campus.example.com';

    /** @var string Token of a catalogue when the table gives none. */
    private const DEFAULT_TOKEN = 'behattoken';

    /**
     * Entities this generator can create.
     *
     * @return array[]
     */
    protected function get_creatable_entities(): array {
        return [
            'catalogs' => [
                'singular' => 'catalog',
                'datagenerator' => 'catalog',
                'required' => ['name'],
                'switchids' => ['ltitool' => 'ltitypeid'],
            ],
            'errors' => [
                'singular' => 'error',
                'datagenerator' => 'error',
                'required' => ['type', 'message'],
                'switchids' => ['catalog' => 'catalogid', 'user' => 'userid'],
            ],
            'cached courses' => [
                'singular' => 'cached course',
                'datagenerator' => 'cached_course',
                'required' => ['catalog', 'name'],
                'switchids' => ['catalog' => 'catalogid'],
            ],
            'clients' => [
                'singular' => 'client',
                'datagenerator' => 'client',
                'required' => ['name'],
                'switchids' => ['user' => 'userid'],
            ],
            'published courses' => [
                'singular' => 'published course',
                'datagenerator' => 'published_course',
                'required' => ['fullname', 'shortname', 'category'],
                'switchids' => ['category' => 'category'],
            ],
        ];
    }

    /**
     * Turn the columns of a client of the provider into the record the plugin generator takes.
     *
     * @param array $data Columns of the table
     * @return array Record for local_tresipuntmarket_generator::create_client()
     */
    protected function preprocess_client(array $data): array {
        $statuses = [
            'active' => \local_tresipuntmarket\local\origin\client::STATUS_ACTIVE,
            'suspended' => \local_tresipuntmarket\local\origin\client::STATUS_SUSPENDED,
            'revoked' => \local_tresipuntmarket\local\origin\client::STATUS_REVOKED,
        ];
        if (isset($data['status'])) {
            $data['status'] = $statuses[$data['status']] ?? (int)$data['status'];
        }
        foreach (['expirymonths', 'timeexpires', 'lastaccess'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = (int)$data[$field];
            }
        }
        return $data;
    }

    /**
     * Turn the status of the publication of a published course into the one of enrol_lti.
     *
     * @param array $data Columns of the table
     * @return array Record for local_tresipuntmarket_generator::create_published_course()
     */
    protected function preprocess_published_course(array $data): array {
        if (isset($data['status'])) {
            $data['status'] = $data['status'] === 'disabled' ? ENROL_INSTANCE_DISABLED : ENROL_INSTANCE_ENABLED;
        }
        return $data;
    }

    /**
     * Turn the columns of a catalogue into the record the plugin generator takes.
     *
     * The plugin generator defaults to the connector of the PHPUnit fixtures, which is not installed, and the panel and
     * the selector only work with catalogues of an installed connector: the features get the Moodle one. Its address
     * goes to the connection settings and its token to the encrypted secrets, as the panel form saves them.
     *
     * @param array $data Columns of the table
     * @return array Record for local_tresipuntmarket_generator::create_catalog()
     */
    protected function preprocess_catalog(array $data): array {
        $data['provider'] = $data['provider'] ?? self::PROVIDER;
        $data['config'] = ['url' => $data['url'] ?? self::DEFAULT_URL, 'mode' => $data['mode'] ?? 'origin'];
        $data['secrets'] = ['token' => $data['token'] ?? self::DEFAULT_TOKEN];
        unset($data['url'], $data['token'], $data['mode']);

        // Table cells are strings: the persistent wants numbers in its numeric fields.
        foreach (['ltitypeid', 'enabled', 'showname', 'cachettl', 'launchcontainer', 'sortorder'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = (int)$data[$field];
            }
        }
        return $data;
    }

    /**
     * Id of a site LTI tool from its name.
     *
     * @param string $name Name of the tool
     * @return int
     */
    protected function get_ltitool_id(string $name): int {
        global $DB;

        $id = $DB->get_field('lti_types', 'id', ['name' => $name, 'course' => SITEID]);
        if (!$id) {
            throw new Exception('The site LTI tool "' . $name . '" does not exist');
        }
        return (int)$id;
    }

    /**
     * Id of a catalogue from its name.
     *
     * @param string $name Name of the catalogue
     * @return int
     */
    protected function get_catalog_id(string $name): int {
        global $DB;

        $id = $DB->get_field(catalog::TABLE, 'id', ['name' => $name]);
        if (!$id) {
            throw new Exception('The catalogue "' . $name . '" does not exist');
        }
        return (int)$id;
    }
}
