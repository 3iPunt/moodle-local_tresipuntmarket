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

namespace local_tresipuntmarket;

use coding_exception;
use context_coursecat;
use context_system;
use core_text;
use dml_exception;
use local_tresipuntmarket\deploy\course_deployer;
use local_tresipuntmarket\deploy\deploy_options;
use local_tresipuntmarket\deploy\lti_deployer;
use local_tresipuntmarket\event\course_imported;
use local_tresipuntmarket\event\import_failed;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\connection_result;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\search\filter_set;
use local_tresipuntmarket\search\provider_result;
use local_tresipuntmarket\search\search_filter;
use moodle_exception;
use moodle_url;
use stdClass;

/**
 * Contract of a connector (subplugin tresipuntmarket_<n>, class \tresipuntmarket_<n>\<n>).
 *
 * A connector is created with its catalogue: everything it needs to connect (URL, keys, LTI tool) comes from it, so
 * the same connector can serve several catalogues. The connector only provides data (search, contents, filters, LTI
 * parameters); the host orchestrates the course, the LTI activities, the completion, the transaction, the usage and
 * the error log in deploy().
 *
 * Content ids: the connector works with its own ids. The interface and the web services use
 * "<catalogid>:<contentid>" (\local_tresipuntmarket\local\content_id), which get_contents() accepts too.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class provider {
    /** @var string Prefix of the activity id numbers ("tmarket:<catalogid>:<contentid>"). */
    public const IDNUMBER_PREFIX = 'tmarket';

    /** @var int Length of course_modules.idnumber. */
    private const IDNUMBER_MAX_LENGTH = 100;

    /** @var catalog Catalogue this connector instance serves. */
    protected catalog $catalog;

    /** @var string Connector name (goodhabitz, moodle...). */
    protected string $component;

    /**
     * Constructor.
     *
     * @param catalog $catalog Catalogue of this connector
     * @throws coding_exception If the catalogue belongs to another connector
     */
    public function __construct(catalog $catalog) {
        $this->component = static::get_provider_name();
        if ((string)$catalog->get('provider') !== $this->component) {
            throw new coding_exception('The catalogue belongs to the connector ' . $catalog->get('provider') .
                ', not to ' . $this->component . '.');
        }
        $this->catalog = $catalog;
    }

    /**
     * Connector name, from the namespace of the class (tresipuntmarket_<n>\<n>).
     *
     * @return string
     */
    public static function get_provider_name(): string {
        $namespace = explode('\\', static::class)[0];
        $prefix = 'tresipuntmarket_';
        return strpos($namespace, $prefix) === 0 ? substr($namespace, strlen($prefix)) : $namespace;
    }

    /**
     * Connection fields of the catalogues of this connector, for the catalogue form.
     *
     * Each field: name, type (text, url, password, select or int), required, default, label (\lang_string), help
     * (optional \lang_string), for select, options (value => label) and, optionally, hideif: [other field, condition,
     * value] to show it only for some values of another field, as moodleform::hideIf() takes them. Password fields
     * are stored encrypted in the catalogue secrets; the others in its settings.
     *
     * @return array[]
     */
    public static function get_config_definition(): array {
        return [];
    }

    /**
     * Icon of the kind of provider: pix/icon of the connector, as Moodle shows it for any plugin.
     *
     * It stands for the connector wherever the kind is chosen or named (choosing the provider of a new catalogue, the
     * guide), and no catalogue replaces it. The logo of a catalogue, which it can replace, is get_default_logo_url().
     *
     * @return moodle_url
     */
    public static function get_provider_icon_url(): moodle_url {
        global $OUTPUT;
        return $OUTPUT->image_url('icon', 'tresipuntmarket_' . static::get_provider_name());
    }

    /**
     * Logo of a catalogue without its own: pix/icon-h.png of the connector, or pix/icon.png.
     *
     * @return moodle_url
     */
    public static function get_default_logo_url(): moodle_url {
        $name = static::get_provider_name();
        $directory = \core_component::get_plugin_directory('tresipuntmarket', $name);
        foreach (['icon-h.png', 'icon.png'] as $file) {
            if ($directory && file_exists($directory . '/pix/' . $file)) {
                return new moodle_url("/local/tresipuntmarket/provider/{$name}/pix/{$file}");
            }
        }
        return new moodle_url('/local/tresipuntmarket/pix/icon.svg');
    }

    /**
     * Whether a site can have several catalogues of this connector (other accounts or hosts).
     *
     * @return bool
     */
    public static function supports_multiple_catalogs(): bool {
        return true;
    }

    /**
     * Import types this connector can deploy: "single" (a single activity course) and "multi" (a course with
     * sections). The import page offers only these, and deploy() refuses the others.
     *
     * @return string[]
     */
    public static function get_import_types(): array {
        return ['single', 'multi'];
    }

    /**
     * Forget what this connector keeps of a catalogue that no longer exists (its own settings, for example).
     *
     * catalog_manager::delete() calls it once the catalogue and what the host keeps of it are deleted. By default the
     * connector keeps nothing of its own.
     *
     * @param int $catalogid Id the deleted catalogue had
     * @return void
     */
    public static function on_catalog_deleted(int $catalogid): void {
    }

    /**
     * Catalogue this instance serves.
     *
     * @return catalog
     */
    public function get_catalog(): catalog {
        return $this->catalog;
    }

    /**
     * Connector name.
     *
     * @return string
     */
    public function get_name(): string {
        return $this->component;
    }

    /**
     * Name of the catalogue, ready to show.
     *
     * @return string
     */
    public function get_label(): string {
        return $this->catalog->get_formatted_name();
    }

    /**
     * Search page of the catalogue.
     *
     * @return string
     */
    public function get_search_url(): string {
        return (new moodle_url('/local/tresipuntmarket/catalog.php', ['id' => $this->catalog->get('id')]))->out(false);
    }

    /**
     * Logo of the catalogue.
     *
     * @return string
     */
    public function get_icon_url(): string {
        return $this->catalog->get_logo_url()->out(false);
    }

    /**
     * Logo of the catalogue for wide headers (the same logo since catalogues have one).
     *
     * @return string
     */
    public function get_icon_horizontal_url(): string {
        return $this->get_icon_url();
    }

    /**
     * Subtitle of the search page.
     *
     * @return string
     * @throws coding_exception
     */
    public function get_subtitle(): string {
        return get_string('plugin_subtitle', 'tresipuntmarket_' . $this->component);
    }

    /**
     * Description of the search page.
     *
     * @return string
     * @throws coding_exception|dml_exception
     */
    public function get_desc(): string {
        $limit = (int)get_config('local_tresipuntmarket', 'limit');
        return get_string('plugin_desc', 'tresipuntmarket_' . $this->component, $limit);
    }

    /**
     * Title of the import page.
     *
     * @return string
     * @throws coding_exception
     */
    public function get_import_title(): string {
        return get_string('import_title', 'tresipuntmarket_' . $this->component);
    }

    /**
     * Description of the import page.
     *
     * @return string
     * @throws coding_exception
     */
    public function get_import_desc(): string {
        return get_string('import_desc', 'tresipuntmarket_' . $this->component);
    }

    /**
     * Title of the deployment page.
     *
     * @return string
     * @throws coding_exception
     */
    public function get_deploy_title(): string {
        return get_string('deploy_title', 'tresipuntmarket_' . $this->component);
    }

    /**
     * Description of the deployment page.
     *
     * @return string
     * @throws coding_exception
     */
    public function get_deploy_desc(): string {
        return get_string('deploy_desc', 'tresipuntmarket_' . $this->component);
    }

    /**
     * Id number of the activities created from a content: "tmarket:<catalogid>:<contentid>[:<suffix>]".
     *
     * The main activity of a course has no suffix, so the usage of a content is found by an exact match. The id
     * number fits course_modules.idnumber (100 characters): a longer content id is replaced by its hash.
     *
     * @param content $content Content
     * @param string $suffix Suffix of the other activities of the same course (their mode)
     * @return string
     */
    public function build_activity_idnumber(content $content, string $suffix = ''): string {
        $suffix = $suffix === '' ? '' : ':' . core_text::substr(preg_replace('/[^A-Za-z0-9_-]/', '', $suffix), 0, 20);
        $prefix = self::IDNUMBER_PREFIX . ':' . (int)$this->catalog->get('id') . ':';
        $idnumber = $prefix . $content->get_id() . $suffix;
        if (core_text::strlen($idnumber) > self::IDNUMBER_MAX_LENGTH) {
            $idnumber = $prefix . 'h' . sha1($content->get_id()) . $suffix;
        }
        return $idnumber;
    }

    /**
     * Test the connection of the catalogue.
     *
     * By default it asks the connector for one content. Connectors with a cheaper call, or with something specific to
     * check, override it.
     *
     * @return connection_result
     */
    public function test_connection(): connection_result {
        try {
            $result = $this->search(new search_filter('', null, null, null, 1, 1));
            return connection_result::success('', ['total' => $result->get_total()]);
        } catch (\Throwable $e) {
            return connection_result::failure(
                get_string('connection_failed', 'local_tresipuntmarket', $e->getMessage()),
                ['exception' => get_class($e)]
            );
        }
    }

    /**
     * Checks of the connector for the Health tab and Reports > System status, on top of those of the host.
     *
     * @return \core\check\check[]
     */
    public function get_status_checks(): array {
        return [];
    }

    /**
     * LTI tool type of the catalogue.
     *
     * @return int lti_types.id
     * @throws moodle_exception If the catalogue has no tool
     */
    public function get_lti_tool_typeid(): int {
        $typeid = (int)$this->catalog->get('ltitypeid');
        if ($typeid <= 0) {
            throw new moodle_exception('ltitool_notconfigured', 'local_tresipuntmarket', '', $this->get_label());
        }
        return $typeid;
    }

    /**
     * Custom LTI parameters that tell the tool which content to launch.
     *
     * None by default. GoodHabitz sends "course=<launch URL>"; a Moodle publishing with enrol_lti expects "id=<uuid>".
     *
     * @param content $content Content
     * @param string $mode Launch mode of the activity (see get_deploy_activities())
     * @return string[] Values keyed by parameter name
     */
    public function get_lti_custom_parameters(content $content, string $mode): array {
        return [];
    }

    /**
     * Activities to create in the course of a content.
     *
     * By default one activity in "complete" mode: in section 0 of a single activity course, in section 1 otherwise.
     * The first one is the main activity of the course.
     *
     * @param content $content Content
     * @param deploy_options $options Deployment options
     * @return array[] Each one with mode (string) and section (int)
     */
    public function get_deploy_activities(content $content, deploy_options $options): array {
        return [
            ['mode' => 'complete', 'section' => $options->is_single() ? 0 : 1],
        ];
    }

    /**
     * Last touches on a deployed course, inside the deployment transaction.
     *
     * @param stdClass $course Course record
     * @param content $content Content
     * @param deploy_options $options Deployment options
     * @param int[] $cmids Activities created, the main one first
     * @return void
     */
    protected function after_deploy(stdClass $course, content $content, deploy_options $options, array $cmids): void {
    }

    /**
     * Contents by id, accepting the ids of the interface ("<catalogid>:<contentid>") or those of the connector.
     *
     * @param string[] $ids Ids
     * @return content[]
     */
    final public function get_contents(array $ids): array {
        $catalogid = (int)$this->catalog->get('id');
        $contentids = [];
        foreach ($ids as $id) {
            $id = (string)$id;
            if (preg_match('/^([1-9]\d*):(.+)$/s', $id, $matches) && (int)$matches[1] === $catalogid) {
                $id = $matches[2];
            }
            $contentids[$id] = $id;
        }
        return $contentids ? $this->get_contents_by_ids(array_values($contentids)) : [];
    }

    /**
     * Create a course from a content of the catalogue.
     *
     * 1. Check the import type and the LTI tool before creating anything.
     * 2. Download the image outside the transaction, so a slow catalogue does not hold database locks.
     * 3. In one transaction: course, activities (deploy_content()) and usage row. A failure rolls everything back.
     * 4. Trigger course_imported; or, if it failed, log the error, trigger import_failed and throw again.
     *
     * The caller checks the permissions (catalog_manager::require_manage() and moodle/course:create in the
     * category).
     *
     * @param content $content Content
     * @param deploy_options $options Deployment options
     * @return array courseid, courseurl, cmid (main activity), cmids, importid and warnings (localised strings)
     * @throws moodle_exception
     */
    final public function deploy(content $content, deploy_options $options): array {
        global $DB, $USER;

        $catalogid = (int)$this->catalog->get('id');

        if (!in_array($options->get_type(), static::get_import_types(), true)) {
            // The import page only offers the types of the connector: this is a call made by hand.
            throw new moodle_exception('importtypenotsupported', 'local_tresipuntmarket', '', s($options->get_type()));
        }

        try {
            lti_deployer::validate_tool_type($this->get_lti_tool_typeid());
        } catch (\Throwable $e) {
            $this->report_deploy_failure($content, $options, error_logger::TYPE_LTI, $e);
            throw $e;
        }

        course_deployer::prefetch_image($content, $catalogid);

        $nested = $DB->is_transaction_started();
        $transaction = $DB->start_delegated_transaction();
        try {
            $result = $this->deploy_content($content, $options);
            $cmids = array_values(array_map('intval', $result['cmids'] ?? []));
            $import = (object)[
                'catalogid' => $catalogid,
                'contentid' => $content->get_id(),
                'courseid' => (int)$result['courseid'],
                'cmid' => $cmids[0] ?? 0,
                'userid' => !empty($USER->id) ? (int)$USER->id : 0,
                'timecreated' => time(),
            ];
            $import->id = $DB->insert_record('local_tresipuntmarket_import', $import);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            self::rollback($transaction, $e, $nested);
            $this->report_deploy_failure($content, $options, error_logger::TYPE_DEPLOY, $e);
            throw $e;
        } finally {
            course_deployer::forget_image($content);
        }

        course_imported::create_from_import($import)->trigger();

        return [
            'courseid' => (int)$import->courseid,
            'courseurl' => (string)$result['courseurl'],
            'cmid' => (int)$import->cmid,
            'cmids' => $cmids,
            'importid' => (int)$import->id,
            'warnings' => course_deployer::get_warnings((int)$import->courseid),
        ];
    }

    /**
     * Create the course and its activities: the default deployment, which a connector rarely needs to change.
     *
     * Use get_deploy_activities(), get_lti_custom_parameters() and after_deploy() to adapt it.
     *
     * @param content $content Content
     * @param deploy_options $options Deployment options
     * @return array courseid, courseurl and cmids (the main activity first)
     * @throws moodle_exception
     */
    protected function deploy_content(content $content, deploy_options $options): array {
        $catalogid = (int)$this->catalog->get('id');
        $course = $options->is_single()
            ? course_deployer::create_single_course($content, $options, $catalogid)
            : course_deployer::create_multi_course($content, $options, $catalogid);

        $activities = array_values($this->get_deploy_activities($content, $options));
        if (!$activities) {
            throw new moodle_exception('noactivitiestodeploy', 'local_tresipuntmarket');
        }
        if ($options->is_single()) {
            // A single activity course shows one activity: the rest would be hidden.
            $activities = array_slice($activities, 0, 1);
        }

        $cmids = [];
        $suffixes = [];
        foreach ($activities as $index => $activity) {
            $mode = (string)($activity['mode'] ?? 'complete');
            $suffix = '';
            if ($index > 0) {
                $suffix = isset($suffixes[$mode]) ? $mode . ($index + 1) : $mode;
                $suffixes[$mode] = true;
            }
            $cmids[] = lti_deployer::create_lti(
                $this,
                (int)$course->id,
                $content,
                (int)($activity['section'] ?? 0),
                $mode,
                $this->build_activity_idnumber($content, $suffix)
            );
        }

        if ($options->is_single()) {
            course_deployer::configure_single_activity($course, 'lti');
        }
        $this->after_deploy($course, $content, $options, $cmids);

        return [
            'courseid' => (int)$course->id,
            'courseurl' => course_deployer::get_course_url($course),
            'cmids' => $cmids,
        ];
    }

    /**
     * Roll back the deployment transaction, also when a core call failed with its own transaction still open.
     *
     * @param \moodle_transaction $transaction Deployment transaction
     * @param \Throwable $e Failure
     * @param bool $nested Whether a caller had a transaction open before the deployment
     * @return void
     */
    private static function rollback(\moodle_transaction $transaction, \Throwable $e, bool $nested): void {
        global $DB;

        try {
            $transaction->rollback($e);
        } catch (\Throwable $rethrown) {
            // Rollback always throws $e again; the caller throws it after logging.
            unset($rethrown);
        }
        if (!$nested && $DB->is_transaction_started()) {
            // A transaction opened by a core call (add_moduleinfo()...) was left open by the failure, so ours could
            // not be rolled back on its own. Nothing of the caller is open, so roll everything back.
            $DB->force_transaction_rollback();
        }
    }

    /**
     * Log a failed deployment and trigger import_failed.
     *
     * @param content $content Content
     * @param deploy_options $options Deployment options
     * @param string $type Error log type
     * @param \Throwable $e Failure
     * @return void
     */
    private function report_deploy_failure(content $content, deploy_options $options, string $type, \Throwable $e): void {
        $details = [
            'contentid' => $content->get_id(),
            'categoryid' => $options->get_categoryid(),
            'importtype' => $options->get_type(),
            'format' => $options->get_format(),
            'exception' => get_class($e),
        ];
        if ($e instanceof moodle_exception) {
            $details['errorcode'] = $e->errorcode;
            if (!empty($e->debuginfo)) {
                $details['debuginfo'] = (string)$e->debuginfo;
            }
        }

        $catalogid = (int)$this->catalog->get('id');
        $errorid = error_logger::log($catalogid ?: null, $type, $e->getMessage(), $details);

        try {
            $context = context_coursecat::instance($options->get_categoryid(), IGNORE_MISSING) ?: context_system::instance();
            import_failed::create_from_failure(
                $context,
                $catalogid,
                $content->get_id(),
                $options->get_categoryid(),
                $type,
                $errorid
            )->trigger();
        } catch (\Throwable $eventerror) {
            debugging('import_failed could not be triggered: ' . $eventerror->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Search the catalogue.
     *
     * Return every match (provider_result::from_items(), the host paginates) or one page
     * (provider_result::from_paginated_items()) if the API paginates.
     *
     * @param search_filter $filter Query, language, category, duration, page and page size
     * @return provider_result
     */
    abstract public function search(search_filter $filter): provider_result;

    /**
     * Contents by their ids in the connector.
     *
     * @param string[] $ids Content ids in the connector
     * @return content[]
     */
    abstract public function get_contents_by_ids(array $ids): array;

    /**
     * Filter options for the current search.
     *
     * For the duration, the number of contents of the search by duration in seconds, whatever the duration chosen
     * (search_filter::without_duration()), or null if the connector cannot filter by duration: the host draws the bars
     * (filter_set::from_raw_values()). search() keeps the contents that search_filter::matches_duration() accepts.
     *
     * @param search_filter $currentfilter Current filter
     * @return filter_set
     */
    abstract public function get_available_filters(search_filter $currentfilter): filter_set;
}
