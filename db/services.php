<?php
// This file is part of a plugin for Moodle - http://moodle.org/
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
 * Services.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_tresipuntmarket\external\content_external;

defined('MOODLE_INTERNAL') || die();

$functions = [

        'local_tresipuntmarket_catalog_test_connection' => [
                'classname' => \local_tresipuntmarket\external\catalog_test_connection::class,
                'description' => 'Panel > Test the connection of a catalogue, saved or typed in its form',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
                'capabilities' => 'local/tresipuntmarket:managecatalogs',
        ],

        'local_tresipuntmarket_content_search' => [
                'classname' => content_external::class,
                'methodname' => 'search',
                // It only reads, and may wait on the platform of the catalogue: other requests need not wait for it.
                'readonlysession' => true,
                'description' => 'Content > Search content with filters and pagination',
                'type' => 'read',
                'ajax' => true,
                'loginrequired' => true,
                'capabilities' => 'local/tresipuntmarket:view',
        ],

        'local_tresipuntmarket_content_items' => [
                'classname' => content_external::class,
                'methodname' => 'items',
                // It only reads, and may wait on the platform of the catalogue: other requests need not wait for it.
                'readonlysession' => true,
                'description' => 'Items > Search content for items array',
                'type' => 'read',
                'ajax' => true,
                'loginrequired' => true,
                'capabilities' => 'local/tresipuntmarket:view',
        ],

        'local_tresipuntmarket_content_deploy' => [
                'classname' => content_external::class,
                'methodname' => 'deploy',
                'description' => 'Deploy > Deploy content for id',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
                'capabilities' => 'local/tresipuntmarket:manage, moodle/course:create',
        ],

        // Origin ("Share my courses"): another site with this plugin reads the courses this site shares.
        'local_tresipuntmarket_origin_get_courses' => [
                'classname' => \local_tresipuntmarket\external\origin_get_courses::class,
                'description' => 'Origin > Shared courses by the UUID of their LTI tool',
                'type' => 'read',
                'ajax' => false,
                'loginrequired' => true,
                'capabilities' => 'local/tresipuntmarket:consume',
        ],

        'local_tresipuntmarket_origin_get_status' => [
                'classname' => \local_tresipuntmarket\external\origin_get_status::class,
                'description' => 'Origin > Whether this site shares its courses, how many and with which version',
                'type' => 'read',
                'ajax' => false,
                'loginrequired' => true,
                'capabilities' => 'local/tresipuntmarket:consume',
        ],

        'local_tresipuntmarket_origin_search_courses' => [
                'classname' => \local_tresipuntmarket\external\origin_search_courses::class,
                'description' => 'Origin > Search the shared courses, with filters and pagination',
                'type' => 'read',
                'ajax' => false,
                'loginrequired' => true,
                'capabilities' => 'local/tresipuntmarket:consume',
        ],

        // Catalogue provider: the pages of the provider ask them; they are not in the service of the client sites.
        'local_tresipuntmarket_origin_category_impact' => [
                'classname' => \local_tresipuntmarket\external\origin_category_impact::class,
                'description' => 'Provider > Settings > What changing the shared category would do to the offer and the clients',
                'type' => 'read',
                'ajax' => true,
                'readonlysession' => true,
                'loginrequired' => true,
                'capabilities' => 'local/tresipuntmarket:manageprovider, moodle/site:config',
        ],

        'local_tresipuntmarket_origin_scope_courses' => [
                'classname' => \local_tresipuntmarket\external\origin_scope_courses::class,
                'description' => 'Provider > Client > Search the courses of the offer for what a client can see',
                'type' => 'read',
                'ajax' => true,
                'readonlysession' => true,
                'loginrequired' => true,
                'capabilities' => 'local/tresipuntmarket:manageprovider',
        ],

];

$services = [
    'local_tresipuntmarket' => [
        'functions' => [
                'local_tresipuntmarket_content_search',
                'local_tresipuntmarket_content_items',
                'local_tresipuntmarket_content_deploy',
        ],
        'shortname' => 'tresipuntmarket',
        'downloadfiles' => 0,
        'restrictedusers' => 1,
        'enabled' => 0,
    ],
    // Service of "Share my courses", which the client sites (connector "Moodle") call: one token per client, each of a
    // user with local/tresipuntmarket:consume. Enabled, and open to any user with a token, because the functions only
    // answer when "Share my courses" is on and the user has that permission: the administrator only creates tokens.
    // Its name and short name are in \local_tresipuntmarket\local\origin\share.
    'Tresipunt Market' => [
        'functions' => [
                'core_webservice_get_site_info',
                'local_tresipuntmarket_origin_get_courses',
                'local_tresipuntmarket_origin_get_status',
                'local_tresipuntmarket_origin_search_courses',
        ],
        'shortname' => 'local_tresipuntmarket',
        'downloadfiles' => 0,
        'restrictedusers' => 0,
        'enabled' => 1,
    ],
];
