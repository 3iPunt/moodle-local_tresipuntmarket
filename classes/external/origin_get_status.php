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

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core\clock;
use core\di;
use core_external\external_single_structure;
use core_external\external_value;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_filter;
use local_tresipuntmarket\local\origin\published_courses;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\local\origin\site_setup;
use moodle_url;

/**
 * Origin service: whether this site shares its courses, how many and with which version.
 *
 * For the connection test of the client site. Unlike the other origin services it answers also when "Share my
 * courses" is off or LTI is disabled, to say so; it only needs local/tresipuntmarket:consume. The number of courses
 * is 0 while nothing is shared.
 *
 * Since the catalogue provider, also "client" (the state, scope and expiry of the access of the client of the token:
 * it answers a client that is not active too, so the test says why) and "identity" (name, description and colour of
 * the provider). Both are optional, so a client site older than them ignores them, and "client" is left out for a
 * token of a user of no client. "courses" counts what the client of the token sees: 0 if it is not active.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class origin_get_status extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Status of the origin.
     *
     * @return array
     */
    public static function execute(): array {
        global $CFG;

        self::validate_parameters(self::execute_parameters(), []);
        $context = context_system::instance();
        self::validate_context($context);
        require_capability(share::CAPABILITY, $context);

        $sharing = share::is_enabled();
        $category = $sharing ? share::get_category() : null;
        $lti = share::is_lti_available();
        $plugin = \core_plugin_manager::instance()->get_plugin_info('local_tresipuntmarket');
        $client = origin_search_courses::get_client();

        $courses = 0;
        if ($category && $lti && (!$client || $client->is_active())) {
            $filter = $client ? client_filter::for_client($client) : null;
            $courses = (new published_courses($category, $filter))->count();
        }

        $status = [
            'sharing' => $sharing,
            'categoryset' => $category !== null,
            'enrolltienabled' => enrol_is_enabled('lti'),
            'authltienabled' => is_enabled_auth('lti'),
            'courses' => $courses,
            'launchurl' => (new moodle_url('/enrol/lti/launch.php'))->out(false),
            'release' => (string)($plugin->release ?? ''),
            'version' => (int)($plugin->versiondisk ?? 0),
            'forcelogin' => !empty($CFG->forcelogin),
            'frameembedding' => !empty($CFG->allowframembedding),
            'identity' => self::get_identity(),
        ];
        if ($client) {
            $status['client'] = [
                'state' => $client->get_state(),
                'tokenvaliduntil' => self::get_token_valid_until($client),
                'scope' => (string)$client->get('scope'),
            ];
        }
        return $status;
    }

    /**
     * Identity of the provider for the client sites: what Provider › Settings › Identity says, and the name of this
     * site when no name is set there.
     *
     * @return array name, description and color (#rrggbb, or empty)
     */
    private static function get_identity(): array {
        global $SITE;
        $identity = site_setup::get_identity();
        $name = $identity->name !== '' ? $identity->name : (string)$SITE->fullname;
        $context = context_system::instance();
        $plain = static fn(string $text): string => trim(html_entity_decode(
            strip_tags(format_string($text, true, ['context' => $context, 'escape' => false])),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        ));
        return [
            'name' => $plain($name),
            'description' => $plain($identity->description),
            'color' => $identity->color,
        ];
    }

    /**
     * Until when the token of the call is valid.
     *
     * It is the expiry of the current token of the client, except during the grace of "Renew": then the previous
     * token still works, and if the call comes with it, that one is about to expire. The token of the call is only
     * compared with the previous one in the database, never kept nor returned.
     *
     * @param client $client The client of the user of the token
     * @return int Time, 0 if it does not expire
     */
    private static function get_token_valid_until(client $client): int {
        global $DB;
        $previd = (int)$client->get('prevtokenid');
        $prevuntil = (int)$client->get('prevtokenuntil');
        if ($previd && $prevuntil > di::get(clock::class)->time()) {
            $token = optional_param('wstoken', '', PARAM_ALPHANUM);
            if ($token !== '' && $DB->record_exists('external_tokens', ['id' => $previd, 'token' => $token])) {
                return $prevuntil;
            }
        }
        return (int)$client->get('timeexpires');
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'sharing' => new external_value(PARAM_BOOL, 'Whether "Share my courses" is on'),
            'categoryset' => new external_value(PARAM_BOOL, 'Whether the shared category is set and exists'),
            'enrolltienabled' => new external_value(PARAM_BOOL, 'Whether the LTI enrolment ("Publish as LTI tool") is enabled'),
            'authltienabled' => new external_value(PARAM_BOOL, 'Whether the LTI authentication is enabled'),
            'courses' => new external_value(PARAM_INT, 'Courses shared: 0 while nothing is shared'),
            'launchurl' => new external_value(PARAM_URL, 'LTI 1.3 launch URL of this site (tool URL in the platform)'),
            'release' => new external_value(PARAM_TEXT, 'Release of Tresipunt Market in this site'),
            'version' => new external_value(PARAM_INT, 'Version of Tresipunt Market in this site'),
            'forcelogin' => new external_value(PARAM_BOOL, 'Whether this site requires login to see course images'),
            'frameembedding' => new external_value(
                PARAM_BOOL,
                'Whether this site can be embedded in frames: without it, a launch shows an "Open tool" link'
            ),
            'client' => new external_single_structure([
                'state' => new external_value(
                    PARAM_ALPHA,
                    'State of the access: ' . implode(', ', client::STATES) . '; only active reads the catalogue'
                ),
                'tokenvaliduntil' => new external_value(
                    PARAM_INT,
                    'Until when the token of the call is valid, 0 if it does not expire'
                ),
                'scope' => new external_value(PARAM_ALPHA, 'What it sees: all (the whole offer) or selection'),
            ], 'Access of the client of the token; missing for a token of a user of no client', VALUE_OPTIONAL),
            'identity' => new external_single_structure([
                'name' => new external_value(PARAM_TEXT, 'Name of the catalogue for the client sites'),
                'description' => new external_value(PARAM_TEXT, 'Short description, empty if none'),
                'color' => new external_value(PARAM_TEXT, 'Colour as #rrggbb, empty if none'),
            ], 'Identity of the provider, to fill the catalogue of the client site', VALUE_OPTIONAL),
        ]);
    }
}
