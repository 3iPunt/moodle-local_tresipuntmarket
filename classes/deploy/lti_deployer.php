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
use core_courseformat\formatactions;
use core_text;
use dml_exception;
use local_tresipuntmarket\content;
use local_tresipuntmarket\provider;
use moodle_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/mod/lti/locallib.php');

/**
 * LTI deployment helper.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lti_deployer {
    /** @var int Maximum grade of the deployed activity: the minimum passing grade is on this scale. */
    public const GRADE_MAX = 100;

    /** @var int Section names longer than this are rejected by sectionactions::update() in Moodle 4.5. */
    private const SECTION_NAME_MAX = 255;

    /**
     * Create an LTI 1.3 activity inside a course.
     *
     * Key rules:
     * - The tool must be a valid LTI 1.3 site tool (validate_tool_type()).
     * - toolurl is left empty, so the activity launches the URL of the tool type.
     * - The content to launch goes in the custom parameters the connector gives
     *   (provider::get_lti_custom_parameters()).
     * - cmidnumber is "tmarket:<catalogid>:<contentid>" (provider::build_activity_idnumber()).
     * - In a multi-activity course the section gets the activity name.
     *
     * If it fails, the course created for the deployment is removed (course_deployer::discard_course()).
     *
     * @param provider $provider Provider instance
     * @param int $courseid Target course id
     * @param content $content Content being deployed
     * @param int $section Course section number
     * @param string $mode Launch mode (complete|content|test)
     * @param string|null $idnumber Id number of the activity; the main one of the content if null
     * @return int Course module id (cmid)
     * @throws moodle_exception
     */
    public static function create_lti(
        provider $provider,
        int $courseid,
        content $content,
        int $section,
        string $mode,
        ?string $idnumber = null
    ): int {
        try {
            return self::create_lti_module($provider, $courseid, $content, $section, $mode, $idnumber);
        } catch (\Throwable $e) {
            course_deployer::discard_course($courseid);
            throw $e;
        }
    }

    /**
     * Create the LTI activity (see create_lti()).
     *
     * @param provider $provider Provider instance
     * @param int $courseid Target course id
     * @param content $content Content being deployed
     * @param int $section Course section number
     * @param string $mode Launch mode (complete|content|test)
     * @param string|null $idnumber Id number of the activity; the main one of the content if null
     * @return int Course module id (cmid)
     * @throws moodle_exception
     */
    private static function create_lti_module(
        provider $provider,
        int $courseid,
        content $content,
        int $section,
        string $mode,
        ?string $idnumber
    ): int {
        // 1) Tool type configured per provider, checked before anything is added to the course.
        $ltitype = self::validate_tool_type($provider->get_lti_tool_typeid());

        // 2) Build module payload.
        $module = new stdClass();
        $module->modulename = 'lti';
        $module->course     = $courseid;
        $module->section    = $section;

        $module->name = self::get_display_name($content->get_name(), $mode, $content->get_language());
        $module->introeditor = [
            'text'   => $content->get_description() ?? '',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ];

        // Stable tracking id, the same for every connector: it is how the usage of a content is found.
        $module->cmidnumber = $idnumber ?? $provider->build_activity_idnumber($content);

        // LTI 1.3.
        $module->typeid = (int)$ltitype->id;

        // Empty on purpose: with a typeid, mod_lti launches the URL of the tool type (lti_get_launch_data() and
        // lti_build_login_request()), so a later change of the tool URL reaches every deployed activity.
        $module->toolurl = '';

        // What the tool must launch: each connector says how (GoodHabitz "course=<url>", enrol_lti "id=<uuid>").
        $module->instructorcustomparameters = self::format_custom_parameters(
            $provider->get_lti_custom_parameters($content, $mode)
        );

        // Only honoured when the tool delegates the decision (lti_force_type_config_settings()).
        $module->instructorchoiceacceptgrades = LTI_SETTING_ALWAYS;
        $module->grade = self::GRADE_MAX;

        // How it opens: what its catalogue says (as the LTI tool says, embedded or in a new window). The teacher can
        // still change it in the settings of the activity.
        $module->launchcontainer = (int)$provider->get_catalog()->get('launchcontainer') ?: LTI_LAUNCH_CONTAINER_DEFAULT;

        // UI / behaviour.
        $module->showdescription       = 0;
        $module->visible               = 1;
        $module->showtitlelaunch       = 1;
        $module->showdescriptionlaunch = 1;

        self::set_completion($module, $courseid, $ltitype);

        // 3) Create module. create_module() also stores gradepass in the grade item (edit_module_post_actions()).
        $result = create_module($module);
        $cmid = (int)$result->coursemodule;

        // 4) Multi-activity courses: name the section after its activity.
        if ($section > 0) {
            self::name_section($courseid, $section, $module->name);
        }

        // 5) Course completion: only on an activity that can be completed.
        $hascompletion = (int)$module->completion !== COMPLETION_TRACKING_NONE;
        if ($hascompletion && get_config('local_tresipuntmarket', 'enablecompletiononimport')) {
            course_deployer::configure_course_completion_activity_criteria($courseid, [$cmid]);
        }

        return $cmid;
    }

    /**
     * Custom parameters in the "name=value" lines mod_lti expects.
     *
     * Names keep only letters, digits and underscores, and values lose line breaks, so a value cannot add parameters.
     *
     * @param array $parameters Values keyed by parameter name
     * @return string
     */
    public static function format_custom_parameters(array $parameters): string {
        $lines = [];
        foreach ($parameters as $name => $value) {
            $name = preg_replace('/[^A-Za-z0-9_]/', '', (string)$name);
            if ($name === '' || $value === null) {
                continue;
            }
            $lines[] = $name . '=' . str_replace(["\r", "\n"], '', (string)$value);
        }
        return implode("\n", $lines);
    }

    /**
     * Check that the LTI tool type can be used to deploy: it exists, is LTI 1.3, is active and is a site tool.
     *
     * @param int $typeid Tool type id (lti_types.id)
     * @return stdClass Tool type record
     * @throws moodle_exception With a message that says what to fix
     */
    public static function validate_tool_type(int $typeid): stdClass {
        global $DB;

        $ltitype = $DB->get_record('lti_types', ['id' => $typeid], 'id, name, baseurl, state, course, ltiversion');
        if (!$ltitype) {
            throw new moodle_exception('ltitool_missing', 'local_tresipuntmarket', '', $typeid);
        }

        $name = format_string($ltitype->name, true, ['context' => \context_system::instance()]);
        if ($ltitype->ltiversion !== LTI_VERSION_1P3) {
            throw new moodle_exception('ltitool_notlti13', 'local_tresipuntmarket', '', $name);
        }
        if ((int)$ltitype->state !== LTI_TOOL_STATE_CONFIGURED) {
            throw new moodle_exception('ltitool_notactive', 'local_tresipuntmarket', '', $name);
        }
        if ((int)$ltitype->course !== (int)SITEID) {
            throw new moodle_exception('ltitool_notsite', 'local_tresipuntmarket', '', $name);
        }
        if (trim((string)$ltitype->baseurl) === '') {
            throw new moodle_exception('invalid_lti_tool', 'local_tresipuntmarket');
        }

        return $ltitype;
    }

    /**
     * Set the activity completion from the plugin settings.
     *
     * - enablegradecompletion: completed on receiving a grade, passing the minimum grade if it is above 0. Only when
     *   the tool can send grades back; otherwise the grade never arrives, so it falls back to completion on view and
     *   records a warning.
     * - enablecompletiononimport: completed when viewed.
     *
     * Nothing is set when completion is disabled for the site or the course, as add_moduleinfo() would drop it.
     *
     * @param stdClass $module Module payload for create_module()
     * @param int $courseid Course id
     * @param stdClass $ltitype Tool type record
     * @return void
     * @throws dml_exception
     */
    private static function set_completion(stdClass $module, int $courseid, stdClass $ltitype): void {
        $module->completion = COMPLETION_TRACKING_NONE;

        $completion = new \completion_info(get_course($courseid));
        if (!$completion->is_enabled()) {
            return;
        }

        $bygrade = (bool)get_config('local_tresipuntmarket', 'enablegradecompletion');
        $onview = (bool)get_config('local_tresipuntmarket', 'enablecompletiononimport');

        if ($bygrade && self::tool_sends_grades((int)$ltitype->id)) {
            $gradepass = self::get_minimum_passing_grade();
            $module->completion = COMPLETION_TRACKING_AUTOMATIC;
            $module->completionusegrade = 1;
            $module->completionpassgrade = $gradepass > 0 ? 1 : 0;
            $module->gradepass = $gradepass;
            return;
        }

        if ($bygrade) {
            course_deployer::add_warning($courseid, 'deploy_warning_nogradeservice');
            $onview = true;
        }

        if ($onview) {
            $module->completion = COMPLETION_TRACKING_AUTOMATIC;
            $module->completionview = COMPLETION_VIEW_REQUIRED;
        }
    }

    /**
     * Whether the tool can send grades back to the activity.
     *
     * An LTI 1.3 tool only gets the grade service when "IMS LTI Assignment and Grade Services" is enabled, and the
     * grade item only exists if the tool does not refuse grades ("Accept grades from the tool" set to never).
     *
     * @param int $typeid Tool type id
     * @return bool
     */
    private static function tool_sends_grades(int $typeid): bool {
        $config = lti_get_type_config($typeid);

        if (isset($config['acceptgrades']) && (int)$config['acceptgrades'] === LTI_SETTING_NEVER) {
            return false;
        }

        return !empty($config['ltiservice_gradesynchronization']);
    }

    /**
     * Minimum passing grade from the settings, limited to the activity scale (0 to GRADE_MAX).
     *
     * @return float
     * @throws dml_exception
     */
    public static function get_minimum_passing_grade(): float {
        $value = get_config('local_tresipuntmarket', 'minimumpassinggrade');
        $grade = is_numeric($value) ? (float)$value : 0.0;

        return max(0.0, min((float)self::GRADE_MAX, $grade));
    }

    /**
     * Give a section the name of its activity, unless it already has one.
     *
     * @param int $courseid Course id
     * @param int $sectionnum Section number
     * @param string $name Activity name
     * @return void
     * @throws moodle_exception
     */
    private static function name_section(int $courseid, int $sectionnum, string $name): void {
        $sectioninfo = get_fast_modinfo($courseid)->get_section_info($sectionnum);
        if (!$sectioninfo || trim((string)$sectioninfo->name) !== '') {
            return;
        }

        formatactions::section($courseid)->update($sectioninfo, [
            'name' => core_text::substr($name, 0, self::SECTION_NAME_MAX),
        ]);
    }

    /**
     * Get display name.
     *
     * The full mode (single-activity courses) uses the content title alone. The other modes get a prefix in the
     * language of the content, so the name does not mix the language of the person deploying with the language of
     * the title; if the plugin is not translated into that language, the title is used alone.
     *
     * @param string $name Content title
     * @param string $mode Launch mode (complete|content|test)
     * @param string|null $language Content language code
     * @return string
     * @throws coding_exception
     */
    protected static function get_display_name(string $name, string $mode, ?string $language = null): string {
        $map = [
            'content' => 'content_prefix',
            'test'    => 'test_prefix',
        ];

        if (!isset($map[$mode])) {
            return $name;
        }

        $lang = self::get_installed_language($language);
        if ($lang === null) {
            return $name;
        }

        $stringmanager = get_string_manager();
        $prefix = $stringmanager->get_string($map[$mode], 'local_tresipuntmarket', null, $lang);

        // A missing translation falls back to English: treat it as not translated.
        $english = $stringmanager->get_string($map[$mode], 'local_tresipuntmarket', null, 'en');
        if (strpos($lang, 'en') !== 0 && $prefix === $english) {
            return $name;
        }

        return $prefix . ' ' . $name;
    }

    /**
     * Moodle language installed in the site for a content language code (es, es-ES, pt_BR...).
     *
     * @param string|null $language Content language code
     * @return string|null Installed Moodle language code, or null if there is none
     */
    private static function get_installed_language(?string $language): ?string {
        $code = str_replace('-', '_', core_text::strtolower(trim((string)$language)));
        if ($code === '') {
            return null;
        }

        $stringmanager = get_string_manager();
        foreach (array_unique([$code, explode('_', $code)[0]]) as $candidate) {
            if ($stringmanager->translation_exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
