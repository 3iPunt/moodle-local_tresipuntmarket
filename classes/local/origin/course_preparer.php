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

use auth_plugin_lti;
use context_course;
use core_course\customfield\course_handler;
use local_tresipuntmarket\event\course_offered;
use local_tresipuntmarket\event\course_prepared;
use local_tresipuntmarket\event\course_withdrawn;
use moodle_exception;
use stdClass;

/**
 * Prepare, offer and withdraw the courses of the offer, without knowing LTI.
 *
 * - Prepare publishes the course as an LTI 1.3 tool with the values of Provider › Settings › Publication, makes it
 *   visible, and saves its duration (by the course handler, never by SQL: customfields.md) and its language.
 * - Offer and withdraw enable and disable its publication. A publication is never deleted: it would lose its UUID, and
 *   the courses the client sites imported would stop opening for good (lti.md, «Publicar un curso o una actividad»).
 *
 * Each action asks for its own capabilities in the course, so a batch goes on when one course fails.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_preparer {
    /** @var string Setting: role of whoever opens a course as a teacher; 0 for the editing teacher. */
    public const SETTING_ROLEINSTRUCTOR = 'origin_roleinstructor';

    /** @var string Setting: role of everybody else; 0 for the student. */
    public const SETTING_ROLELEARNER = 'origin_rolelearner';

    /** @var string Setting: how the accounts of the learners are made, PROVISIONING_AUTO or PROVISIONING_PROMPT. */
    public const SETTING_PROVISIONING = 'origin_provisioning';

    /** @var string Setting: send the grades back to the client site. */
    public const SETTING_GRADESYNC = 'origin_gradesync';

    /** @var string Setting: only with the course completed. */
    public const SETTING_GRADESYNCCOMPLETION = 'origin_gradesynccompletion';

    /** @var string Setting: keep the enrolments in step with the client site. */
    public const SETTING_MEMBERSYNC = 'origin_membersync';

    /** @var string New accounts, without asking (auth_plugin_lti::PROVISIONING_MODE_AUTO_ONLY). */
    public const PROVISIONING_AUTO = 'auto';

    /** @var string Ask to link an existing account (auth_plugin_lti::PROVISIONING_MODE_PROMPT_NEW_EXISTING). */
    public const PROVISIONING_PROMPT = 'prompt';

    /**
     * Prepare a course: only what is asked and still missing.
     *
     * @param int $courseid Course
     * @param stdClass $data publish (bool), makevisible (bool), durationminutes (number, null or missing to leave it) and
     *                       lang (language code, '' for none, null or missing to leave it)
     * @return course_result
     * @throws moodle_exception If the course does not exist, a capability is missing, there is no duration field or the
     *                          language is not installed; nothing is changed then
     */
    public static function prepare(int $courseid, stdClass $data): course_result {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $course = get_course($courseid);
        $context = context_course::instance($courseid);
        $instance = course_readiness::get_instances([$courseid])[$courseid] ?? null;

        // Everything is checked first, so a course is either prepared as asked or left as it was.
        $dopublish = !empty($data->publish) && !$instance;
        if ($dopublish) {
            self::require_publish($context);
        }
        $dovisible = !empty($data->makevisible) && !$course->visible;
        if ($dovisible) {
            require_capability('moodle/course:visibility', $context);
        }
        $minutes = $data->durationminutes ?? null;
        $doduration = $minutes !== null && $minutes !== '';
        if ($doduration) {
            require_capability('moodle/course:update', $context);
            if (!is_numeric($minutes) || (float)$minutes < 0) {
                throw new \coding_exception('The duration must be a number of minutes, 0 or more.');
            }
            if (!self::get_duration_field()) {
                throw new moodle_exception('origin_course_nodurationfield', share::COMPONENT);
            }
        }
        $lang = isset($data->lang) ? trim((string)$data->lang) : null;
        $dolang = $lang !== null && $lang !== trim((string)$course->lang);
        if ($dolang) {
            require_capability('moodle/course:update', $context);
            require_capability('moodle/course:setforcedlanguage', $context);
            if ($lang !== '' && !get_string_manager()->translation_exists($lang, false)) {
                throw new moodle_exception('origin_course_invalidlang', share::COMPONENT);
            }
        }

        $done = [];
        if ($dopublish) {
            enrol_get_plugin('lti')->add_instance($course, self::get_publication_fields($context->id));
            $done[] = course_result::ACTION_PUBLISH;
        }
        if ($dovisible) {
            course_change_visibility($courseid, true);
            $done[] = course_result::ACTION_VISIBLE;
        }
        if ($doduration) {
            course_handler::create()->instance_form_save((object)[
                'id' => $courseid,
                'customfield_' . published_courses::DURATION_FIELD => (float)$minutes,
            ]);
            rebuild_course_cache($courseid, true);
            $done[] = course_result::ACTION_DURATION;
        }
        if ($dolang) {
            update_course((object)['id' => $courseid, 'lang' => $lang]);
            $done[] = course_result::ACTION_LANG;
        }

        $readiness = course_readiness::for_course($courseid);
        if ($done) {
            $instanceid = $readiness && $readiness->get_instance() ? (int)$readiness->get_instance()->id : 0;
            course_prepared::create_from_course($courseid, $instanceid, ['actions' => $done])->trigger();
        }
        return new course_result($courseid, true, $done, '', $readiness);
    }

    /**
     * Prepare several courses, one by one: when one fails, the others go on and it comes back with its reason.
     *
     * @param stdClass[] $items What to do with each course (see prepare()), keyed by course id
     * @return course_result[] Keyed by course id
     */
    public static function prepare_many(array $items): array {
        $results = [];
        foreach ($items as $courseid => $data) {
            $results[(int)$courseid] = self::run((int)$courseid, static fn() => self::prepare((int)$courseid, (object)$data));
        }
        return $results;
    }

    /**
     * Offer a course: enable its publication.
     *
     * @param int $courseid Course
     * @return course_result
     * @throws moodle_exception origin_course_notpublished if it is not published (the page opens "Prepare" then), or
     *                          a capability is missing
     */
    public static function offer(int $courseid): course_result {
        global $DB;
        $context = context_course::instance($courseid);
        $instance = course_readiness::get_instances([$courseid])[$courseid] ?? null;
        if (!$instance) {
            throw new moodle_exception('origin_course_notpublished', share::COMPONENT);
        }
        self::require_publish($context);

        $done = [];
        if ((int)$instance->status !== ENROL_INSTANCE_ENABLED) {
            $record = $DB->get_record('enrol', ['id' => $instance->id], '*', MUST_EXIST);
            enrol_get_plugin('lti')->update_status($record, ENROL_INSTANCE_ENABLED);
            course_offered::create_from_course($courseid, (int)$instance->id)->trigger();
            $done[] = course_result::ACTION_OFFER;
        }
        return new course_result($courseid, true, $done, '', course_readiness::for_course($courseid));
    }

    /**
     * Withdraw a course: disable its publications at course level, never delete them, so each keeps its UUID and
     * offering the course again brings back the courses the client sites imported.
     *
     * @param int $courseid Course
     * @return course_result Nothing done if it was not offered
     * @throws moodle_exception If a capability is missing
     */
    public static function withdraw(int $courseid): course_result {
        global $DB;
        $context = context_course::instance($courseid);
        $instance = course_readiness::get_instances([$courseid])[$courseid] ?? null;
        $done = [];
        if ($instance) {
            self::require_publish($context);
            // Every enabled LTI 1.3 publication of the course, not only the oldest: otherwise a second one would keep
            // offering it.
            $records = $DB->get_records_sql(
                "SELECT e.*
                   FROM {enrol} e
                   JOIN {enrol_lti_tools} elt ON elt.enrolid = e.id
                  WHERE e.courseid = :courseid AND e.enrol = :enrolname AND e.status = :status
                    AND elt.ltiversion = :ltiversion AND elt.contextid = :contextid",
                [
                    'courseid' => $courseid,
                    'enrolname' => 'lti',
                    'status' => ENROL_INSTANCE_ENABLED,
                    'ltiversion' => published_courses::LTI_VERSION,
                    'contextid' => $context->id,
                ]
            );
            $plugin = enrol_get_plugin('lti');
            foreach ($records as $record) {
                $plugin->update_status($record, ENROL_INSTANCE_DISABLED);
            }
            if ($records) {
                course_withdrawn::create_from_course($courseid, (int)$instance->id)->trigger();
                $done[] = course_result::ACTION_WITHDRAW;
            }
        }
        return new course_result($courseid, true, $done, '', course_readiness::for_course($courseid));
    }

    /**
     * Offer several courses, one by one.
     *
     * @param int[] $courseids Courses
     * @return course_result[] Keyed by course id; one not published comes back failed with its reason
     */
    public static function offer_many(array $courseids): array {
        $results = [];
        foreach (array_unique(array_map('intval', $courseids)) as $courseid) {
            $results[$courseid] = self::run($courseid, static fn() => self::offer($courseid));
        }
        return $results;
    }

    /**
     * Withdraw several courses, one by one.
     *
     * @param int[] $courseids Courses
     * @return course_result[] Keyed by course id
     */
    public static function withdraw_many(array $courseids): array {
        $results = [];
        foreach (array_unique(array_map('intval', $courseids)) as $courseid) {
            $results[$courseid] = self::run($courseid, static fn() => self::withdraw($courseid));
        }
        return $results;
    }

    /**
     * Whether a course is in the shared category or one of its subcategories.
     *
     * @param int $courseid Course
     * @return bool False as well when no category is shared
     */
    public static function is_in_shared_tree(int $courseid): bool {
        global $DB;
        $shared = share::get_category();
        if (!$shared) {
            return false;
        }
        $path = $DB->get_field_sql(
            "SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category WHERE c.id = :courseid",
            ['courseid' => $courseid]
        );
        if ($path === false) {
            return false;
        }
        return $path === $shared->path || str_starts_with((string)$path, $shared->path . '/');
    }

    /**
     * Courses of the shared category and its subcategories.
     *
     * @param bool $visibleonly Only the visible ones
     * @return int[] Course ids, in the order of the course list
     */
    public static function get_shared_course_ids(bool $visibleonly = false): array {
        global $DB;
        $shared = share::get_category();
        if (!$shared) {
            return [];
        }
        $like = $DB->sql_like('cc.path', ':sharedpath');
        $visible = $visibleonly ? ' AND c.visible = 1' : '';
        return array_map('intval', $DB->get_fieldset_sql(
            "SELECT c.id
               FROM {course} c
               JOIN {course_categories} cc ON cc.id = c.category
              WHERE (cc.id = :sharedcategory OR {$like}) AND c.id <> :siteid{$visible}
           ORDER BY c.sortorder",
            [
                'sharedcategory' => (int)$shared->id,
                'sharedpath' => $DB->sql_like_escape((string)$shared->path) . '/%',
                'siteid' => SITEID,
            ]
        ));
    }

    /**
     * Fields of a new publication: LTI 1.3 at course level, with the values of Provider › Settings › Publication and,
     * for the rest, the defaults of the form of enrol_lti.
     *
     * @param int $contextid Context of the course
     * @return array Fields for enrol_lti_plugin::add_instance()
     */
    public static function get_publication_fields(int $contextid): array {
        global $CFG;
        require_once($CFG->dirroot . '/auth/lti/auth.php');

        $config = get_config(share::COMPONENT);
        $provisioning = ($config->{self::SETTING_PROVISIONING} ?? '') === self::PROVISIONING_PROMPT ?
            auth_plugin_lti::PROVISIONING_MODE_PROMPT_NEW_EXISTING : auth_plugin_lti::PROVISIONING_MODE_AUTO_ONLY;
        $emaildisplay = get_config('enrol_lti', 'emaildisplay');
        return [
            'name' => '',
            'contextid' => $contextid,
            'ltiversion' => published_courses::LTI_VERSION,
            'status' => ENROL_INSTANCE_ENABLED,
            'enrolstartdate' => 0,
            'enrolenddate' => 0,
            'enrolperiod' => 0,
            'maxenrolled' => 0,
            'roleinstructor' => self::get_role_id(self::SETTING_ROLEINSTRUCTOR, 'editingteacher'),
            'rolelearner' => self::get_role_id(self::SETTING_ROLELEARNER, 'student'),
            // Teachers keep the default of enrol_lti; the setting is for the learners.
            'provisioningmodeinstructor' => auth_plugin_lti::PROVISIONING_MODE_PROMPT_NEW_EXISTING,
            'provisioningmodelearner' => $provisioning,
            'gradesync' => (int)($config->{self::SETTING_GRADESYNC} ?? 1) ? 1 : 0,
            'gradesynccompletion' => (int)($config->{self::SETTING_GRADESYNCCOMPLETION} ?? 0) ? 1 : 0,
            'membersync' => (int)($config->{self::SETTING_MEMBERSYNC} ?? 1) ? 1 : 0,
            'membersyncmode' => \enrol_lti\helper::MEMBER_SYNC_ENROL_AND_UNENROL,
            'maildisplay' => is_numeric($emaildisplay) ? (int)$emaildisplay : 2,
            'city' => (string)get_config('enrol_lti', 'city'),
            'country' => (string)get_config('enrol_lti', 'country'),
            'timezone' => (string)(get_config('enrol_lti', 'timezone') ?: '99'),
            'lang' => (string)(get_config('enrol_lti', 'lang') ?: $CFG->lang),
            'institution' => (string)get_config('enrol_lti', 'institution'),
        ];
    }

    /**
     * Role of a setting of the publication: the one chosen, if it still exists, or the first role of the archetype.
     *
     * @param string $setting SETTING_ROLEINSTRUCTOR or SETTING_ROLELEARNER
     * @param string $archetype Archetype of the default role
     * @return int Role id, 0 if there is none
     */
    public static function get_role_id(string $setting, string $archetype): int {
        global $DB;
        $roleid = (int)get_config(share::COMPONENT, $setting);
        if ($roleid > 0 && $DB->record_exists('role', ['id' => $roleid])) {
            return $roleid;
        }
        $roles = get_archetype_roles($archetype);
        return $roles ? (int)reset($roles)->id : 0;
    }

    /**
     * The course custom field of the duration, if it exists.
     *
     * @return int|null Id of the field
     */
    public static function get_duration_field(): ?int {
        global $DB;
        $id = $DB->get_field_sql(
            "SELECT f.id
               FROM {customfield_field} f
               JOIN {customfield_category} cat ON cat.id = f.categoryid
              WHERE cat.component = :component AND cat.area = :area AND f.shortname = :shortname",
            ['component' => 'core_course', 'area' => 'course', 'shortname' => published_courses::DURATION_FIELD],
            IGNORE_MULTIPLE
        );
        return $id ? (int)$id : null;
    }

    /**
     * Ask for what publishing a course needs, as enrol_lti_plugin::can_add_instance() does.
     *
     * @param context_course $context Context of the course
     * @return void
     */
    private static function require_publish(context_course $context): void {
        require_capability('moodle/course:enrolconfig', $context);
        require_capability('enrol/lti:config', $context);
    }

    /**
     * Run an action on one course of a batch: a failure comes back as a result with its reason.
     *
     * @param int $courseid Course
     * @param callable $action The action, returning a course_result
     * @return course_result
     */
    private static function run(int $courseid, callable $action): course_result {
        try {
            return $action();
        } catch (moodle_exception $e) {
            return new course_result($courseid, false, [], $e->getMessage());
        }
    }
}
