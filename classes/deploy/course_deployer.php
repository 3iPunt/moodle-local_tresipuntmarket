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

namespace local_tresipuntmarket\deploy;

use coding_exception;
use context_course;
use context_coursecat;
use dml_exception;
use file_exception;
use file_storage;
use finfo;
use format_singleactivity;
use local_tresipuntmarket\content;
use local_tresipuntmarket\local\log\error_logger;
use moodle_exception;
use moodle_url;
use required_capability_exception;
use stdClass;
use stored_file_creation_exception;

defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/filelib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Course deployment helper.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_deployer {
    /**
     * Base filename (without extension) stored in "Course summary files" (overviewfiles).
     *
     * The extension is derived from the downloaded content, never from the URL.
     */
    private const OVERVIEW_IMAGE_BASENAME = 'icon-landscape';

    /** @var int Connection timeout for the image download, in seconds: a slow catalogue must not hold the deployment. */
    private const IMAGE_CONNECT_TIMEOUT = 10;

    /** @var int Total timeout for the image download, in seconds. */
    private const IMAGE_TIMEOUT = 20;

    /** @var int Largest course image accepted, in bytes. */
    private const IMAGE_MAX_BYTES = 5 * 1024 * 1024;

    /**
     * Image MIME types accepted for the course image, with the extension they are stored with.
     *
     * Limited to the "web_image" types that stored_file::is_valid_image() accepts in every supported version, so the
     * course card can show it; SVG is left out on purpose because it can carry scripts.
     */
    private const IMAGE_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
    ];

    /**
     * Courses created by this helper during the current request.
     *
     * The value tells whether the course was created outside a database transaction, which is what decides who cleans
     * it up if the deployment fails (see discard_course()).
     *
     * @var bool[] Keyed by course id.
     */
    private static array $createdcourses = [];

    /** @var string[][] Non-blocking deployment warnings (string identifiers), keyed by course id. */
    private static array $warnings = [];

    /**
     * Images downloaded before the deployment transaction, keyed by URL.
     *
     * The value is the image (contents and extension), or null if it could not be used.
     *
     * @var array
     */
    private static array $prefetchedimages = [];

    /**
     * Create a Moodle course for a single-activity deployment.
     *
     * The course will be created using the "singleactivity" format.
     * The activity itself must be created separately.
     *
     * @param content $content Content being deployed
     * @param deploy_options $options Deployment options
     * @param int|null $catalogid Catalogue of the content, for the error log
     * @return stdClass Created course record
     * @throws moodle_exception
     */
    public static function create_single_course(content $content, deploy_options $options, ?int $catalogid = null): stdClass {
        $course = self::create_base_course($content, $options, 'singleactivity');

        // Apply image right after creation.
        self::apply_course_images($course, $content, $catalogid);

        return $course;
    }

    /**
     * Create a Moodle course for a multi-activity deployment.
     *
     * The course will be created using the selected course format
     * (topics, weeks, fresk, etc.).
     *
     * @param content $content Content being deployed
     * @param deploy_options $options Deployment options
     * @param int|null $catalogid Catalogue of the content, for the error log
     * @return stdClass Created course record
     * @throws moodle_exception
     */
    public static function create_multi_course(content $content, deploy_options $options, ?int $catalogid = null): stdClass {
        $format = $options->get_format();
        if ($format === null) {
            throw new moodle_exception('missingformat', 'local_tresipuntmarket');
        }

        $course = self::create_base_course($content, $options, $format);

        // Apply image right after creation.
        self::apply_course_images($course, $content, $catalogid);

        return $course;
    }

    /**
     * Create the base Moodle course record.
     *
     * This method contains all shared logic between single and multi deployments.
     *
     * @param content $content
     * @param deploy_options $options
     * @param string $format Moodle course format
     * @return stdClass Created course record
     * @throws moodle_exception
     */
    private static function create_base_course(content $content, deploy_options $options, string $format): stdClass {
        global $DB;

        self::require_deploy_capabilities($options->get_categoryid());

        $record = new stdClass();
        $record->fullname       = $content->get_name();
        $record->shortname      = self::generate_shortname($content);
        $record->category       = $options->get_categoryid();
        $record->summary        = $content->get_description() ?? '';
        $record->summaryformat  = FORMAT_HTML;
        $record->format         = $format;
        $record->visible        = 1;
        $record->newsitems      = 0;
        // Without it create_course() stores 0 (1 January 1970).
        $record->startdate      = usergetmidnight(time());
        $record->enablecompletion = self::get_course_completion_value();

        $intransaction = $DB->is_transaction_started();
        $course = create_course($record);
        self::$createdcourses[(int)$course->id] = !$intransaction;

        return $course;
    }

    /**
     * Whether the settings ask the deployed activities to track completion.
     *
     * Completion by grade also needs completion tracking in the course, otherwise add_moduleinfo() drops the
     * activity completion settings (course/modlib.php, completion_info::is_enabled()).
     *
     * @return bool
     * @throws dml_exception
     */
    public static function is_completion_requested(): bool {
        return \completion_info::is_enabled_for_site()
            && (get_config('local_tresipuntmarket', 'enablecompletiononimport')
                || get_config('local_tresipuntmarket', 'enablegradecompletion'));
    }

    /**
     * Value for the course "enablecompletion" field.
     *
     * When completion is requested it is forced on, whatever moodlecourse/enablecompletion says; otherwise the
     * course follows the site default, as a course created from the form would.
     *
     * @return int COMPLETION_ENABLED or COMPLETION_DISABLED
     * @throws dml_exception
     */
    private static function get_course_completion_value(): int {
        if (!\completion_info::is_enabled_for_site()) {
            return COMPLETION_DISABLED;
        }
        if (self::is_completion_requested()) {
            return COMPLETION_ENABLED;
        }
        return get_config('moodlecourse', 'enablecompletion') ? COMPLETION_ENABLED : COMPLETION_DISABLED;
    }

    /**
     * Check, before creating anything, the capabilities the activity creation will need in the new course.
     *
     * create_course() does not enrol the creator, so in the new course they only hold what they inherit from the
     * category. Checking it here fails before the course exists instead of leaving it empty.
     *
     * @param int $categoryid Destination category id
     * @return void
     * @throws required_capability_exception
     * @throws coding_exception
     */
    private static function require_deploy_capabilities(int $categoryid): void {
        $context = context_coursecat::instance($categoryid);
        require_capability('moodle/course:manageactivities', $context);
        require_capability('mod/lti:addinstance', $context);
    }

    /**
     * Remove a course created by this helper when its deployment fails half way.
     *
     * Only courses created in this same request are removed, so an existing course is never touched. When the
     * course was created inside a caller's transaction, that caller's rollback removes it and nothing is done here.
     * Errors are reported as debugging so they do not hide the original exception.
     *
     * @param int $courseid Course id
     * @return void
     */
    public static function discard_course(int $courseid): void {
        global $DB;

        if (!array_key_exists($courseid, self::$createdcourses)) {
            return;
        }
        $createdoutsidetransaction = self::$createdcourses[$courseid];
        unset(self::$createdcourses[$courseid], self::$warnings[$courseid]);

        if (!$createdoutsidetransaction) {
            return;
        }

        try {
            if ($DB->is_transaction_started()) {
                // No transaction was open when the course was created, so this one was left open by the core
                // call that failed (add_moduleinfo() opens its own). The request shutdown would roll it back
                // anyway, and the course deletion with it.
                $DB->force_transaction_rollback();
            }
            delete_course($courseid, false);
        } catch (\Throwable $e) {
            $message = 'Could not remove the course ' . $courseid . ' of a failed deployment: ' . $e->getMessage();
            debugging($message, DEBUG_DEVELOPER);
        }
    }

    /**
     * Record a non-blocking problem of a deployment, to report it with the result.
     *
     * @param int $courseid Course id
     * @param string $identifier String identifier in local_tresipuntmarket
     * @return void
     */
    public static function add_warning(int $courseid, string $identifier): void {
        if (!in_array($identifier, self::$warnings[$courseid] ?? [], true)) {
            self::$warnings[$courseid][] = $identifier;
        }
    }

    /**
     * Non-blocking problems found while deploying a course in this request (the course was created anyway).
     *
     * @param int $courseid Course id
     * @return string[] Localised messages
     * @throws coding_exception
     */
    public static function get_warnings(int $courseid): array {
        return array_map(
            static fn(string $identifier): string => get_string($identifier, 'local_tresipuntmarket'),
            self::$warnings[$courseid] ?? []
        );
    }

    /**
     * Ensure that course completion tracking is enabled.
     *
     * @param int $courseid
     * @return void
     * @throws dml_exception
     * @throws coding_exception
     */
    public static function ensure_course_completion_enabled(int $courseid): void {
        global $DB;

        $course = $DB->get_record('course', ['id' => $courseid], 'id, enablecompletion', MUST_EXIST);

        if ((int)$course->enablecompletion === 1) {
            return;
        }

        $course->enablecompletion = 1;
        $DB->update_record('course', $course);

        // Rebuild cache to ensure formats / completion APIs see the change.
        rebuild_course_cache($courseid, true);
    }

    /**
     * Enable "view" completion tracking for given course modules.
     *
     * @param int $courseid
     * @param int[] $cmids
     * @return void
     * @throws dml_exception|coding_exception
     */
    public static function enable_view_completion_for_cmids(int $courseid, array $cmids): void {
        global $DB;

        if (empty($cmids)) {
            return;
        }

        foreach ($cmids as $cmid) {
            // Fetch course module.
            $cm = $DB->get_record(
                'course_modules',
                ['id' => $cmid, 'course' => $courseid],
                'id, completion, completionview',
                IGNORE_MISSING
            );

            if (!$cm) {
                continue;
            }

            $needsupdate = false;

            // Enable completion if disabled.
            if ((int)$cm->completion === COMPLETION_DISABLED) {
                $cm->completion = COMPLETION_TRACKING_AUTOMATIC;
                $needsupdate = true;
            }

            // Enable "view required".
            if ((int)$cm->completionview !== 1) {
                $cm->completionview = 1;
                $needsupdate = true;
            }

            if ($needsupdate) {
                $DB->update_record('course_modules', $cm);
            }
        }

        // Refresh modinfo / completion cache.
        rebuild_course_cache($courseid, true);
    }

    /**
     * Add course completion criteria based on completion of specific activities (cmids).
     *
     * This configures "Course completion" using criteria type "Activity completion",
     * and sets aggregation to ALL (all selected activities must be completed).
     *
     * Only course modules with completion tracking are added: completion_criteria_activity::review() can only be met
     * by a completed activity, so a criterion on an activity without completion would block the course for ever.
     *
     * Best-effort: it will not delete existing criteria; it only adds missing ones.
     *
     * @param int $courseid
     * @param int[] $cmids
     * @return void
     * @throws dml_exception
     * @throws moodle_exception
     */
    public static function configure_course_completion_activity_criteria(int $courseid, array $cmids): void {
        global $DB, $CFG;

        $validcmids = array_values(array_filter(array_map('intval', $cmids), static fn(int $id): bool => $id > 0));
        if (empty($validcmids)) {
            return;
        }

        require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');
        require_once($CFG->dirroot . '/completion/completion_aggregation.php');

        [$insql, $params] = $DB->get_in_or_equal($validcmids, SQL_PARAMS_NAMED);
        $params['courseid'] = $courseid;
        $params['disabled'] = COMPLETION_TRACKING_NONE;

        $cms = $DB->get_records_sql(
            "SELECT cm.id AS cmid, m.name AS modulename
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module
              WHERE cm.course = :courseid
                AND cm.completion <> :disabled
                AND cm.id $insql",
            $params
        );
        if (empty($cms)) {
            return;
        }

        // 1) Ensure course completion is enabled (should already be done when the course was created).
        self::ensure_course_completion_enabled($courseid);

        // 2) Aggregation method for activity criteria: ALL.
        $aggregation = new \completion_aggregation([
            'course' => $courseid,
            'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY,
        ]);
        $aggregation->setMethod(COMPLETION_AGGREGATION_ALL);
        $aggregation->save();

        // 3) Add the missing activity criteria.
        foreach ($cms as $cm) {
            $existing = $DB->get_record(
                'course_completion_criteria',
                [
                    'course' => $courseid,
                    'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY,
                    'moduleinstance' => (int)$cm->cmid,
                ],
                '*',
                IGNORE_MISSING
            );

            if ($existing) {
                continue;
            }

            $criterion = new \completion_criteria_activity();
            $criterion->course = $courseid;
            $criterion->module = $cm->modulename;
            $criterion->moduleinstance = (int)$cm->cmid;
            $criterion->insert();
        }

        // 4) Rebuild caches so UI/logic picks up new completion settings immediately.
        rebuild_course_cache($courseid, true);
    }

    /**
     * Download the image of a content before the deployment transaction starts.
     *
     * Downloading can take up to IMAGE_TIMEOUT seconds; inside the transaction it would hold the locks of the course
     * creation (the category, the sort order) all that time. apply_course_images() then uses the downloaded copy.
     * A failure is logged here, outside the transaction, so a rolled back deployment does not lose it.
     *
     * @param content $content Content
     * @param int|null $catalogid Catalogue of the content, for the error log
     * @return void
     */
    public static function prefetch_image(content $content, ?int $catalogid = null): void {
        $url = self::get_image_url($content);
        if ($url === null || array_key_exists($url, self::$prefetchedimages)) {
            return;
        }
        self::$prefetchedimages[$url] = self::fetch_image($url, $content, $catalogid);
    }

    /**
     * Forget the image downloaded for a content once its deployment is over.
     *
     * @param content $content Content
     * @return void
     */
    public static function forget_image(content $content): void {
        $url = self::get_image_url($content);
        if ($url !== null) {
            unset(self::$prefetchedimages[$url]);
        }
    }

    /**
     * Apply the catalogue image to the Moodle course.
     *
     * - Takes the image of the content (content::get_image()).
     * - Stores it inside the course "Course summary files" (course/overviewfiles).
     *
     * Best-effort: a missing, slow or invalid image never stops the deployment. When the catalogue has an image that
     * cannot be used, a warning is recorded for the course (get_warnings()) and the error goes to the error log.
     *
     * @param stdClass $course
     * @param content $content
     * @param int|null $catalogid Catalogue of the content, for the error log
     * @return void
     */
    public static function apply_course_images(stdClass $course, content $content, ?int $catalogid = null): void {
        if (empty($course->id)) {
            return;
        }

        $url = self::get_image_url($content);
        if ($url === null) {
            // The catalogue has no image for this content: nothing to report.
            return;
        }

        $image = array_key_exists($url, self::$prefetchedimages)
            ? self::$prefetchedimages[$url]
            : self::fetch_image($url, $content, $catalogid);
        if ($image === null) {
            self::add_warning((int)$course->id, 'deploy_warning_image');
            return;
        }

        try {
            self::put_course_overview_file((int)$course->id, $image['contents'], $image['extension']);
        } catch (\Throwable $e) {
            self::log_image_error($catalogid, $content, $url, ['error' => $e->getMessage()]);
            self::add_warning((int)$course->id, 'deploy_warning_image');
        }
    }

    /**
     * Download an image and log why it cannot be used, if so.
     *
     * @param string $url Image URL
     * @param content $content Content
     * @param int|null $catalogid Catalogue of the content
     * @return array|null ['contents' => string, 'extension' => string], or null if it cannot be used
     */
    private static function fetch_image(string $url, content $content, ?int $catalogid): ?array {
        $problem = [];
        try {
            $image = self::download_image($url, $problem);
        } catch (\Throwable $e) {
            $image = null;
            $problem = ['error' => $e->getMessage()];
        }
        if ($image === null) {
            self::log_image_error($catalogid, $content, $url, $problem);
        }
        return $image;
    }

    /**
     * Log an image that could not be used.
     *
     * @param int|null $catalogid Catalogue of the content
     * @param content $content Content
     * @param string $url Image URL
     * @param array $details What went wrong
     * @return void
     */
    private static function log_image_error(?int $catalogid, content $content, string $url, array $details): void {
        debugging('Course image of content ' . $content->get_id() . ' not used: ' . json_encode($details), DEBUG_DEVELOPER);
        error_logger::log(
            $catalogid,
            error_logger::TYPE_IMAGE,
            get_string('error_image_download', 'local_tresipuntmarket'),
            ['contentid' => $content->get_id(), 'url' => $url] + $details
        );
    }

    /**
     * Download an image with short timeouts and check that it is a usable image.
     *
     * @param string $url Image URL
     * @param array $problem Filled with what went wrong when the image cannot be used
     * @return array|null ['contents' => string, 'extension' => string], or null if it cannot be used
     */
    private static function download_image(string $url, array &$problem = []): ?array {
        $start = microtime(true);
        $response = download_file_content($url, null, null, true, self::IMAGE_TIMEOUT, self::IMAGE_CONNECT_TIMEOUT);
        $elapsedms = (int)round((microtime(true) - $start) * 1000);

        $status = is_object($response) ? (int)$response->status : 0;
        if ($status < 200 || $status >= 300 || !empty($response->error)) {
            $problem = [
                'http' => $status,
                'error' => is_object($response) ? (string)$response->error : '',
                'elapsedms' => $elapsedms,
            ];
            return null;
        }

        $contents = is_string($response->results) ? $response->results : '';
        if ($contents === '' || strlen($contents) > self::IMAGE_MAX_BYTES) {
            $problem = ['http' => $status, 'bytes' => strlen($contents), 'maxbytes' => self::IMAGE_MAX_BYTES];
            return null;
        }

        $extension = self::get_image_extension($contents);
        if ($extension === null) {
            $problem = ['http' => $status, 'mimetype' => (string)(new finfo(FILEINFO_MIME_TYPE))->buffer($contents)];
            return null;
        }

        return ['contents' => $contents, 'extension' => $extension];
    }

    /**
     * Extension for an image, detected from its contents.
     *
     * The URL and the Content-Type header are not trusted: a catalogue behind a login page answers 200 with HTML.
     *
     * @param string $contents File contents
     * @return string|null Extension, or null if it is not an accepted image type
     */
    private static function get_image_extension(string $contents): ?string {
        $mimetype = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if (!is_string($mimetype) || !isset(self::IMAGE_EXTENSIONS[$mimetype])) {
            return null;
        }
        return self::IMAGE_EXTENSIONS[$mimetype];
    }

    /**
     * Image URL of a content (content::get_image()), if it is a web URL.
     *
     * @param content $content Content
     * @return string|null
     */
    private static function get_image_url(content $content): ?string {
        $url = trim((string)$content->get_image());
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return null;
        }
        return $url;
    }

    /**
     * Store a file into course "overviewfiles" (Course summary files).
     *
     * @param int $courseid
     * @param string $contents
     * @param string $extension File extension, without the dot
     * @return void
     * @throws file_exception
     * @throws stored_file_creation_exception
     */
    private static function put_course_overview_file(int $courseid, string $contents, string $extension): void {
        /** @var file_storage $fs */
        $fs = get_file_storage();
        $context = context_course::instance($courseid);

        // Replace whatever is there: the extension may differ from a previous image.
        $fs->delete_area_files($context->id, 'course', 'overviewfiles', 0);

        $filerecord = [
            'contextid' => $context->id,
            'component' => 'course',
            'filearea'  => 'overviewfiles',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => self::OVERVIEW_IMAGE_BASENAME . '.' . $extension,
        ];

        $fs->create_file_from_string($filerecord, $contents);
    }

    /**
     * Configure a course for single-activity format (set activitytype).
     *
     * Singleactivity stores only 'activitytype' in course_format_options. There is no 'activityid'.
     * After setting it, we reorder activities so the first activity of that type goes to section 0.
     *
     * If it fails, the course created for the deployment is removed (discard_course()).
     *
     * @param stdClass $course Course record
     * @param string $modname Module name (e.g. 'lti')
     * @return void
     * @throws moodle_exception
     */
    public static function configure_single_activity(stdClass $course, string $modname): void {
        global $DB;

        try {
            if (empty($course->id)) {
                throw new moodle_exception('invalidcourseid', 'local_tresipuntmarket');
            }
            if (empty($course->format) || $course->format !== 'singleactivity') {
                throw new moodle_exception('invalidcourseformat', 'local_tresipuntmarket');
            }

            // Upsert course_format_options.
            $conditions = [
                'courseid' => (int)$course->id,
                'format'   => 'singleactivity',
                'name'     => 'activitytype',
            ];

            $existing = $DB->get_record('course_format_options', $conditions, '*', IGNORE_MISSING);
            if ($existing) {
                $existing->value = $modname;
                $DB->update_record('course_format_options', $existing);
            } else {
                $record = (object)($conditions + [
                        'sectionid' => 0,
                        'value'     => $modname,
                    ]);
                $DB->insert_record('course_format_options', $record);
            }

            // Refresh caches.
            rebuild_course_cache($course->id, true);

            // Reorder so the "main" activity (first of that type) ends up in section 0.
            /** @var format_singleactivity $format */
            $format = course_get_format($course);
            if (method_exists($format, 'reorder_activities')) {
                $format->reorder_activities();
                rebuild_course_cache($course->id, true);
            }
        } catch (\Throwable $e) {
            if (!empty($course->id)) {
                self::discard_course((int)$course->id);
            }
            throw $e;
        }
    }

    /**
     * Generate a safe shortname for the course: mp_<hash of the content>, with _<n> when the content was imported before.
     *
     * The names in use are read in one query: the same content imported in hundreds of tenants would otherwise test the
     * suffixes one by one.
     *
     * @param content $content
     * @return string
     * @throws dml_exception
     */
    private static function generate_shortname(content $content): string {
        global $DB;

        $base = 'mp_' . substr(sha1($content->get_id()), 0, 12);
        $like = $DB->sql_like('shortname', ':pattern', false, false);
        $taken = $DB->get_fieldset_select('course', 'shortname', "shortname = :base OR {$like}", [
            'base' => $base,
            'pattern' => $DB->sql_like_escape($base . '_') . '%',
        ]);
        $taken = array_flip(array_map('core_text::strtolower', $taken));

        $shortname = $base;
        $i = 1;
        while (isset($taken[$shortname])) {
            $shortname = $base . '_' . $i;
            $i++;
        }

        return $shortname;
    }

    /**
     * Build the course view URL.
     *
     * @param stdClass $course
     * @return string
     * @throws moodle_exception
     */
    public static function get_course_url(stdClass $course): string {
        return (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
    }
}
