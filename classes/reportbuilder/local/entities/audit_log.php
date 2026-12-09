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

namespace local_tresipuntmarket\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use html_writer;
use lang_string;
use local_tresipuntmarket\output\panel\catalog_source;
use moodle_url;
use stdClass;

/**
 * Report builder entity: event of tresipuntmarket in the standard log (who did what).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit_log extends base {
    /** @var string Event of a change of a setting, logged by Moodle for every plugin. */
    public const EVENT_CONFIG = '\core\event\config_log_created';

    /** @var int Months of the site log the audit reads: the log is huge and has no index by component. */
    public const WINDOW_MONTHS = 12;

    /** @var string[] Events of tresipuntmarket, by short name. */
    public const EVENTS = [
        'catalog_created',
        'catalog_updated',
        'catalog_deleted',
        'catalog_connection_tested',
        'course_imported',
        'import_failed',
        'errorlog_cleared',
        'site_prepared',
        'site_repaired',
        'client_created',
        'client_updated',
        'client_scope_updated',
        'client_token_renewed',
        'client_suspended',
        'client_reactivated',
        'client_revoked',
        'client_registration_regenerated',
        'course_prepared',
        'course_offered',
        'course_withdrawn',
    ];

    /** @var string Table of the catalogues, as events of a catalogue name it. */
    private const CATALOG_TABLE = 'local_tresipuntmarket_catalog';

    /** @var string Table of the usage rows, named by the "course imported" event. */
    private const IMPORT_TABLE = 'local_tresipuntmarket_import';

    /** @var string Table of the client sites of the provider, named by their events. */
    private const CLIENT_TABLE = 'local_tresipuntmarket_client';

    /** @var string[] Names of the courses of the events of a course of the offer, read once per course. */
    private static array $coursenames = [];

    /** @var string[]|null Names of the catalogues, read once per report. */
    private static ?array $catalognames = null;

    /** @var bool[]|null State of the catalogue before each update, by log id; null if the update was the first. */
    private static ?array $enabledbefore = null;

    /**
     * Tables of the entity.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return ['logstore_standard_log'];
    }

    /**
     * Title of the entity.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('panel_report_event', 'local_tresipuntmarket');
    }

    /**
     * Initialise the entity.
     *
     * @return base
     */
    public function initialise(): base {
        foreach ($this->get_all_columns() as $column) {
            $this->add_column($column);
        }
        foreach ($this->get_all_filters() as $filter) {
            $this->add_filter($filter)->add_condition($filter);
        }
        return $this;
    }

    /**
     * Events the audit lists, with their name: those of tresipuntmarket that exist and the change of a setting.
     *
     * @return string[] Names keyed by event class
     */
    public static function get_event_options(): array {
        $options = [];
        foreach (self::EVENTS as $event) {
            $class = '\local_tresipuntmarket\event\\' . $event;
            if (class_exists($class)) {
                $options[$class] = $class::get_name();
            }
        }
        $options[self::EVENT_CONFIG] = get_string('panel_audit_settings', 'local_tresipuntmarket');
        return $options;
    }

    /**
     * SQL that keeps the events of the audit: those of the plugin and the changes of its settings.
     *
     * @param string $alias Alias of the log table
     * @return array SQL and parameters
     */
    public static function get_condition_sql(string $alias): array {
        global $DB;
        $component = \core_reportbuilder\local\helpers\database::generate_param_name();
        $event = \core_reportbuilder\local\helpers\database::generate_param_name();
        $plugin = \core_reportbuilder\local\helpers\database::generate_param_name();
        $since = \core_reportbuilder\local\helpers\database::generate_param_name();
        $like = $DB->sql_like("{$alias}.other", ":{$plugin}");
        // The time window goes first: it is what the log has an index for, so the rest only reads those rows.
        return [
            "{$alias}.timecreated >= :{$since}
             AND ({$alias}.component = :{$component} OR ({$alias}.eventname = :{$event} AND {$like}))",
            [
                $since => self::get_window_start(),
                $component => 'local_tresipuntmarket',
                $event => self::EVENT_CONFIG,
                $plugin => '%local_tresipuntmarket%',
            ],
        ];
    }

    /**
     * SQL of the filters of the panel.
     *
     * The catalogue of an event is its object (events of a catalogue), the catalogue of its usage row (course
     * imported) or the one its data names (import failed).
     *
     * @param array $filters catalogid, clientid (a client site of the provider), user (part of the name), event (class),
     *     from and to (Unix times, "to" not included)
     * @param string $alias Alias of the log table
     * @return array SQL (empty if there are no filters) and its named parameters
     */
    public static function get_filter_sql(array $filters, string $alias): array {
        global $DB;
        [$pcattable, $pcat, $pimptable, $pcat2, $pfailed, $pcatlike, $puser, $pevent, $pfrom, $pto, $pcltable, $pclient] =
            \core_reportbuilder\local\helpers\database::generate_param_names(12);
        $where = [];
        $params = [];
        $catalogid = (int)($filters['catalogid'] ?? 0);
        if ($catalogid > 0) {
            $like = $DB->sql_like("{$alias}.other", ":{$pcatlike}");
            $where[] = "(({$alias}.objecttable = :{$pcattable} AND {$alias}.objectid = :{$pcat})
                OR ({$alias}.objecttable = :{$pimptable} AND {$alias}.objectid IN
                    (SELECT tpmi.id FROM {" . self::IMPORT_TABLE . "} tpmi WHERE tpmi.catalogid = :{$pcat2}))
                OR ({$alias}.eventname = :{$pfailed} AND {$like}))";
            $params += [
                $pcattable => self::CATALOG_TABLE,
                $pcat => $catalogid,
                $pimptable => self::IMPORT_TABLE,
                $pcat2 => $catalogid,
                $pfailed => '\\local_tresipuntmarket\\event\\import_failed',
                // The site log keeps "other" as JSON, and import_failed writes catalogid first: the comma closes it.
                $pcatlike => '%"catalogid":' . $catalogid . ',%',
            ];
        }
        // A client by its object: its name in the events stays the same after it is deleted.
        $clientid = (int)($filters['clientid'] ?? 0);
        if ($clientid > 0) {
            $where[] = "({$alias}.objecttable = :{$pcltable} AND {$alias}.objectid = :{$pclient})";
            $params += [$pcltable => self::CLIENT_TABLE, $pclient => $clientid];
        }
        $user = trim((string)($filters['user'] ?? ''));
        if ($user !== '') {
            $fullname = $DB->sql_fullname('tpmu.firstname', 'tpmu.lastname');
            $like = $DB->sql_like($fullname, ":{$puser}", false, false);
            $where[] = "{$alias}.userid IN (SELECT tpmu.id FROM {user} tpmu WHERE {$like})";
            $params[$puser] = '%' . $DB->sql_like_escape($user) . '%';
        }
        $event = (string)($filters['event'] ?? '');
        if ($event !== '' && array_key_exists($event, self::get_event_options())) {
            $where[] = "{$alias}.eventname = :{$pevent}";
            $params[$pevent] = $event;
        }
        if (!empty($filters['from'])) {
            $where[] = "{$alias}.timecreated >= :{$pfrom}";
            $params[$pfrom] = (int)$filters['from'];
        }
        if (!empty($filters['to'])) {
            $where[] = "{$alias}.timecreated < :{$pto}";
            $params[$pto] = (int)$filters['to'];
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Oldest time the audit reads from the site log (WINDOW_MONTHS), at the start of a day so it stays the same all
     * day and the database can reuse the query.
     *
     * @return int Unix time
     */
    public static function get_window_start(): int {
        return usergetmidnight(strtotime('-' . self::WINDOW_MONTHS . ' months'), 99);
    }

    /**
     * Columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $alias = $this->get_table_alias('logstore_standard_log');
        $component = 'local_tresipuntmarket';
        $columns = [];

        $columns[] = (new column('timecreated', new lang_string('panel_report_date', $component), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$alias}.timecreated")
            ->set_is_sortable(true)
            ->add_callback(static function (?int $time): string {
                return \local_tresipuntmarket\output\panel\report_filters::format_time((int)$time);
            });

        $columns[] = (new column('action', new lang_string('panel_report_action', $component), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_fields("{$alias}.eventname, {$alias}.other, {$alias}.id, {$alias}.objectid")
            ->set_is_sortable(true, ["{$alias}.eventname"])
            ->add_callback(static function (?string $eventname, stdClass $row): string {
                return html_writer::tag('strong', self::get_action_name(
                    (string)$eventname,
                    self::decode_other($row->other ?? null),
                    (int)($row->id ?? 0),
                    (int)($row->objectid ?? 0)
                ));
            });

        $columns[] = (new column('catalog', new lang_string('panel_report_catalog', $component), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_fields("{$alias}.eventname, {$alias}.objecttable, {$alias}.objectid, {$alias}.other, {$alias}.courseid")
            ->set_is_sortable(false)
            ->add_callback(static function ($value, stdClass $row): string {
                return self::get_catalog_name($row);
            });

        $columns[] = (new column('detail', new lang_string('panel_report_detail', $component), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_fields("{$alias}.eventname, {$alias}.courseid, {$alias}.other, {$alias}.id, {$alias}.objectid")
            ->set_is_sortable(false)
            ->add_callback([self::class, 'format_detail']);

        return $columns;
    }

    /**
     * Data of an event ("other" of the log), which the standard log stores as JSON.
     *
     * @param string|null $other Value of the column
     * @return array
     */
    public static function decode_other(?string $other): array {
        if ($other === null || $other === '') {
            return [];
        }
        $data = json_decode($other, true);
        return is_array($data) ? $data : [];
    }

    /**
     * Name of the catalogue of an event: the current one or, if it was deleted, the one the event kept.
     *
     * A change of settings, emptying the error log and preparing the site are about no catalogue. The events of the
     * provider name their object instead: the client site, by the name the event kept, or the course.
     *
     * @param stdClass $row Row with eventname, objecttable, objectid, other and courseid
     * @return string
     */
    private static function get_catalog_name(stdClass $row): string {
        global $DB;
        $eventname = (string)($row->eventname ?? '');
        $short = substr($eventname, strrpos($eventname, '\\') + 1);
        if ($eventname === self::EVENT_CONFIG || in_array($short, ['errorlog_cleared', 'site_prepared', 'site_repaired'], true)) {
            return '';
        }
        if (in_array($short, ['course_prepared', 'course_offered', 'course_withdrawn'], true)) {
            return self::get_course_name((int)($row->courseid ?? 0));
        }
        if (self::$catalognames === null) {
            self::$catalognames = $DB->get_records_menu(self::CATALOG_TABLE, null, '', 'id, name');
        }
        $other = self::decode_other($row->other ?? null);
        $catalogid = ($row->objecttable ?? '') === self::CATALOG_TABLE ? (int)$row->objectid : (int)($other['catalogid'] ?? 0);
        if ($catalogid && isset(self::$catalognames[$catalogid])) {
            return format_string(self::$catalognames[$catalogid]);
        }
        if (!empty($other['name']) && is_string($other['name'])) {
            return format_string($other['name']);
        }
        return $catalogid ? '#' . $catalogid : get_string('panel_report_nocatalog', 'local_tresipuntmarket');
    }

    /**
     * Name of a course of the offer, read once per course; its id if it was deleted.
     *
     * @param int $courseid Course
     * @return string
     */
    private static function get_course_name(int $courseid): string {
        global $DB;
        if (!$courseid) {
            return '';
        }
        if (!array_key_exists($courseid, self::$coursenames)) {
            $fullname = $DB->get_field('course', 'fullname', ['id' => $courseid]);
            self::$coursenames[$courseid] = $fullname === false ? '#' . $courseid :
                format_string($fullname, true, ['context' => \context_course::instance($courseid)]);
        }
        return self::$coursenames[$courseid];
    }

    /**
     * Name of the action of an event. Enabling and disabling a catalogue have their own.
     *
     * @param string $eventname Event class
     * @param array $other The "other" data of the event
     * @param int $logid Id of the event in the log
     * @param int $objectid Object of the event: the catalogue, for the events of a catalogue
     * @return string
     */
    public static function get_action_name(string $eventname, array $other, int $logid = 0, int $objectid = 0): string {
        if (str_ends_with($eventname, '\\catalog_updated')) {
            $enabled = self::get_enabled_change($other, $logid, $objectid);
            if ($enabled !== null) {
                $key = $enabled ? 'panel_audit_action_enabled' : 'panel_audit_action_disabled';
                return get_string($key, 'local_tresipuntmarket');
            }
        }
        $options = self::get_event_options();
        return $options[$eventname] ?? s($eventname);
    }

    /**
     * Whether a catalogue update only enabled or disabled the catalogue.
     *
     * The update says which fields changed (other[changed]) from the version of the event that records it. Older
     * updates only say the state after the change: if it differs from the state after the previous update of the
     * same catalogue, the update turned it on or off.
     *
     * @param array $other The "other" data of catalog_updated
     * @param int $logid Id of the event in the log
     * @param int $catalogid Catalogue
     * @return bool|null True if enabled, false if disabled, null for any other change
     */
    private static function get_enabled_change(array $other, int $logid, int $catalogid): ?bool {
        if (!array_key_exists('enabled', $other)) {
            return null;
        }
        $enabled = !empty($other['enabled']);
        $changed = self::get_changed_fields($other);
        if ($changed !== null) {
            return $changed === ['enabled'] ? $enabled : null;
        }
        $before = self::get_enabled_before($logid, $catalogid);
        return $before !== null && $before !== $enabled ? $enabled : null;
    }

    /**
     * State of a catalogue after the update logged before this one, read once per report for every catalogue.
     *
     * @param int $logid Id of the update in the log
     * @param int $catalogid Catalogue
     * @return bool|null Null if there was no previous update, or it did not say the state
     */
    private static function get_enabled_before(int $logid, int $catalogid): ?bool {
        global $DB;
        if (!$logid || !$catalogid) {
            return null;
        }
        if (self::$enabledbefore === null) {
            self::$enabledbefore = [];
            $last = [];
            // Within the window of the report: an update at its start shows no previous state, as if it were the first.
            $records = $DB->get_recordset_select(
                'logstore_standard_log',
                'timecreated >= :since AND component = :component AND eventname = :eventname',
                [
                    'since' => self::get_window_start(),
                    'component' => 'local_tresipuntmarket',
                    'eventname' => '\\local_tresipuntmarket\\event\\catalog_updated',
                ],
                'id',
                'id, objectid, other'
            );
            foreach ($records as $record) {
                $object = (int)$record->objectid;
                self::$enabledbefore[(int)$record->id] = $last[$object] ?? null;
                $data = self::decode_other($record->other);
                if (array_key_exists('enabled', $data)) {
                    $last[$object] = !empty($data['enabled']);
                }
            }
            $records->close();
        }
        return self::$enabledbefore[$logid] ?? null;
    }

    /**
     * Fields a catalogue update changed, if the event says so (other[changed]).
     *
     * @param array $other The "other" data of the event
     * @return string[]|null Field names; null for events that do not say it
     */
    private static function get_changed_fields(array $other): ?array {
        if (!isset($other['changed']) || !is_array($other['changed'])) {
            return null;
        }
        return array_values(array_filter($other['changed'], 'is_string'));
    }

    /**
     * A setting of the plugin in words: its label and its value as the settings page shows it.
     *
     * @param array $other The "other" data of config_log_created
     * @return string
     */
    private static function format_setting_change(array $other): string {
        $component = 'local_tresipuntmarket';
        $name = (string)($other['name'] ?? '');
        $plugin = (string)($other['plugin'] ?? '');
        $sm = get_string_manager();
        $label = $plugin === $component && $name !== '' && $sm->string_exists($name, $component) ?
            get_string($name, $component) : $name;
        // The label of the settings page ends with the unit, "(days)": here the unit goes with the value.
        $label = trim(preg_replace('/\s*\([^()]*\)$/u', '', $label));
        $old = (string)($other['oldvalue'] ?? '');
        $new = (string)($other['value'] ?? '');
        $oldtext = self::format_setting_value($name, $old);
        // Two numbers of days: the unit once, at the end ("from 60 to 90 days").
        if ($name === 'errorretention' && (int)$old > 0 && (int)$new > 0) {
            $oldtext = (string)(int)$old;
        }
        $a = (object)[
            'name' => s($label),
            'oldvalue' => s($oldtext),
            'value' => s(self::format_setting_value($name, $new)),
        ];
        return get_string($old === '' ? 'panel_audit_setting_set' : 'panel_audit_setting_changed', $component, $a);
    }

    /**
     * Value of a setting of the plugin as the settings page shows it.
     *
     * @param string $name Setting name
     * @param string $value Stored value
     * @return string
     */
    private static function format_setting_value(string $name, string $value): string {
        switch ($name) {
            case 'enablecompletiononimport':
            case 'enablegradecompletion':
            case 'share_enabled':
                return get_string($value ? 'yes' : 'no');
            case 'share_category':
                $category = (int)$value ? \core_course_category::get((int)$value, IGNORE_MISSING, true) : null;
                if ($category) {
                    return $category->get_formatted_name();
                }
                return (int)$value ? '#' . (int)$value : get_string('none');
            case 'errorretention':
                return (int)$value ? get_string('numdays', '', (int)$value) :
                    get_string('panel_audit_setting_keepall', 'local_tresipuntmarket');
            case 'import_formats':
                $sm = get_string_manager();
                $formats = array_filter(explode(',', $value));
                return implode(', ', array_map(static function (string $format) use ($sm): string {
                    return $sm->string_exists('pluginname', 'format_' . $format) ?
                        get_string('pluginname', 'format_' . $format) : $format;
                }, $formats));
            default:
                return shorten_text($value, 60);
        }
    }

    /**
     * What a catalogue update changed, in words, when the event says it.
     *
     * @param array $other The "other" data of catalog_updated
     * @return string
     */
    private static function format_catalog_update(array $other): string {
        $component = 'local_tresipuntmarket';
        $changed = self::get_changed_fields($other);
        // Without the list of changes there is nothing to say: the state alone is no change.
        if ($changed === null) {
            return '';
        }
        $state = array_key_exists('enabled', $other) ?
            get_string(!empty($other['enabled']) ? 'panel_audit_enabled' : 'panel_audit_disabled', $component) : '';
        $labels = [
            'name' => 'panel_form_name',
            'description' => 'panel_form_description',
            'descriptionformat' => 'panel_form_description',
            'showname' => 'panel_form_showname',
            'primarycolor' => 'panel_form_color',
            'logo' => 'panel_form_logo',
            'scope' => 'panel_form_scope',
            'tenantids' => 'panel_form_scope',
            'config' => 'panel_form_connection',
            'cachettl' => 'panel_form_cachettl',
            'secrets' => 'panel_audit_field_secrets',
            'ltitypeid' => 'panel_form_ltitool',
            'launchcontainer' => 'panel_form_launchcontainer',
        ];
        // The scope (tenants) only means something in Moodle Workplace.
        if (!catalog_source::is_workplace()) {
            unset($labels['scope'], $labels['tenantids']);
        }
        $names = [];
        foreach ($changed as $field) {
            if (isset($labels[$field])) {
                $names[$labels[$field]] = get_string($labels[$field], $component);
            }
        }
        $parts = [];
        if ($names) {
            $parts[] = get_string('panel_audit_changed', $component, implode(', ', $names));
        }
        if (in_array('enabled', $changed, true)) {
            $parts[] = $state;
        }
        return implode(' · ', $parts);
    }

    /**
     * What happened, in short: result of a test, course created, error or the setting changed.
     *
     * @param string|null $eventname Event class
     * @param stdClass $row Row with eventname, courseid and other
     * @return string
     */
    public static function format_detail(?string $eventname, stdClass $row): string {
        global $DB;
        $component = 'local_tresipuntmarket';
        $other = self::decode_other($row->other ?? null);
        $short = substr((string)$eventname, strrpos((string)$eventname, '\\') + 1);
        switch ($short) {
            case 'config_log_created':
                return self::format_setting_change($other);
            case 'catalog_created':
                return self::format_catalog_created($other, (int)($row->objectid ?? 0));
            case 'catalog_connection_tested':
                $ok = !empty($other['success']);
                $errorlogid = (int)($other['errorlogid'] ?? 0);
                $ms = self::get_test_time($other, $errorlogid);
                return self::pill($ok ? 'ok' : 'error', get_string(
                    $ok ? 'panel_audit_test_ok' : 'panel_audit_test_failed',
                    $component
                )) . ($ms !== null ? ' ' . get_string('panel_audit_ms', $component, $ms) : '') .
                    self::error_message($errorlogid);
            case 'course_imported':
                $courseid = (int)($row->courseid ?? 0);
                $link = '';
                $course = $courseid && $courseid !== SITEID ? $DB->get_record('course', ['id' => $courseid], 'id, fullname') : null;
                if ($course) {
                    $link = html_writer::link(
                        new moodle_url('/course/view.php', ['id' => $courseid]),
                        format_string($course->fullname)
                    );
                }
                return self::pill('ok', get_string('panel_audit_created', $component)) . ' ' . $link;
            case 'import_failed':
                return self::pill('error', get_string('panel_audit_failed', $component)) .
                    self::error_message((int)($other['errorlogid'] ?? 0));
            case 'errorlog_cleared':
                return get_string(
                    !empty($other['filtered']) ? 'panel_audit_cleared_filtered' : 'panel_audit_cleared',
                    $component,
                    (int)($other['count'] ?? 0)
                );
            case 'catalog_updated':
                $enabled = self::get_enabled_change($other, (int)($row->id ?? 0), (int)($row->objectid ?? 0));
                if ($enabled !== null) {
                    return get_string($enabled ? 'panel_audit_detail_enabled' : 'panel_audit_detail_disabled', $component);
                }
                return self::format_catalog_update($other);
            case 'site_prepared':
            case 'site_repaired':
                $steps = is_array($other['steps'] ?? null) ? array_count_values(array_map('strval', $other['steps'])) : [];
                return get_string('origin_audit_steps', $component, (object)[
                    'done' => $steps['done'] ?? 0,
                    'already' => $steps['already'] ?? 0,
                    'failed' => $steps['failed'] ?? 0,
                ]);
            case 'client_token_renewed':
                $days = (int)($other['gracedays'] ?? 0);
                return $days ? get_string('origin_audit_grace', $component, $days) :
                    get_string('origin_audit_grace_none', $component);
            case 'client_scope_updated':
                return ($other['scope'] ?? '') === 'selection' ?
                    get_string('origin_audit_scope_selection', $component, (int)($other['rules'] ?? 0)) :
                    get_string('origin_audit_scope_all', $component);
            case 'course_prepared':
                $labels = [];
                foreach ((array)($other['actions'] ?? []) as $action) {
                    if (is_string($action) && get_string_manager()->string_exists('origin_prepare_' . $action, $component)) {
                        $labels[] = get_string('origin_prepare_' . $action, $component);
                    }
                }
                return implode(' · ', $labels);
            default:
                return '';
        }
    }

    /**
     * A catalogue created: its provider and, in Moodle Workplace, who can use it.
     *
     * @param array $other The "other" data of catalog_created
     * @param int $catalogid Catalogue
     * @return string
     */
    private static function format_catalog_created(array $other, int $catalogid): string {
        $component = 'local_tresipuntmarket';
        $provider = (string)($other['provider'] ?? '');
        $sm = get_string_manager();
        $label = $provider !== '' && $sm->string_exists('pluginname', 'tresipuntmarket_' . $provider) ?
            get_string('pluginname', 'tresipuntmarket_' . $provider) : $provider;
        // The scope is today's: the event does not keep the one the catalogue had when it was created.
        if (catalog_source::is_workplace() && $catalogid) {
            try {
                $catalog = catalog_source::get($catalogid);
                return get_string('panel_audit_created_scope', $component, (object)[
                    'provider' => s($label),
                    'scope' => s(catalog_source::get_scope_text($catalog, catalog_source::get_tenants())),
                ]);
            } catch (\moodle_exception $e) {
                // Deleted since: the provider alone.
                unset($e);
            }
        }
        return get_string('panel_audit_created_detail', $component, s($label));
    }

    /**
     * Milliseconds a connection test took: from the event or, for a failed test, from its row in the error log.
     *
     * @param array $other The "other" data of catalog_connection_tested
     * @param int $errorlogid Row of the error log of a failed test, 0 if none
     * @return int|null
     */
    private static function get_test_time(array $other, int $errorlogid): ?int {
        global $DB;
        if (isset($other['elapsedms']) && is_numeric($other['elapsedms'])) {
            return (int)$other['elapsedms'];
        }
        if (!$errorlogid) {
            return null;
        }
        $details = $DB->get_field('local_tresipuntmarket_errorlog', 'details', ['id' => $errorlogid]);
        $data = $details ? json_decode((string)$details, true) : null;
        return is_array($data) && isset($data['elapsedms']) && is_numeric($data['elapsedms']) ? (int)$data['elapsedms'] : null;
    }

    /**
     * Message of a row of the error log, with a link to the log, if the row is still there.
     *
     * @param int $errorlogid Row of the error log, 0 if none
     * @return string
     */
    private static function error_message(int $errorlogid): string {
        global $DB;
        if (!$errorlogid) {
            return '';
        }
        $message = $DB->get_field('local_tresipuntmarket_errorlog', 'message', ['id' => $errorlogid]);
        if ($message === false) {
            return '';
        }
        $url = new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'errors']);
        return ' ' . s(shorten_text((string)$message, 160)) . ' ' .
            html_writer::link($url, get_string('panel_audit_seeerror', 'local_tresipuntmarket'));
    }

    /**
     * Small coloured label with a result.
     *
     * @param string $state ok or error
     * @param string $text Text
     * @return string
     */
    private static function pill(string $state, string $text): string {
        return html_writer::span($text, 'tpm-panel-pill tpm-panel-pill-' . ($state === 'ok' ? 'ok' : 'error'));
    }

    /**
     * Filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $alias = $this->get_table_alias('logstore_standard_log');
        $component = 'local_tresipuntmarket';
        $filters = [];
        $filters[] = (new filter(
            select::class,
            'action',
            new lang_string('panel_report_action', $component),
            $this->get_entity_name(),
            "{$alias}.eventname"
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback([self::class, 'get_event_options']);
        // Catalogue events name the catalogue; "course imported" names its usage row, which names the catalogue.
        $importalias = \core_reportbuilder\local\helpers\database::generate_alias();
        $filters[] = (new filter(
            select::class,
            'catalog',
            new lang_string('panel_report_catalog', $component),
            $this->get_entity_name(),
            "CASE WHEN {$alias}.objecttable = '" . self::CATALOG_TABLE . "' THEN {$alias}.objectid " .
            "ELSE COALESCE({$importalias}.catalogid, 0) END"
        ))
            ->add_joins($this->get_joins())
            ->add_join("LEFT JOIN {local_tresipuntmarket_import} {$importalias} ON {$alias}.objecttable = '" .
                self::IMPORT_TABLE . "' AND {$importalias}.id = {$alias}.objectid")
            ->set_options_callback(static function (): array {
                global $DB;
                return array_map('format_string', $DB->get_records_menu(self::CATALOG_TABLE, null, 'sortorder, name', 'id, name'));
            });
        $filters[] = (new filter(
            date::class,
            'timecreated',
            new lang_string('panel_report_date', $component),
            $this->get_entity_name(),
            "{$alias}.timecreated"
        ))
            ->add_joins($this->get_joins())
            ->set_limited_operators([date::DATE_ANY, date::DATE_RANGE, date::DATE_LAST, date::DATE_CURRENT]);
        return $filters;
    }
}
