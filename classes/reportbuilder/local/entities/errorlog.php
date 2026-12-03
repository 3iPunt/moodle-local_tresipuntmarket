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
use local_tresipuntmarket\local\log\error_logger;
use stdClass;

/**
 * Report builder entity: error of the log of tresipuntmarket.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class errorlog extends base {
    /** @var string[] Words that make a detail a secret: never shown, even if the log kept one by mistake. */
    private const SECRET_WORDS = ['key', 'token', 'secret', 'password', 'authorization', 'cookie'];

    /** @var string[] Detail names with a label of their own. */
    private const DETAIL_LABELS = [
        'http' => 'panel_errors_detail_http',
        'httpcode' => 'panel_errors_detail_http',
        'status' => 'panel_errors_detail_http',
        'code' => 'panel_errors_detail_http',
        'service' => 'panel_errors_detail_service',
        'url' => 'panel_errors_detail_service',
        'endpoint' => 'panel_errors_detail_service',
        'method' => 'panel_errors_detail_method',
        'step' => 'panel_errors_detail_step',
        'time' => 'panel_errors_detail_time',
        'timems' => 'panel_errors_detail_time',
        'elapsedms' => 'panel_errors_detail_time',
        'elapsed' => 'panel_errors_detail_time',
    ];

    /**
     * Tables of the entity.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return ['local_tresipuntmarket_errorlog'];
    }

    /**
     * Title of the entity.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('panel_report_error', 'local_tresipuntmarket');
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
     * Labels of the types.
     *
     * @return string[]
     */
    public static function get_type_options(): array {
        if (class_exists(error_logger::class)) {
            return error_logger::get_type_options();
        }
        return [];
    }

    /**
     * Columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $alias = $this->get_table_alias('local_tresipuntmarket_errorlog');
        $component = 'local_tresipuntmarket';
        $columns = [];

        $columns[] = (new column('timecreated', new lang_string('panel_report_date', $component), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$alias}.timecreated")
            ->set_is_sortable(true)
            ->add_callback(static function (?int $time, stdClass $row): string {
                if (!$time) {
                    return '';
                }
                $date = \local_tresipuntmarket\output\panel\report_filters::format_time($time);
                if ($time < time() - DAYSECS) {
                    return $date;
                }
                return $date . html_writer::tag('div', html_writer::span(
                    get_string('panel_errors_recent', 'local_tresipuntmarket'),
                    'tpm-panel-pill tpm-panel-pill-warning'
                ));
            });

        $columns[] = (new column('type', new lang_string('panel_report_type', $component), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.type")
            ->set_is_sortable(true)
            ->add_callback(static function (?string $type): string {
                $options = self::get_type_options();
                $label = $options[$type] ?? s((string)$type);
                return html_writer::span($label, 'tpm-panel-pill tpm-panel-type-' . clean_param((string)$type, PARAM_ALPHA));
            });

        $columns[] = (new column('message', new lang_string('panel_report_message', $component), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_LONGTEXT)
            ->add_field("{$alias}.message")
            ->set_is_sortable(false)
            ->add_callback(static function (?string $message): string {
                return s((string)$message);
            });

        $columns[] = (new column('details', new lang_string('panel_report_details', $component), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_LONGTEXT)
            ->add_field("{$alias}.details")
            ->add_field("{$alias}.id", 'errorid')
            ->set_is_sortable(false)
            ->add_callback([self::class, 'format_details']);

        return $columns;
    }

    /**
     * Technical details of an error, folded: HTTP code, service and time, never keys or tokens.
     *
     * @param string|null $details Details as JSON
     * @param stdClass $row Row of the report
     * @return string
     */
    public static function format_details(?string $details, stdClass $row): string {
        $component = 'local_tresipuntmarket';
        $data = $details ? json_decode($details, true) : [];
        $data = is_array($data) ? $data : [];
        // The method goes with the service it called: "GET https://...".
        foreach (['service', 'url', 'endpoint'] as $servicekey) {
            if (isset($data['method'], $data[$servicekey]) && is_scalar($data['method']) && is_scalar($data[$servicekey])) {
                $data[$servicekey] = strtoupper((string)$data['method']) . ' ' . $data[$servicekey];
                unset($data['method']);
                break;
            }
        }
        $items = '';
        foreach ($data as $name => $value) {
            $lower = strtolower((string)$name);
            foreach (self::SECRET_WORDS as $word) {
                if (str_contains($lower, $word)) {
                    continue 2;
                }
            }
            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $label = isset(self::DETAIL_LABELS[$lower]) ? get_string(self::DETAIL_LABELS[$lower], $component) : s((string)$name);
            if (in_array($lower, ['timems', 'elapsedms'], true) && is_numeric($value)) {
                $value = format_float($value / 1000, 1) . ' s';
            }
            $items .= html_writer::tag('dt', $label . ' ') . html_writer::tag('dd', s((string)$value) . ' ');
        }
        $items .= html_writer::tag('dt', get_string('panel_errors_detail_secrets', $component) . ' ') .
            html_writer::tag('dd', get_string('panel_errors_detail_secrets_none', $component));
        $summary = html_writer::tag('summary', get_string('panel_errors_detail', $component) . ' ');
        return html_writer::tag(
            'details',
            $summary . html_writer::tag('dl', $items, ['class' => 'tpm-panel-details-list']),
            ['class' => 'tpm-panel-details']
        );
    }

    /**
     * Filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $alias = $this->get_table_alias('local_tresipuntmarket_errorlog');
        $component = 'local_tresipuntmarket';
        $filters = [];
        $filters[] = (new filter(
            select::class,
            'type',
            new lang_string('panel_report_type', $component),
            $this->get_entity_name(),
            "{$alias}.type"
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback([self::class, 'get_type_options']);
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
