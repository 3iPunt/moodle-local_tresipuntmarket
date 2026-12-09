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

use context_course;
use context_coursecat;
use context_helper;
use context_system;
use core_course_list_element;
use core_text;
use local_tresipuntmarket\search\duration_range;
use moodle_url;
use stdClass;

/**
 * Courses this site shares ("Share my courses"), for the origin web services.
 *
 * A course is shared when it is visible, it is in the shared category or one of its subcategories, and it is
 * published as an LTI 1.3 tool at course level with an enabled LTI enrolment instance. Activities published on their
 * own are left out on purpose. The client site launches each course with the custom parameter
 * "id=<uuid>", which is how enrol_lti finds the published resource (enrol/lti/launch.php).
 *
 * With the filter of a client (client_filter), only the courses of the offer that client sees count: in count(),
 * search(), get_by_uuids(), get_course_ids() and find(). Without one, the whole offer, as a token created by hand
 * sees it.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class published_courses {
    /** @var string LTI version of the tools listed. */
    public const LTI_VERSION = 'LTI-1p3';

    /** @var string Short name of the optional course custom field with the duration, in minutes. */
    public const DURATION_FIELD = 'tmarket_duration';

    /** @var int Most courses a page or a lookup returns. */
    public const MAX_PERPAGE = 100;

    /** @var int Longest search text taken into account, in characters. */
    private const MAX_QUERY_LENGTH = 200;

    /** @var int Most words of the search text used. */
    private const MAX_QUERY_WORDS = 8;

    /** @var stdClass Shared category: id, name and path. */
    private stdClass $category;

    /** @var string[]|null Names of the categories of the shared tree, keyed by id, once read. */
    private ?array $categorynames = null;

    /** @var client_filter|null Filter of the client that asks, null for the whole offer. */
    private ?client_filter $filter;

    /**
     * Constructor.
     *
     * @param stdClass $category Shared category (share::get_category()): id, name and path
     * @param client_filter|null $filter Filter of the client that asks (client_filter::for_user()), null for the whole
     *                                   offer
     */
    public function __construct(stdClass $category, ?client_filter $filter = null) {
        $this->category = $category;
        $this->filter = $filter;
    }

    /**
     * Number of courses shared: courses, not tools, so a course published twice counts once. The health check of
     * the site uses it too, so both say the same.
     *
     * @return int
     */
    public function count(): int {
        global $DB;
        [$where, $params] = $this->base_where();
        return (int)$DB->count_records_sql("SELECT COUNT(DISTINCT c.id) " . self::base_from() . " WHERE {$where}", $params);
    }

    /**
     * Search the shared courses.
     *
     * The words of the query must all appear in the full name, the short name or the summary (any case and, where
     * the database allows it, any accent). The filter options count the courses of the other filter: languages
     * within the category chosen, categories within the language chosen. The durations count the courses of the
     * search whatever the duration chosen, for the bars of the duration filter of the client site.
     *
     * @param string $query Text to search
     * @param string $lang Language code, or empty for any
     * @param int $categoryid Course category id, or 0 for any
     * @param int $page Page, from 0
     * @param int $perpage Courses per page (1 to MAX_PERPAGE)
     * @param duration_range|null $duration Durations asked for, if any: a course without a duration matches none
     * @return array total (int), courses (stdClass[], see export()), languages (code => count), categories
     *               (id => ['name' => string, 'count' => int]) and durations (seconds => count, 0 for the courses
     *               without a duration)
     */
    public function search(
        string $query,
        string $lang,
        int $categoryid,
        int $page,
        int $perpage,
        ?duration_range $duration = null
    ): array {
        global $DB;

        $perpage = max(1, min(self::MAX_PERPAGE, $perpage));
        $page = max(0, $page);

        [$basewhere, $baseparams] = $this->base_where();
        [$querywhere, $queryparams] = self::query_where($query);
        [$langwhere, $langparams] = self::lang_where($lang);
        [$catwhere, $catparams] = self::category_where($categoryid);

        $where = implode(' AND ', [$basewhere, $querywhere, $langwhere, $catwhere]);
        $params = $baseparams + $queryparams + $langparams + $catparams;

        [$durationjoin, $durationparams] = self::duration_join();
        $from = self::base_from() . $durationjoin . " WHERE {$where}";
        $params += $durationparams;
        $order = " ORDER BY c.sortorder ASC, elt.id ASC";
        $durations = [];

        if ($duration === null) {
            // The page and the total in SQL, and the durations grouped there: a few rows whatever the size of the site.
            $total = (int)$DB->count_records_sql("SELECT COUNT(1) {$from}", $params);
            $records = array_values(
                $DB->get_records_sql(self::select() . $from . $order, $params, $page * $perpage, $perpage)
            );
            $value = $DB->sql_compare_text('dur.value', 32);
            $rows = $DB->get_recordset_sql(
                "SELECT {$value} AS durvalue, dur.decvalue, dur.intvalue, COUNT(1) AS total {$from}
               GROUP BY {$value}, dur.decvalue, dur.intvalue",
                $params
            );
            foreach ($rows as $row) {
                $seconds = self::to_seconds($row->durvalue, $row->decvalue, $row->intvalue) ?? 0;
                $durations[$seconds] = ($durations[$seconds] ?? 0) + (int)$row->total;
            }
            $rows->close();
        } else {
            // The duration is a custom field that may hold text: every match is compared here, in the order of the
            // pages, and the page is cut from those that match. The durations count every match, whatever the range.
            $rows = $DB->get_recordset_sql(
                "SELECT elt.id AS toolid, dur.value, dur.decvalue, dur.intvalue {$from}{$order}",
                $params
            );
            $toolids = [];
            foreach ($rows as $row) {
                $seconds = self::to_seconds($row->value, $row->decvalue, $row->intvalue);
                $durations[$seconds ?? 0] = ($durations[$seconds ?? 0] ?? 0) + 1;
                if ($duration->matches($seconds)) {
                    $toolids[] = (int)$row->toolid;
                }
            }
            $rows->close();

            $total = count($toolids);
            $records = [];
            $pageids = array_slice($toolids, $page * $perpage, $perpage);
            if ($pageids) {
                [$insql, $inparams] = $DB->get_in_or_equal($pageids, SQL_PARAMS_NAMED, 'tool');
                $byid = $DB->get_records_sql(self::select() . self::base_from() . " WHERE elt.id {$insql}", $inparams);
                foreach ($pageids as $toolid) {
                    if (isset($byid[$toolid])) {
                        $records[] = $byid[$toolid];
                    }
                }
            }
        }
        ksort($durations);

        // Languages among the courses of the category chosen; categories among those of the language chosen.
        $languages = [];
        $langsql = "SELECT " . self::lang_expression() . " AS lang, COUNT(1) AS total " . self::base_from() .
            " WHERE {$basewhere} AND {$querywhere} AND {$catwhere} GROUP BY " . self::lang_expression();
        $rows = $DB->get_recordset_sql($langsql, $baseparams + $queryparams + $catparams);
        foreach ($rows as $row) {
            $code = clean_param((string)$row->lang, PARAM_SAFEDIR);
            if ($code !== '') {
                $languages[$code] = ($languages[$code] ?? 0) + (int)$row->total;
            }
        }
        $rows->close();

        $categories = [];
        $catsql = "SELECT c.category, COUNT(1) AS total " . self::base_from() .
            " WHERE {$basewhere} AND {$querywhere} AND {$langwhere} GROUP BY c.category";
        $names = $this->get_category_names();
        foreach ($DB->get_records_sql_menu($catsql, $baseparams + $queryparams + $langparams) as $id => $count) {
            if (isset($names[(int)$id])) {
                $categories[(int)$id] = ['name' => $names[(int)$id], 'count' => (int)$count];
            }
        }
        \core_collator::asort_array_of_arrays_by_key($categories, 'name');

        return [
            'total' => $total,
            'courses' => $this->export($records),
            'languages' => $languages,
            'categories' => $categories,
            'durations' => $durations,
        ];
    }

    /**
     * Shared courses by the UUID of their LTI tool.
     *
     * @param string[] $uuids UUIDs; unknown or no longer shared ones are left out
     * @return stdClass[] See export(), in the order of the UUIDs
     */
    public function get_by_uuids(array $uuids): array {
        global $DB;

        $uuids = array_values(array_unique(array_filter(array_map('strval', $uuids), 'strlen')));
        $uuids = array_slice($uuids, 0, self::MAX_PERPAGE);
        if (!$uuids) {
            return [];
        }

        [$basewhere, $params] = $this->base_where();
        [$insql, $inparams] = $DB->get_in_or_equal($uuids, SQL_PARAMS_NAMED, 'uuid');
        $records = $DB->get_records_sql(
            self::select() . self::base_from() . " WHERE {$basewhere} AND elt.uuid {$insql}",
            $params + $inparams
        );

        $byuuid = [];
        foreach ($this->export(array_values($records)) as $course) {
            $byuuid[$course->uuid] = $course;
        }
        $ordered = [];
        foreach ($uuids as $uuid) {
            if (isset($byuuid[$uuid])) {
                $ordered[] = $byuuid[$uuid];
            }
        }
        return $ordered;
    }

    /**
     * Ids of the courses shared, each once.
     *
     * @return int[]
     */
    public function get_course_ids(): array {
        global $DB;
        [$where, $params] = $this->base_where();
        return array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT c.id " . self::base_from() . " WHERE {$where}",
            $params
        ));
    }

    /**
     * Shared courses whose name, short name or summary has the words of a text, light: for a search box.
     *
     * The same words as search(), without the filters, the image or the summary: a fixed number of queries whatever
     * the number of courses.
     *
     * @param string $query Text to search; empty for every course
     * @param int $limit Most courses returned (1 to MAX_PERPAGE)
     * @return array total (int, every course that matches) and courses (stdClass[]: courseid, name, shortname,
     *               categoryid and categoryname), in the order of the course list
     */
    public function find(string $query, int $limit): array {
        global $DB;

        $limit = max(1, min(self::MAX_PERPAGE, $limit));
        [$basewhere, $baseparams] = $this->base_where();
        [$querywhere, $queryparams] = self::query_where($query);
        $from = self::base_from() . " WHERE {$basewhere} AND {$querywhere}";
        $params = $baseparams + $queryparams;

        $total = (int)$DB->count_records_sql("SELECT COUNT(DISTINCT c.id) {$from}", $params);
        if (!$total) {
            return ['total' => 0, 'courses' => []];
        }
        // A course published twice comes twice from the join: DISTINCT, and the context of the course (ctx is it)
        // preloaded, so the names are formatted without a query per course.
        $ctxfields = context_helper::get_preload_record_columns_sql('ctx');
        $records = $DB->get_records_sql(
            "SELECT DISTINCT c.id, c.category, c.fullname, c.shortname, c.sortorder, {$ctxfields} {$from}
          ORDER BY c.sortorder ASC, c.id ASC",
            $params,
            0,
            $limit
        );
        $names = $this->get_category_names();
        $courses = [];
        foreach ($records as $record) {
            context_helper::preload_from_record($record);
            $context = context_course::instance($record->id);
            $courses[] = (object)[
                'courseid' => (int)$record->id,
                'name' => self::plain(format_string($record->fullname, true, ['context' => $context, 'escape' => false])),
                'shortname' => self::plain(format_string($record->shortname, true, [
                    'context' => $context,
                    'escape' => false,
                ])),
                'categoryid' => (int)$record->category,
                'categoryname' => $names[(int)$record->category] ?? '',
            ];
        }
        return ['total' => $total, 'courses' => $courses];
    }

    /**
     * Columns read for each shared course.
     *
     * @return string
     */
    private static function select(): string {
        return "SELECT elt.id AS toolid, elt.uuid, elt.lang AS toollang, elt.timemodified AS tooltimemodified,
                       c.id, c.category, c.sortorder, c.fullname, c.shortname, c.summary, c.summaryformat, c.lang,
                       c.visible, c.timemodified ";
    }

    /**
     * Tables of the shared courses.
     *
     * @return string
     */
    private static function base_from(): string {
        return "FROM {enrol_lti_tools} elt
                JOIN {enrol} e ON e.id = elt.enrolid
                JOIN {course} c ON c.id = e.courseid
                JOIN {course_categories} cc ON cc.id = c.category
                JOIN {context} ctx ON ctx.id = elt.contextid ";
    }

    /**
     * Conditions every shared course meets: published at course level, open to enrolment now, visible and in the shared
     * category tree. A tool whose enrolment has not started or has ended would import fine and then turn every learner
     * away at launch (enrol_lti says ENROLMENT_NOT_STARTED or ENROLMENT_FINISHED), so it is not offered. With the
     * filter of a client, also within its scope.
     *
     * @return array [sql, params]
     */
    private function base_where(): array {
        global $DB;

        // By the minute, so the same query repeats within a minute.
        $now = intdiv(time(), MINSECS) * MINSECS;
        [$scopesql, $scopeparams] = $this->filter ? $this->filter->get_sql('c', 'cc') : ['1 = 1', []];
        return [
            "e.enrol = :enrolname AND e.status = :enrolstatus AND elt.ltiversion = :ltiversion
             AND (e.enrolstartdate = 0 OR e.enrolstartdate <= :enrolstart)
             AND (e.enrolenddate = 0 OR e.enrolenddate > :enrolend)
             AND ctx.contextlevel = :contextlevel AND ctx.instanceid = c.id AND c.visible = 1 AND c.id <> :siteid
             AND (cc.id = :sharedcategory OR " . $DB->sql_like('cc.path', ':sharedpath') . ")
             AND {$scopesql}",
            $scopeparams + [
                'enrolname' => 'lti',
                'enrolstatus' => ENROL_INSTANCE_ENABLED,
                'ltiversion' => self::LTI_VERSION,
                'contextlevel' => CONTEXT_COURSE,
                'enrolstart' => $now,
                'enrolend' => $now,
                'siteid' => SITEID,
                'sharedcategory' => (int)$this->category->id,
                'sharedpath' => $DB->sql_like_escape((string)$this->category->path) . '/%',
            ],
        ];
    }

    /**
     * Language of a shared course: the one forced in the course or, if none, the default language of its tool.
     *
     * @return string SQL expression
     */
    private static function lang_expression(): string {
        return "CASE WHEN c.lang IS NULL OR c.lang = '' THEN elt.lang ELSE c.lang END";
    }

    /**
     * Condition of the search text.
     *
     * @param string $query Text
     * @return array [sql, params]
     */
    private static function query_where(string $query): array {
        global $DB;

        $query = core_text::substr(trim(clean_param($query, PARAM_TEXT)), 0, self::MAX_QUERY_LENGTH);
        $words = array_slice(preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY), 0, self::MAX_QUERY_WORDS);
        if (!$words) {
            return ['1 = 1', []];
        }

        $conditions = [];
        $params = [];
        foreach ($words as $index => $word) {
            $like = '%' . $DB->sql_like_escape($word) . '%';
            $fields = [];
            foreach (['fullname', 'shortname', 'summary'] as $field) {
                $name = "q{$index}{$field}";
                $fields[] = $DB->sql_like('c.' . $field, ':' . $name, false, false);
                $params[$name] = $like;
            }
            $conditions[] = '(' . implode(' OR ', $fields) . ')';
        }
        return [implode(' AND ', $conditions), $params];
    }

    /**
     * Condition of the language.
     *
     * @param string $lang Language code, or empty
     * @return array [sql, params]
     */
    private static function lang_where(string $lang): array {
        $lang = clean_param($lang, PARAM_SAFEDIR);
        if ($lang === '') {
            return ['1 = 1', []];
        }
        return ['(' . self::lang_expression() . ') = :lang', ['lang' => $lang]];
    }

    /**
     * Condition of the category: the courses directly in it.
     *
     * @param int $categoryid Category id, or 0
     * @return array [sql, params]
     */
    private static function category_where(int $categoryid): array {
        if ($categoryid <= 0) {
            return ['1 = 1', []];
        }
        return ['c.category = :categoryid', ['categoryid' => $categoryid]];
    }

    /**
     * Names of the categories of the shared tree, ready to show.
     *
     * The shared category keeps its name; a subcategory gets its path below it ("Languages / English"), so two
     * subcategories with the same name can be told apart.
     *
     * @return string[] Keyed by id
     */
    private function get_category_names(): array {
        global $DB;

        if ($this->categorynames !== null) {
            return $this->categorynames;
        }

        $rootid = (int)$this->category->id;
        $select = 'id = :id OR ' . $DB->sql_like('path', ':path');
        $records = $DB->get_records_select('course_categories', $select, [
            'id' => $rootid,
            'path' => $DB->sql_like_escape((string)$this->category->path) . '/%',
        ], '', 'id, name, path');

        $plain = [];
        foreach ($records as $record) {
            $context = context_coursecat::instance($record->id, IGNORE_MISSING);
            $plain[(int)$record->id] = self::plain(format_string($record->name, true, [
                'context' => $context ?: context_system::instance(),
                'escape' => false,
            ]));
        }

        $this->categorynames = [];
        foreach ($records as $record) {
            $ids = array_values(array_map('intval', array_filter(explode('/', (string)$record->path), 'strlen')));
            $below = array_slice($ids, (int)array_search($rootid, $ids, true) + 1);
            $parts = [];
            foreach ($below ?: [$rootid] as $id) {
                if (isset($plain[$id])) {
                    $parts[] = $plain[$id];
                }
            }
            $this->categorynames[(int)$record->id] = implode(' / ', $parts);
        }
        return $this->categorynames;
    }

    /**
     * What the web services return for each shared course.
     *
     * @param stdClass[] $records Rows of select()
     * @return stdClass[] uuid, courseid, name, shortname, summary (clean HTML), imageurl (pluginfile.php URL, or
     *                    empty), lang, categoryid, categoryname, duration (seconds, 0 if unknown), activities and
     *                    timemodified
     */
    private function export(array $records): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        if (!$records) {
            return [];
        }
        $courseids = array_unique(array_map(static fn($r) => (int)$r->id, $records));
        $activities = self::count_activities($courseids);
        $durations = self::get_durations($courseids);
        $categories = $this->get_category_names();

        $courses = [];
        foreach ($records as $record) {
            $context = context_course::instance($record->id);
            $summary = file_rewrite_pluginfile_urls(
                (string)$record->summary,
                'pluginfile.php',
                $context->id,
                'course',
                'summary',
                null
            );
            $summary = format_text($summary, (int)$record->summaryformat, [
                'context' => $context,
                'para' => false,
                'noclean' => false,
            ]);

            $lang = trim((string)$record->lang) !== '' ? (string)$record->lang : (string)$record->toollang;

            $courses[] = (object)[
                'uuid' => (string)$record->uuid,
                'courseid' => (int)$record->id,
                'name' => self::plain(format_string($record->fullname, true, ['context' => $context, 'escape' => false])),
                'shortname' => self::plain(format_string($record->shortname, true, [
                    'context' => $context,
                    'escape' => false,
                ])),
                'summary' => trim($summary),
                'imageurl' => self::get_image_url($record),
                'lang' => clean_param($lang, PARAM_SAFEDIR),
                'categoryid' => (int)$record->category,
                'categoryname' => $categories[(int)$record->category] ?? '',
                'duration' => $durations[(int)$record->id] ?? 0,
                'activities' => $activities[(int)$record->id] ?? 0,
                'timemodified' => max((int)$record->timemodified, (int)$record->tooltimemodified),
            ];
        }
        return $courses;
    }

    /**
     * Text without tags or entities, as the services return names (PARAM_TEXT).
     *
     * @param string $text Formatted text
     * @return string
     */
    private static function plain(string $text): string {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(clean_param($text, PARAM_TEXT));
    }

    /**
     * Image of a course: its first course image, as a pluginfile.php URL.
     *
     * Course images are served without login unless the site forces it ($CFG->forcelogin).
     *
     * @param stdClass $record Course row
     * @return string URL, or empty if the course has no image
     */
    private static function get_image_url(stdClass $record): string {
        $course = new core_course_list_element($record);
        foreach ($course->get_course_overviewfiles() as $file) {
            if (!$file->is_valid_image()) {
                continue;
            }
            return moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                $file->get_component(),
                $file->get_filearea(),
                null,
                $file->get_filepath(),
                $file->get_filename()
            )->out(false);
        }
        return '';
    }

    /**
     * Activities of each course: visible course modules that open a page (labels and the like are not counted).
     *
     * @param int[] $courseids Course ids
     * @return int[] Keyed by course id
     */
    private static function count_activities(array $courseids): array {
        global $DB;

        $moduleids = [];
        foreach ($DB->get_records('modules', ['visible' => 1], '', 'id, name') as $module) {
            if (!plugin_supports('mod', $module->name, FEATURE_NO_VIEW_LINK, false)) {
                $moduleids[] = (int)$module->id;
            }
        }
        if (!$courseids || !$moduleids) {
            return [];
        }
        [$coursesql, $courseparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'course');
        [$modulesql, $moduleparams] = $DB->get_in_or_equal($moduleids, SQL_PARAMS_NAMED, 'module');
        $sql = "SELECT course, COUNT(1)
                  FROM {course_modules}
                 WHERE course {$coursesql} AND module {$modulesql} AND visible = 1 AND deletioninprogress = 0
              GROUP BY course";
        return array_map('intval', $DB->get_records_sql_menu($sql, $courseparams + $moduleparams));
    }

    /**
     * Duration of each course, from the optional course custom field DURATION_FIELD (minutes).
     *
     * @param int[] $courseids Course ids
     * @return int[] Seconds, keyed by course id; courses without a value are left out
     */
    private static function get_durations(array $courseids): array {
        global $DB;

        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'course');
        $sql = "SELECT d.id, d.instanceid, d.value, d.decvalue, d.intvalue
                  FROM {customfield_data} d
                  JOIN {customfield_field} f ON f.id = d.fieldid
                  JOIN {customfield_category} cat ON cat.id = f.categoryid
                 WHERE cat.component = :component AND cat.area = :area AND f.shortname = :shortname
                   AND d.instanceid {$insql}";
        $params += ['component' => 'core_course', 'area' => 'course', 'shortname' => self::DURATION_FIELD];

        $durations = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $seconds = self::to_seconds($row->value, $row->decvalue, $row->intvalue);
            if ($seconds !== null) {
                $durations[(int)$row->instanceid] = $seconds;
            }
        }
        return $durations;
    }

    /**
     * Join that adds to each shared course its value of the custom field DURATION_FIELD, as "dur" (value, decvalue and
     * intvalue; null without one).
     *
     * @return array [sql, params]
     */
    private static function duration_join(): array {
        return [
            " LEFT JOIN (SELECT d.instanceid, d.value, d.decvalue, d.intvalue
                           FROM {customfield_data} d
                           JOIN {customfield_field} f ON f.id = d.fieldid
                           JOIN {customfield_category} cat ON cat.id = f.categoryid
                          WHERE cat.component = :durcomponent AND cat.area = :durarea AND f.shortname = :durshortname
                        ) dur ON dur.instanceid = c.id ",
            ['durcomponent' => 'core_course', 'durarea' => 'course', 'durshortname' => self::DURATION_FIELD],
        ];
    }

    /**
     * Seconds of a value of the duration field, which holds minutes: a number field keeps them in decvalue or
     * intvalue, a text field in value.
     *
     * @param mixed $value Column value
     * @param mixed $decvalue Column decvalue
     * @param mixed $intvalue Column intvalue
     * @return int|null Null without a positive number
     */
    private static function to_seconds($value, $decvalue, $intvalue): ?int {
        $minutes = $decvalue ?? $intvalue ?? $value;
        if (!is_numeric($minutes) || (float)$minutes <= 0) {
            return null;
        }
        return (int)round((float)$minutes * MINSECS);
    }
}
