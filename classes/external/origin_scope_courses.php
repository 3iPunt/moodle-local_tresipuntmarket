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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_tresipuntmarket\local\origin\published_courses;
use local_tresipuntmarket\local\origin\share;

/**
 * Provider service (AJAX): courses of the offer whose name, short name or summary has some words, for the search of
 * "What it can see" in the record of a client.
 *
 * The whole offer, whatever the scope of any client: the administrator is choosing what a client sees. Nothing while
 * no category is shared.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class origin_scope_courses extends external_api {
    /** @var string Permission of the pages and services of the catalogue provider. */
    public const CAPABILITY = 'local/tresipuntmarket:manageprovider';

    /** @var int Courses returned when the call does not say how many. */
    public const DEFAULT_LIMIT = 20;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            // Raw on purpose: PARAM_TEXT would reject a query with tags instead of cleaning it (published_courses does).
            'query' => new external_value(PARAM_RAW, 'Words to find in the name, short name or summary', VALUE_DEFAULT, ''),
            'limit' => new external_value(
                PARAM_INT,
                'Most courses returned, up to ' . published_courses::MAX_PERPAGE,
                VALUE_DEFAULT,
                self::DEFAULT_LIMIT
            ),
        ]);
    }

    /**
     * Courses of the offer that match.
     *
     * @param string $query Words to find
     * @param int $limit Most courses returned
     * @return array
     */
    public static function execute(string $query = '', int $limit = self::DEFAULT_LIMIT): array {
        $params = self::validate_parameters(self::execute_parameters(), ['query' => $query, 'limit' => $limit]);
        $context = context_system::instance();
        self::validate_context($context);
        require_capability(self::CAPABILITY, $context);

        $category = share::get_category();
        if (!$category) {
            return ['total' => 0, 'courses' => []];
        }
        $found = (new published_courses($category))->find($params['query'], $params['limit']);
        return [
            'total' => $found['total'],
            'courses' => array_map(static fn($course) => (array)$course, $found['courses']),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Courses of the offer that match, also those beyond the limit'),
            'courses' => new external_multiple_structure(new external_single_structure([
                'courseid' => new external_value(PARAM_INT, 'Course id'),
                'name' => new external_value(PARAM_TEXT, 'Course full name'),
                'shortname' => new external_value(PARAM_TEXT, 'Course short name'),
                'categoryid' => new external_value(PARAM_INT, 'Course category id'),
                'categoryname' => new external_value(PARAM_TEXT, 'Course category, with its path below the shared one'),
            ]), 'The first courses that match, in the order of the course list'),
        ]);
    }
}
