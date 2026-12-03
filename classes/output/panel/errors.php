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

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use core_reportbuilder\system_report;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\reportbuilder\local\entities\errorlog;
use moodle_url;

/**
 * Error log tab: how many and of which type, and the report (Panel-Errores).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class errors implements named_templatable, renderable {
    /** @var system_report Report of the errors, with the filters as parameters. */
    private system_report $report;

    /** @var array Filters applied (get_filters). */
    private array $filters;

    /**
     * Constructor.
     *
     * @param system_report $report Report, built with get_report_parameters()
     * @param array $filters Filters applied
     */
    public function __construct(system_report $report, array $filters) {
        $this->report = $report;
        $this->filters = $filters;
    }

    /**
     * Filters of the link: catalogid (-1 for the errors of no catalogue), type, from and to.
     *
     * @return array
     */
    public static function get_filters(): array {
        $type = optional_param('type', '', PARAM_ALPHA);
        return [
            'catalogid' => max(-1, optional_param('catalogid', 0, PARAM_INT)),
            'type' => in_array($type, error_logger::TYPES, true) ? $type : '',
            'from' => report_filters::read_date('from'),
            'to' => report_filters::read_date('to', true),
        ];
    }

    /**
     * Parameters of the report: the filters applied.
     *
     * @param array $filters Filters
     * @return array
     */
    public static function get_report_parameters(array $filters): array {
        return array_filter($filters);
    }

    /**
     * Parameters of the link that keep the filters.
     *
     * @param array $filters Filters
     * @return array
     */
    public static function get_url_parameters(array $filters): array {
        return array_filter([
            'catalogid' => $filters['catalogid'] ?: null,
            'type' => $filters['type'] ?: null,
            'from' => report_filters::date_value((int)$filters['from']) ?: null,
            'to' => report_filters::date_value((int)$filters['to'], true) ?: null,
        ]);
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/panel_errors';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $component = 'local_tresipuntmarket';
        $bytype = catalog_source::count_errors_by_type();
        $labels = errorlog::get_type_options();
        $types = [];
        foreach ($bytype as $type => $count) {
            $types[] = [
                'type' => clean_param($type, PARAM_ALPHA),
                'label' => get_string(
                    'panel_errors_bytype',
                    $component,
                    (object)['count' => $count, 'type' => $labels[$type] ?? s($type)]
                ),
            ];
        }
        $total = array_sum($bytype);
        $days = error_logger::get_retention_days();
        $a = (object)[
            'total' => $total,
            'recent' => array_sum(catalog_source::count_errors_by_catalog(time() - DAYSECS)),
            'days' => $days,
        ];

        $catalogs = [];
        foreach (catalog_source::get_all() as $catalog) {
            $catalogs[$catalog->get('id')] = format_string($catalog->get('name'));
        }
        if ($DB->record_exists_select(error_logger::TABLE, 'catalogid IS NULL')) {
            $catalogs[-1] = get_string('panel_report_nocatalog', $component);
        }
        $filters = $this->filters;
        $active = (bool)self::get_report_parameters($filters);
        [$where, $params] = error_logger::get_filter_sql($filters);
        $shown = $active ? $DB->count_records_select(error_logger::TABLE, $where, $params) : $total;
        $fields = [
            report_filters::select(
                'catalogid',
                get_string('panel_report_catalog', $component),
                get_string('panel_filters_allcatalogs', $component),
                $catalogs,
                $filters['catalogid'] ? (string)$filters['catalogid'] : ''
            ),
            report_filters::select(
                'type',
                get_string('panel_report_type', $component),
                get_string('panel_filters_alltypes', $component),
                $labels,
                $filters['type']
            ),
            report_filters::date(
                'from',
                get_string('panel_filters_from', $component),
                report_filters::date_value((int)$filters['from'])
            ),
            report_filters::date(
                'to',
                get_string('panel_filters_to', $component),
                report_filters::date_value((int)$filters['to'], true)
            ),
        ];
        $clearurl = new moodle_url(
            '/local/tresipuntmarket/panel/index.php',
            ['tab' => 'errors', 'action' => 'clearerrors'] + self::get_url_parameters($filters)
        );

        return [
            'summary' => get_string('panel_errors_summary', $component, $a),
            'retention' => get_string('panel_errors_retention', $component, $days),
            'retentionurl' => (new moodle_url(
                '/local/tresipuntmarket/panel/index.php',
                ['tab' => 'settings'],
                'admin-errorretention'
            ))->out(false),
            'types' => $types,
            'hastypes' => !empty($types),
            'filters' => report_filters::export('errors', get_string('panel_errors_filter', $component), $fields, $active),
            'downloadurl' => report_filters::download_url($this->report, self::get_report_parameters($filters)),
            'canclear' => $shown > 0,
            'clearurl' => $clearurl->out(false),
            'clearlabel' => $active ? get_string('panel_errors_clear_shown', $component, $shown) :
                get_string('panel_errors_clear', $component),
            'report' => $this->report->output(),
        ];
    }
}
