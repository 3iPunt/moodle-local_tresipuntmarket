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
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_filter;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\published_courses;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\search\duration_range;
use stdClass;

/**
 * Origin service: search the courses this site shares ("Share my courses").
 *
 * Read only. Another site with Tresipunt Market calls it with the token of a user that has
 * local/tresipuntmarket:consume, to show these courses in its catalogue and launch them with "id=<uuid>". It answers
 * only when "Share my courses" is on, and only with the visible courses of the shared category and its subcategories
 * published as LTI 1.3 tools (published_courses). The user of a client of the provider sees only its scope, and a
 * client that is not active gets origin_clientinactive (client_filter); a token of a user of no client, created by
 * hand, sees the whole offer as before.
 *
 * The duration parameters and "durations" came after the first version of this service, and an older site rejects
 * parameters it does not know: a client site sends them only when a duration was chosen, which its page offers only
 * after an answer with "durations".
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class origin_search_courses extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            // Raw on purpose: PARAM_TEXT would reject a query with tags instead of cleaning it.
            'query' => new external_value(PARAM_RAW, 'Words to find in the name, short name or summary', VALUE_DEFAULT, ''),
            'lang' => new external_value(PARAM_SAFEDIR, 'Language code, empty for any', VALUE_DEFAULT, ''),
            'categoryid' => new external_value(PARAM_INT, 'Course category id, 0 for any', VALUE_DEFAULT, 0),
            'durationmin' => new external_value(PARAM_INT, 'Only courses longer than these seconds, 0 for any', VALUE_DEFAULT, 0),
            'durationmax' => new external_value(PARAM_INT, 'Only courses of these seconds or less, 0 for any', VALUE_DEFAULT, 0),
            'page' => new external_value(PARAM_INT, 'Page, from 0', VALUE_DEFAULT, 0),
            'perpage' => new external_value(
                PARAM_INT,
                'Courses per page, up to ' . published_courses::MAX_PERPAGE,
                VALUE_DEFAULT,
                20
            ),
        ]);
    }

    /**
     * Search the published courses.
     *
     * @param string $query Words to find
     * @param string $lang Language code
     * @param int $categoryid Course category id
     * @param int $durationmin Seconds a course must exceed, 0 for any
     * @param int $durationmax Seconds a course may last at most, 0 for any
     * @param int $page Page, from 0
     * @param int $perpage Courses per page
     * @return array
     */
    public static function execute(
        string $query = '',
        string $lang = '',
        int $categoryid = 0,
        int $durationmin = 0,
        int $durationmax = 0,
        int $page = 0,
        int $perpage = 20
    ): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('query', 'lang', 'categoryid', 'durationmin', 'durationmax', 'page', 'perpage')
        );
        $category = self::require_origin();
        $filter = self::get_client_filter();

        $result = (new published_courses($category, $filter))->search(
            $params['query'],
            $params['lang'],
            $params['categoryid'],
            $params['page'],
            $params['perpage'],
            duration_range::create($params['durationmin'], $params['durationmax'])
        );

        $languages = [];
        foreach ($result['languages'] as $code => $count) {
            $languages[] = ['code' => (string)$code, 'count' => (int)$count];
        }
        $categories = [];
        foreach ($result['categories'] as $id => $category) {
            $categories[] = ['id' => (int)$id, 'name' => $category['name'], 'count' => $category['count']];
        }
        $durations = [];
        foreach ($result['durations'] as $seconds => $count) {
            $durations[] = ['seconds' => (int)$seconds, 'count' => (int)$count];
        }

        return [
            'total' => $result['total'],
            'page' => max(0, $params['page']),
            'perpage' => max(1, min(published_courses::MAX_PERPAGE, $params['perpage'])),
            'courses' => array_map(static fn($course) => (array)$course, $result['courses']),
            'languages' => $languages,
            'categories' => $categories,
            'durations' => $durations,
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Courses that match'),
            'page' => new external_value(PARAM_INT, 'Page returned, from 0'),
            'perpage' => new external_value(PARAM_INT, 'Courses per page'),
            'courses' => new external_multiple_structure(self::course_structure(), 'Courses of the page'),
            'languages' => new external_multiple_structure(new external_single_structure([
                'code' => new external_value(PARAM_SAFEDIR, 'Language code'),
                'count' => new external_value(PARAM_INT, 'Courses in this language, within the category chosen'),
            ]), 'Languages to filter by'),
            'categories' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Course category id'),
                'name' => new external_value(PARAM_TEXT, 'Course category, with its path below the shared one'),
                'count' => new external_value(PARAM_INT, 'Courses in this category, within the language chosen'),
            ]), 'Categories to filter by'),
            'durations' => new external_multiple_structure(new external_single_structure([
                'seconds' => new external_value(PARAM_INT, 'Duration in seconds, 0 for the courses without one'),
                'count' => new external_value(PARAM_INT, 'Courses of this duration, whatever the duration chosen'),
            ]), 'Durations of the courses found, for the duration filter of the client site'),
        ]);
    }

    /**
     * Structure of a published course, shared by the origin services.
     *
     * @return external_single_structure
     */
    public static function course_structure(): external_single_structure {
        return new external_single_structure([
            'uuid' => new external_value(PARAM_ALPHANUMEXT, 'UUID of the LTI tool: the "id" custom parameter of a launch'),
            'courseid' => new external_value(PARAM_INT, 'Course id in this site'),
            'name' => new external_value(PARAM_TEXT, 'Course full name'),
            'shortname' => new external_value(PARAM_TEXT, 'Course short name'),
            'summary' => new external_value(PARAM_RAW, 'Course summary, clean HTML'),
            'imageurl' => new external_value(PARAM_URL, 'Course image (pluginfile.php), empty if none'),
            'lang' => new external_value(PARAM_SAFEDIR, 'Language: the one forced in the course or the one of the tool'),
            'categoryid' => new external_value(PARAM_INT, 'Course category id'),
            'categoryname' => new external_value(PARAM_TEXT, 'Course category, with its path below the shared one'),
            'duration' => new external_value(PARAM_INT, 'Duration in seconds, 0 if unknown'),
            'activities' => new external_value(PARAM_INT, 'Visible activities of the course'),
            'timemodified' => new external_value(PARAM_INT, 'Last change of the course or its tool'),
        ]);
    }

    /**
     * Check the caller can read the shared courses and that this site shares them (share::require_access()).
     *
     * @return stdClass The shared category
     * @throws \moodle_exception
     */
    public static function require_origin(): stdClass {
        $context = context_system::instance();
        self::validate_context($context);
        return share::require_access($context);
    }

    /**
     * The client of the user of the token, whatever its state.
     *
     * @return client|null Null if the user is the service user of no client, or the site has not been upgraded yet
     */
    public static function get_client(): ?client {
        global $USER;
        if (!self::has_clients()) {
            return null;
        }
        return client_manager::get_by_userid((int)$USER->id);
    }

    /**
     * Filter of the client of the user of the token.
     *
     * @return client_filter|null Null for the whole offer: a user of no client (a token created by hand), or a site
     *                            not upgraded yet
     * @throws \moodle_exception origin_clientinactive, with the state, if its client is not active
     */
    public static function get_client_filter(): ?client_filter {
        global $USER;
        if (!self::has_clients()) {
            return null;
        }
        return client_filter::for_user((int)$USER->id);
    }

    /**
     * Whether the table of the clients exists. Between deploying the code and running the upgrade it does not, and the
     * services keep answering as before the provider existed.
     *
     * @return bool
     */
    private static function has_clients(): bool {
        return share::is_origin_installed();
    }
}
