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
use core_external\external_single_structure;
use core_external\external_value;
use local_tresipuntmarket\local\origin\published_courses;
use local_tresipuntmarket\local\origin\share;
use moodle_url;

/**
 * Origin service: whether this site shares its courses, how many and with which version.
 *
 * For the connection test of the client site. Unlike the other origin services it answers also when "Share my
 * courses" is off or LTI is disabled, to say so; it only needs local/tresipuntmarket:consume. The number of courses
 * is 0 while nothing is shared.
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

        return [
            'sharing' => $sharing,
            'categoryset' => $category !== null,
            'enrolltienabled' => enrol_is_enabled('lti'),
            'authltienabled' => is_enabled_auth('lti'),
            'courses' => $category && $lti ? (new published_courses($category))->count() : 0,
            'launchurl' => (new moodle_url('/enrol/lti/launch.php'))->out(false),
            'release' => (string)($plugin->release ?? ''),
            'version' => (int)($plugin->versiondisk ?? 0),
            'forcelogin' => !empty($CFG->forcelogin),
            'frameembedding' => !empty($CFG->allowframembedding),
        ];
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
        ]);
    }
}
