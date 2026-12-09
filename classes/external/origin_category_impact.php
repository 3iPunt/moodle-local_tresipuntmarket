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
use invalid_parameter_exception;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_filter;
use local_tresipuntmarket\local\origin\lti_registration;
use local_tresipuntmarket\local\origin\published_courses;
use local_tresipuntmarket\local\origin\share;

/**
 * Provider service (AJAX): what changing the shared category would do, before saving it in Provider › Settings.
 *
 * How many courses offered now would stop being offered, and to how many active clients (those that see at least one
 * of them), and how many courses the new category has and how many of them it would offer. It only reads. It asks for
 * moodle/site:config too, as Provider › Settings, the only page that uses it.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class origin_category_impact extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'categoryid' => new external_value(PARAM_INT, 'Course category that would be shared'),
        ]);
    }

    /**
     * Impact of sharing another category.
     *
     * @param int $categoryid Course category that would be shared
     * @return array
     * @throws invalid_parameter_exception If the category does not exist
     */
    public static function execute(int $categoryid): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), ['categoryid' => $categoryid]);
        $context = context_system::instance();
        self::validate_context($context);
        require_capability(origin_scope_courses::CAPABILITY, $context);
        require_capability('moodle/site:config', $context);

        $new = $DB->get_record('course_categories', ['id' => $params['categoryid']], 'id, name, path');
        if (!$new) {
            throw new invalid_parameter_exception('Unknown course category');
        }

        // Offered now: nothing while "Share my courses" is off.
        $current = share::is_enabled() ? share::get_category() : null;
        $offered = $current ? (new published_courses($current))->get_course_ids() : [];
        $offerednew = (new published_courses($new))->get_course_ids();
        // Being offered does not depend on the category but on the course and its publication: what is offered now
        // and is in the new tree stays; the rest stops.
        $leaving = array_values(array_diff($offered, $offerednew));

        return [
            'offered' => count($leaving),
            'clients' => self::count_clients_that_see($leaving),
            'courses' => self::count_courses_in_tree($new),
            'published' => count($offerednew),
        ];
    }

    /**
     * Active clients that see at least one of some courses.
     *
     * @param int[] $courseids Courses
     * @return int
     */
    private static function count_clients_that_see(array $courseids): int {
        global $DB;
        if (!$courseids) {
            return 0;
        }
        [$activesql, $params] = client::get_active_sql('cl', 'reg', 'impact');
        $clientids = $DB->get_fieldset_sql(
            "SELECT cl.id
               FROM {" . client::TABLE . "} cl
          LEFT JOIN {" . lti_registration::TABLE . "} reg ON reg.id = cl.ltiregistrationid
              WHERE {$activesql}",
            $params
        );
        if (!$clientids) {
            return 0;
        }
        $seen = client_filter::count_courses_for_clients(array_map('intval', $clientids), $courseids);
        return count(array_filter($seen));
    }

    /**
     * Courses of a category and its subcategories, visible or not.
     *
     * @param \stdClass $category Category: id and path
     * @return int
     */
    private static function count_courses_in_tree(\stdClass $category): int {
        global $DB;
        $like = $DB->sql_like('cc.path', ':path');
        return (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {course} c
               JOIN {course_categories} cc ON cc.id = c.category
              WHERE (cc.id = :categoryid OR {$like}) AND c.id <> :siteid",
            [
                'categoryid' => (int)$category->id,
                'path' => $DB->sql_like_escape((string)$category->path) . '/%',
                'siteid' => SITEID,
            ]
        );
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'offered' => new external_value(PARAM_INT, 'Courses offered now that would stop being offered'),
            'clients' => new external_value(PARAM_INT, 'Active clients that see at least one of those courses'),
            'courses' => new external_value(PARAM_INT, 'Courses of the new category and its subcategories, visible or not'),
            'published' => new external_value(PARAM_INT, 'Courses the new category would offer: visible and published'),
        ]);
    }
}
