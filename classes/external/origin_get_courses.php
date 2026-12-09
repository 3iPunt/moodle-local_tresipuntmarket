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

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_tresipuntmarket\local\origin\published_courses;

/**
 * Origin service: shared courses by the UUID of their LTI tool.
 *
 * The site that imports a course asks for it again before creating it, so it uses what is shared now: a course
 * hidden, moved out of the shared category or no longer published is left out, and so is a course out of the scope of
 * the client of the token (origin_search_courses::get_client_filter()).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class origin_get_courses extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'uuids' => new external_multiple_structure(
                new external_value(PARAM_ALPHANUMEXT, 'UUID of the LTI tool of a shared course'),
                'UUIDs, up to ' . published_courses::MAX_PERPAGE
            ),
        ]);
    }

    /**
     * Shared courses by UUID. Unknown or no longer shared ones are left out.
     *
     * @param string[] $uuids UUIDs
     * @return array
     */
    public static function execute(array $uuids): array {
        $params = self::validate_parameters(self::execute_parameters(), ['uuids' => $uuids]);
        $category = origin_search_courses::require_origin();
        $filter = origin_search_courses::get_client_filter();

        $courses = (new published_courses($category, $filter))->get_by_uuids($params['uuids']);
        return ['courses' => array_map(static fn($course) => (array)$course, $courses)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courses' => new external_multiple_structure(origin_search_courses::course_structure(), 'Courses found'),
        ]);
    }
}
