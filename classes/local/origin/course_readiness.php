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

use core\clock;
use core\di;
use stdClass;

/**
 * The traffic light of the courses of the offer: whether each one is ready for the catalogue.
 *
 * It reads a whole page of courses with the same few queries, however many there are: the courses, their
 * publications, durations, images and activities.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_readiness {
    /** @var int Most courses read in one query. */
    private const BATCH = 500;

    /**
     * The traffic light of several courses.
     *
     * @param int[] $courseids Courses; those that do not exist are left out
     * @return readiness[] Keyed by course id
     */
    public static function for_courses(array $courseids): array {
        $courseids = array_values(array_unique(array_filter(array_map('intval', $courseids), static fn($id) => $id > 0)));
        $result = [];
        foreach (array_chunk($courseids, self::BATCH) as $chunk) {
            $result += self::for_batch($chunk);
        }
        return $result;
    }

    /**
     * The traffic light of one course.
     *
     * @param int $courseid Course
     * @return readiness|null Null if the course does not exist
     */
    public static function for_course(int $courseid): ?readiness {
        return self::for_courses([$courseid])[$courseid] ?? null;
    }

    /**
     * Courses the catalogue offers now: visible, in the shared category or below it, and with their publication
     * enabled and within its enrolment dates.
     *
     * @return int[] Course ids, in the order of the course list
     */
    public static function get_offered_course_ids(): array {
        $courseids = course_preparer::get_shared_course_ids(true);
        $now = di::get(clock::class)->time();
        $offered = [];
        foreach (self::get_instances($courseids) as $courseid => $instance) {
            if (
                $instance->status === ENROL_INSTANCE_ENABLED &&
                (!$instance->enrolstartdate || $instance->enrolstartdate <= $now) &&
                (!$instance->enrolenddate || $instance->enrolenddate > $now)
            ) {
                $offered[$courseid] = true;
            }
        }
        return array_values(array_filter($courseids, static fn(int $id) => isset($offered[$id])));
    }

    /**
     * Publication of each course: its LTI 1.3 tool at course level, the oldest one when there are several (TPM-040).
     *
     * @param int[] $courseids Courses
     * @return stdClass[] id (of the enrol instance), courseid, toolid, uuid, status, enrolstartdate and enrolenddate,
     *                    keyed by course id; unpublished courses are left out
     */
    public static function get_instances(array $courseids): array {
        global $DB;
        $courseids = array_values(array_unique(array_filter(array_map('intval', $courseids))));
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'rcourse');
        $records = $DB->get_records_sql(
            "SELECT elt.id AS toolid, elt.uuid, e.id, e.courseid, e.status, e.enrolstartdate, e.enrolenddate
               FROM {enrol_lti_tools} elt
               JOIN {enrol} e ON e.id = elt.enrolid
               JOIN {context} ctx ON ctx.id = elt.contextid
              WHERE e.enrol = :enrolname AND elt.ltiversion = :ltiversion AND ctx.contextlevel = :contextlevel
                AND ctx.instanceid = e.courseid AND e.courseid {$insql}
           ORDER BY elt.id",
            $params + [
                'enrolname' => 'lti',
                'ltiversion' => published_courses::LTI_VERSION,
                'contextlevel' => CONTEXT_COURSE,
            ]
        );
        $instances = [];
        foreach ($records as $record) {
            $courseid = (int)$record->courseid;
            if (!isset($instances[$courseid])) {
                $instances[$courseid] = (object)[
                    'id' => (int)$record->id,
                    'courseid' => $courseid,
                    'toolid' => (int)$record->toolid,
                    'uuid' => (string)$record->uuid,
                    'status' => (int)$record->status,
                    'enrolstartdate' => (int)$record->enrolstartdate,
                    'enrolenddate' => (int)$record->enrolenddate,
                ];
            }
        }
        return $instances;
    }

    /**
     * Courses that have a positive duration in the course field DURATION_FIELD.
     *
     * Read as published_courses reads it, and, where customfield_data has them (Moodle 5.1 and later), only the rows
     * of the course handler: the handler writes those, and older rows without them are invisible to it
     * (customfields.md).
     *
     * @param int[] $courseids Courses
     * @return bool[] True keyed by course id, for those with a duration
     */
    public static function get_with_duration(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'dcourse');
        $datafilter = '';
        $columns = $DB->get_columns('customfield_data');
        if (isset($columns['component']) && isset($columns['area'])) {
            $datafilter = ' AND d.component = :dcomponent AND d.area = :darea';
            $params += ['dcomponent' => 'core_course', 'darea' => 'course'];
        }
        $records = $DB->get_records_sql(
            "SELECT d.id, d.instanceid, d.value, d.decvalue, d.intvalue
               FROM {customfield_data} d
               JOIN {customfield_field} f ON f.id = d.fieldid
               JOIN {customfield_category} cat ON cat.id = f.categoryid
              WHERE cat.component = :component AND cat.area = :area AND f.shortname = :shortname
                AND d.instanceid {$insql}{$datafilter}",
            $params + ['component' => 'core_course', 'area' => 'course', 'shortname' => published_courses::DURATION_FIELD]
        );
        $with = [];
        foreach ($records as $record) {
            $minutes = $record->decvalue ?? $record->intvalue ?? $record->value;
            if (is_numeric($minutes) && (float)$minutes > 0) {
                $with[(int)$record->instanceid] = true;
            }
        }
        return $with;
    }

    /**
     * The traffic light of a batch of courses.
     *
     * @param int[] $courseids Courses
     * @return readiness[] Keyed by course id
     */
    private static function for_batch(array $courseids): array {
        global $DB;

        $courses = $DB->get_records_list('course', 'id', $courseids, '', 'id, visible, summary, lang');
        unset($courses[SITEID]);
        if (!$courses) {
            return [];
        }
        $ids = array_map('intval', array_keys($courses));
        $instances = self::get_instances($ids);
        $durations = self::get_with_duration($ids);
        $images = self::get_with_image($ids);
        $activities = self::get_with_activities($ids);
        $now = di::get(clock::class)->time();

        $result = [];
        foreach ($courses as $course) {
            $id = (int)$course->id;
            $instance = $instances[$id] ?? null;
            $blockers = [];
            if (!$instance) {
                $blockers[] = 'notpublished';
            } else if ((int)$instance->status !== ENROL_INSTANCE_ENABLED) {
                $blockers[] = 'disabled';
            } else if (
                ($instance->enrolstartdate && $instance->enrolstartdate > $now) ||
                ($instance->enrolenddate && $instance->enrolenddate <= $now)
            ) {
                $blockers[] = 'outofdates';
            }
            if (!$course->visible) {
                $blockers[] = 'notvisible';
            }
            $warnings = [];
            if (empty($durations[$id])) {
                $warnings[] = 'noduration';
            }
            if (empty($images[$id])) {
                $warnings[] = 'noimage';
            }
            if (trim(html_entity_decode(strip_tags((string)$course->summary), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
                $warnings[] = 'nosummary';
            }
            if (trim((string)$course->lang) === '') {
                $warnings[] = 'nolang';
            }
            if (empty($activities[$id])) {
                $warnings[] = 'noactivities';
            }
            $result[$id] = new readiness($id, $blockers, $warnings, $instance);
        }
        return $result;
    }

    /**
     * Courses with a course image (an image in the course overview files), as published_courses sends it.
     *
     * @param int[] $courseids Courses
     * @return bool[] True keyed by course id, for those with an image
     */
    private static function get_with_image(array $courseids): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'icourse');
        $like = $DB->sql_like('f.mimetype', ':mimetype');
        $records = $DB->get_records_sql(
            "SELECT DISTINCT ctx.instanceid
               FROM {files} f
               JOIN {context} ctx ON ctx.id = f.contextid
              WHERE ctx.contextlevel = :contextlevel AND ctx.instanceid {$insql}
                AND f.component = :component AND f.filearea = :filearea AND f.filename <> :dot AND {$like}",
            $params + [
                'contextlevel' => CONTEXT_COURSE,
                'component' => 'course',
                'filearea' => 'overviewfiles',
                'dot' => '.',
                'mimetype' => 'image/%',
            ]
        );
        return array_fill_keys(array_map('intval', array_keys($records)), true);
    }

    /**
     * Courses with some activity: a visible course module that opens a page (labels and the like do not count), as
     * published_courses counts them.
     *
     * @param int[] $courseids Courses
     * @return bool[] True keyed by course id, for those with an activity
     */
    private static function get_with_activities(array $courseids): array {
        global $DB;
        $moduleids = [];
        foreach ($DB->get_records('modules', ['visible' => 1], '', 'id, name') as $module) {
            if (!plugin_supports('mod', $module->name, FEATURE_NO_VIEW_LINK, false)) {
                $moduleids[] = (int)$module->id;
            }
        }
        if (!$moduleids) {
            return [];
        }
        [$coursesql, $courseparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'acourse');
        [$modulesql, $moduleparams] = $DB->get_in_or_equal($moduleids, SQL_PARAMS_NAMED, 'amodule');
        $records = $DB->get_records_sql(
            "SELECT DISTINCT course
               FROM {course_modules}
              WHERE course {$coursesql} AND module {$modulesql} AND visible = 1 AND deletioninprogress = 0",
            $courseparams + $moduleparams
        );
        return array_fill_keys(array_map('intval', array_keys($records)), true);
    }
}
