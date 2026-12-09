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

namespace local_tresipuntmarket\local\origin;

use moodle_exception;

/**
 * Which courses of the offer a client site sees: all of them, or those of its rules (scope "selection").
 *
 * The rule: with a selection, a client sees a course of the offer if the course is included, or if its category is
 * inside an included category (with its subcategories) and it is not excluded, neither as a course nor by an excluded
 * category. Without rules it sees nothing. The same rule is written once in SQL (get_sql(),
 * count_clients_for_courses()) and once in PHP (get_clients_for_course(), which also says why).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client_filter {
    /** @var string Table of the rules. */
    public const TABLE = 'local_tresipuntmarket_client_scope';

    /** @var string Rule about a category, with its subcategories. */
    public const ITEM_CATEGORY = 'category';

    /** @var string Rule about a course. */
    public const ITEM_COURSE = 'course';

    /** @var int A rule that includes (column included). */
    public const INCLUDED = 1;

    /** @var int A rule that excludes (column included). */
    public const EXCLUDED = 0;

    /** @var string Why it sees or not a course: the client sees the whole offer. */
    public const REASON_ALL = 'all';

    /** @var string Why: the course is included. */
    public const REASON_INCLUDEDCOURSE = 'includedcourse';

    /** @var string Why: its category is inside an included one. */
    public const REASON_INCLUDEDCATEGORY = 'includedcategory';

    /** @var string Why not: the course is excluded. */
    public const REASON_EXCLUDEDCOURSE = 'excludedcourse';

    /** @var string Why not: its category is inside an excluded one. */
    public const REASON_EXCLUDEDCATEGORY = 'excludedcategory';

    /** @var string Why not: no rule includes it. */
    public const REASON_NOTINCLUDED = 'notincluded';

    /** @var int Queries built, so the aliases and parameters of each one are unique in a bigger query. */
    private static int $count = 0;

    /** @var client The client. */
    private client $client;

    /**
     * Constructor.
     *
     * @param client $client The client
     */
    private function __construct(client $client) {
        $this->client = $client;
    }

    /**
     * Filter of the client of a user, the user of the token that calls the origin services.
     *
     * @param int $userid User
     * @return self|null Null if the user is not the service user of any client: a token created by hand sees the
     *                   whole offer, as before the provider existed
     * @throws moodle_exception origin_clientinactive, with the state, if the client is not active
     */
    public static function for_user(int $userid): ?self {
        if ($userid <= 0) {
            return null;
        }
        $clients = client::get_records(['userid' => $userid], 'id');
        if (!$clients) {
            return null;
        }
        $client = reset($clients);
        $state = $client->get_state();
        if ($state !== client::STATE_ACTIVE) {
            $statename = get_string('origin_state_' . $state, share::COMPONENT);
            throw new moodle_exception('origin_clientinactive', share::COMPONENT, '', $statename);
        }
        return new self($client);
    }

    /**
     * Filter of a client, whatever its state.
     *
     * @param client $client The client
     * @return self
     */
    public static function for_client(client $client): self {
        return new self($client);
    }

    /**
     * The client.
     *
     * @return client
     */
    public function get_client(): client {
        return $this->client;
    }

    /**
     * Condition that keeps the courses the client sees.
     *
     * @param string $course Alias of the course table
     * @param string $category Alias of its category (course_categories)
     * @return array [sql, params]; "1 = 1" when it sees the whole offer
     */
    public function get_sql(string $course = 'c', string $category = 'cc'): array {
        if ($this->client->get('scope') !== client::SCOPE_SELECTION) {
            return ['1 = 1', []];
        }
        $prefix = 'tpmcf' . (++self::$count);
        return self::get_rules_sql((int)$this->client->get('id'), $course, $category, $prefix);
    }

    /**
     * Whether the scope of the client takes a course in (whatever its state, and whether the course is offered).
     *
     * @param int $courseid Course
     * @return bool
     */
    public function sees_course(int $courseid): bool {
        global $DB;
        if ($this->client->get('scope') !== client::SCOPE_SELECTION) {
            return true;
        }
        $path = $DB->get_field_sql(
            "SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category WHERE c.id = :courseid",
            ['courseid' => $courseid]
        );
        $categoryids = array_map('intval', array_filter(explode('/', (string)$path), 'strlen'));
        $rules = $DB->get_records(self::TABLE, ['clientid' => $this->client->get('id')], '', 'id, itemtype, itemid, included');
        return in_array(
            self::get_reason($rules, $courseid, $categoryids),
            [self::REASON_INCLUDEDCOURSE, self::REASON_INCLUDEDCATEGORY],
            true
        );
    }

    /**
     * How many active clients see each course: "Lo ven" counts only the active ones.
     *
     * @param int[] $courseids Courses
     * @return array[] ['visible' => int, 'total' => int] keyed by course id; total is the number of active clients
     */
    public static function count_clients_for_courses(array $courseids): array {
        global $DB;
        $courseids = array_values(array_unique(array_filter(array_map('intval', $courseids))));
        if (!$courseids) {
            return [];
        }
        $prefix = 'tpmcc' . (++self::$count);
        [$activesql, $activeparams] = client::get_active_sql('cl', 'reg', "{$prefix}a");
        $total = (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {" . client::TABLE . "} cl
          LEFT JOIN {" . lti_registration::TABLE . "} reg ON reg.id = cl.ltiregistrationid
              WHERE {$activesql}",
            $activeparams
        );
        $counts = array_fill_keys($courseids, ['visible' => 0, 'total' => $total]);
        if (!$total) {
            return $counts;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, "{$prefix}c");
        [$rulessql, $rulesparams] = self::get_rules_sql('cl.id', 'c', 'cc', $prefix);
        $records = $DB->get_records_sql_menu(
            "SELECT c.id, COUNT(cl.id)
               FROM {course} c
               JOIN {course_categories} cc ON cc.id = c.category
               JOIN {" . client::TABLE . "} cl ON cl.status = :{$prefix}status
          LEFT JOIN {" . lti_registration::TABLE . "} reg ON reg.id = cl.ltiregistrationid
              WHERE c.id {$insql} AND {$activesql} AND (cl.scope = :{$prefix}all OR {$rulessql})
           GROUP BY c.id",
            $inparams + $activeparams + $rulesparams + [
                "{$prefix}status" => client::STATUS_ACTIVE,
                "{$prefix}all" => client::SCOPE_ALL,
            ]
        );
        foreach ($records as $courseid => $visible) {
            $counts[(int)$courseid]['visible'] = (int)$visible;
        }
        return $counts;
    }

    /**
     * How many of some courses each client sees, by its scope (whatever its state).
     *
     * @param int[] $clientids Clients
     * @param int[] $courseids Courses, those of the offer
     * @return int[] Keyed by client id
     */
    public static function count_courses_for_clients(array $clientids, array $courseids): array {
        global $DB;
        $clientids = array_values(array_unique(array_filter(array_map('intval', $clientids))));
        $courseids = array_values(array_unique(array_filter(array_map('intval', $courseids))));
        $counts = array_fill_keys($clientids, 0);
        if (!$clientids || !$courseids) {
            return $counts;
        }
        $prefix = 'tpmcn' . (++self::$count);
        [$clientsql, $clientparams] = $DB->get_in_or_equal($clientids, SQL_PARAMS_NAMED, "{$prefix}l");
        [$coursesql, $courseparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, "{$prefix}c");
        [$rulessql, $rulesparams] = self::get_rules_sql('cl.id', 'c', 'cc', $prefix);
        $records = $DB->get_records_sql_menu(
            "SELECT cl.id, COUNT(c.id)
               FROM {" . client::TABLE . "} cl
               JOIN {course} c ON c.id {$coursesql}
               JOIN {course_categories} cc ON cc.id = c.category
              WHERE cl.id {$clientsql} AND (cl.scope = :{$prefix}all OR {$rulessql})
           GROUP BY cl.id",
            $clientparams + $courseparams + $rulesparams + ["{$prefix}all" => client::SCOPE_ALL]
        );
        foreach ($records as $clientid => $count) {
            $counts[(int)$clientid] = (int)$count;
        }
        return $counts;
    }

    /**
     * Every client that is not revoked, with whether it sees a course and why, for the page of the course.
     *
     * @param int $courseid Course
     * @return \stdClass[] client (client), state (client::STATE_*), inscope (bool: its scope takes the course in),
     *                     sees (bool: in scope and active) and reason (REASON_*), in the order of the clients
     */
    public static function get_clients_for_course(int $courseid): array {
        global $DB;
        $path = $DB->get_field_sql(
            "SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category WHERE c.id = :courseid",
            ['courseid' => $courseid]
        );
        $categoryids = array_map('intval', array_filter(explode('/', (string)$path), 'strlen'));

        $clients = client::get_records_select('status <> :revoked', ['revoked' => client::STATUS_REVOKED], 'name, id');
        if (!$clients) {
            return [];
        }
        $ids = array_map(static fn(client $c) => (int)$c->get('id'), $clients);
        client_manager::preload_registrations($clients);
        $rules = [];
        foreach ($DB->get_records_list(self::TABLE, 'clientid', $ids) as $rule) {
            $rules[(int)$rule->clientid][] = $rule;
        }

        $result = [];
        foreach ($clients as $client) {
            $id = (int)$client->get('id');
            $reason = $client->get('scope') === client::SCOPE_SELECTION ?
                self::get_reason($rules[$id] ?? [], $courseid, $categoryids) : self::REASON_ALL;
            $inscope = in_array($reason, [self::REASON_ALL, self::REASON_INCLUDEDCOURSE, self::REASON_INCLUDEDCATEGORY], true);
            $state = $client->get_state();
            $result[] = (object)[
                'client' => $client,
                'state' => $state,
                'inscope' => $inscope,
                'sees' => $inscope && $state === client::STATE_ACTIVE,
                'reason' => $reason,
            ];
        }
        return $result;
    }

    /**
     * Why a selection takes a course in or leaves it out.
     *
     * @param \stdClass[] $rules Rules of the client: itemtype, itemid and included
     * @param int $courseid Course
     * @param int[] $categoryids Its category and the categories above it
     * @return string One of the REASON_* constants, except REASON_ALL
     */
    public static function get_reason(array $rules, int $courseid, array $categoryids): string {
        $has = static function (string $type, int $included, array $ids) use ($rules): bool {
            foreach ($rules as $rule) {
                if ($rule->itemtype === $type && (int)$rule->included === $included && in_array((int)$rule->itemid, $ids, true)) {
                    return true;
                }
            }
            return false;
        };
        if ($has(self::ITEM_COURSE, self::INCLUDED, [$courseid])) {
            return self::REASON_INCLUDEDCOURSE;
        }
        if ($has(self::ITEM_COURSE, self::EXCLUDED, [$courseid])) {
            return self::REASON_EXCLUDEDCOURSE;
        }
        if ($has(self::ITEM_CATEGORY, self::EXCLUDED, $categoryids)) {
            return self::REASON_EXCLUDEDCATEGORY;
        }
        if ($has(self::ITEM_CATEGORY, self::INCLUDED, $categoryids)) {
            return self::REASON_INCLUDEDCATEGORY;
        }
        return self::REASON_NOTINCLUDED;
    }

    /**
     * The rule of a selection in SQL, for the client $clientexpr.
     *
     * @param int|string $client Id of the client, or the column that has it
     * @param string $course Alias of the course table
     * @param string $category Alias of its category
     * @param string $prefix Prefix of the aliases and parameters, unique in the query
     * @return array [sql, params]
     */
    private static function get_rules_sql($client, string $course, string $category, string $prefix): array {
        global $DB;
        $table = '{' . self::TABLE . '}';
        // A placeholder can only appear once in a query: an id goes in one parameter per subquery.
        $clientparams = [];
        $clientexpr = static function (int $n) use ($client, $prefix, &$clientparams): string {
            if (is_int($client)) {
                $clientparams["{$prefix}c{$n}"] = $client;
                return ":{$prefix}c{$n}";
            }
            return $client;
        };
        $inside = static function (string $alias, string $below) use ($DB, $category): string {
            // The category of the course is the one of the rule or one below it. The pattern "/%" goes in a parameter:
            // sql_like() warns of a literal "%".
            return "({$alias}.id = {$category}.id OR " .
                $DB->sql_like("{$category}.path", $DB->sql_concat("{$alias}.path", ":{$below}")) . ')';
        };
        $sql = "(EXISTS (SELECT 1 FROM {$table} {$prefix}r1
                          WHERE {$prefix}r1.clientid = " . $clientexpr(1) . " AND {$prefix}r1.itemtype = :{$prefix}t1
                            AND {$prefix}r1.included = :{$prefix}m1 AND {$prefix}r1.itemid = {$course}.id)
                 OR (EXISTS (SELECT 1 FROM {$table} {$prefix}r2
                               JOIN {course_categories} {$prefix}k2 ON {$prefix}k2.id = {$prefix}r2.itemid
                              WHERE {$prefix}r2.clientid = " . $clientexpr(2) . " AND {$prefix}r2.itemtype = :{$prefix}t2
                                AND {$prefix}r2.included = :{$prefix}m2 AND " . $inside("{$prefix}k2", "{$prefix}b2") . ")
                     AND NOT EXISTS (SELECT 1 FROM {$table} {$prefix}r3
                                      WHERE {$prefix}r3.clientid = " . $clientexpr(3) . " AND {$prefix}r3.itemtype = :{$prefix}t3
                                        AND {$prefix}r3.included = :{$prefix}m3 AND {$prefix}r3.itemid = {$course}.id)
                     AND NOT EXISTS (SELECT 1 FROM {$table} {$prefix}r4
                                       JOIN {course_categories} {$prefix}k4 ON {$prefix}k4.id = {$prefix}r4.itemid
                                      WHERE {$prefix}r4.clientid = " . $clientexpr(4) . " AND {$prefix}r4.itemtype = :{$prefix}t4
                                        AND {$prefix}r4.included = :{$prefix}m4
                                        AND " . $inside("{$prefix}k4", "{$prefix}b4") . ")))";
        return [$sql, $clientparams + [
            "{$prefix}t1" => self::ITEM_COURSE,
            "{$prefix}m1" => self::INCLUDED,
            "{$prefix}t2" => self::ITEM_CATEGORY,
            "{$prefix}m2" => self::INCLUDED,
            "{$prefix}t3" => self::ITEM_COURSE,
            "{$prefix}m3" => self::EXCLUDED,
            "{$prefix}t4" => self::ITEM_CATEGORY,
            "{$prefix}m4" => self::EXCLUDED,
            "{$prefix}b2" => '/%',
            "{$prefix}b4" => '/%',
        ]];
    }
}
