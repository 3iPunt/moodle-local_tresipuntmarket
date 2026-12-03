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

namespace local_tresipuntmarket\output\panel;

use core_reportbuilder\system_report;
use moodle_url;

/**
 * Filters of the error log and the audit (Panel-Errores, Panel-Auditoria): a bar above the table, not the dropdown of
 * Report builder. They travel in the link, so a filtered list can be shared and reloaded, and reach the report as its
 * parameters: its pages, its order and its download keep them.
 *
 * The dates are days of the calendar of the user: "from" is the start of its day and "to" the start of the next one,
 * not included.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_filters {
    /** @var string Format of the date fields (HTML date input). */
    private const DATE_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})$/';

    /**
     * Start of a day of the link (YYYY-MM-DD) in the time zone of the user.
     *
     * @param string $name Parameter
     * @param bool $end Start of the next day, for a "to" date
     * @return int Unix time, 0 if the parameter is missing or not a date
     */
    public static function read_date(string $name, bool $end = false): int {
        $value = optional_param($name, '', PARAM_RAW_TRIMMED);
        if (!preg_match(self::DATE_PATTERN, $value, $parts) || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
            return 0;
        }
        return make_timestamp((int)$parts[1], (int)$parts[2], (int)$parts[3] + ($end ? 1 : 0));
    }

    /**
     * Value of a date field.
     *
     * @param int $time Unix time
     * @param bool $end The time is the start of the day after (a "to" date)
     * @return string YYYY-MM-DD, empty without a time
     */
    public static function date_value(int $time, bool $end = false): string {
        if (!$time) {
            return '';
        }
        return userdate($end ? $time - 1 : $time, '%Y-%m-%d', 99, false, false);
    }

    /**
     * A select field.
     *
     * @param string $name Parameter
     * @param string $label Label
     * @param string $all Option for no filter
     * @param array $options Labels keyed by value
     * @param string $current Value chosen
     * @return array
     */
    public static function select(string $name, string $label, string $all, array $options, string $current): array {
        $items = [['value' => '', 'label' => $all, 'selected' => $current === '']];
        foreach ($options as $value => $text) {
            $items[] = ['value' => (string)$value, 'label' => $text, 'selected' => (string)$value === $current];
        }
        return ['name' => $name, 'id' => 'tpm-filter-' . $name, 'label' => $label, 'isselect' => true, 'options' => $items];
    }

    /**
     * A date field.
     *
     * @param string $name Parameter
     * @param string $label Label
     * @param string $value YYYY-MM-DD or empty
     * @return array
     */
    public static function date(string $name, string $label, string $value): array {
        return ['name' => $name, 'id' => 'tpm-filter-' . $name, 'label' => $label, 'isdate' => true, 'value' => $value,
            'max' => userdate(time(), '%Y-%m-%d', 99, false, false), 'isnarrow' => true];
    }

    /**
     * A text field.
     *
     * @param string $name Parameter
     * @param string $label Label
     * @param string $value Text
     * @param string $placeholder Placeholder
     * @return array
     */
    public static function text(string $name, string $label, string $value, string $placeholder): array {
        return ['name' => $name, 'id' => 'tpm-filter-' . $name, 'label' => $label, 'istext' => true, 'value' => $value,
            'placeholder' => $placeholder];
    }

    /**
     * Date of a row as the canvas writes it: "Today, 09:58", "Yesterday, 11:15" or the date and time. The download
     * (reportbuilder/download.php) keeps the full date: a file is read later, when "today" is another day.
     *
     * @param int $time Unix time
     * @return string
     */
    public static function format_time(int $time): string {
        global $PAGE;
        $full = userdate($time, get_string('strftimedatetimeshort', 'core_langconfig'));
        if (!$time || ($PAGE->has_set_url() && str_ends_with($PAGE->url->get_path(false), '/reportbuilder/download.php'))) {
            return $time ? $full : '';
        }
        // Midnights of the user, not "24 hours ago": its time zone and the days of 23 or 25 hours.
        $today = usergetmidnight(time());
        $day = usergetmidnight($time);
        $hour = userdate($time, get_string('strftimetime', 'core_langconfig'));
        if ($day === $today) {
            return get_string('panel_time_today', 'local_tresipuntmarket', $hour);
        }
        if ($day === usergetmidnight($today - 1)) {
            return get_string('panel_time_yesterday', 'local_tresipuntmarket', $hour);
        }
        return $full;
    }

    /**
     * Link to download the report as CSV, with the filters it shows.
     *
     * @param system_report $report Report
     * @param array $parameters Its parameters
     * @return string
     */
    public static function download_url(system_report $report, array $parameters): string {
        return (new moodle_url('/reportbuilder/download.php', [
            'id' => $report->get_report_persistent()->get('id'),
            'download' => 'csv',
            'parameters' => json_encode($parameters),
        ]))->out(false);
    }

    /**
     * Context of the bar.
     *
     * @param string $tab Tab of the panel
     * @param string $label Name of the form for screen readers
     * @param array[] $fields Fields
     * @param bool $active Some filter is applied
     * @return array
     */
    public static function export(string $tab, string $label, array $fields, bool $active): array {
        $url = new moodle_url('/local/tresipuntmarket/panel/index.php');
        return [
            'actionurl' => $url->out(false),
            'tab' => $tab,
            'label' => $label,
            'fields' => $fields,
            'active' => $active,
            'reseturl' => (new moodle_url($url, ['tab' => $tab]))->out(false),
        ];
    }
}
