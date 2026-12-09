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
use local_tresipuntmarket\reportbuilder\local\entities\audit_log;
use moodle_url;

/**
 * Audit tab: who did what, from the standard log (Panel-Auditoria), with the filters of the canvas and the download.
 *
 * The audit is the standard log of Moodle, not a table of the plugin: it is not emptied from here, so nobody erases
 * what they did. Moodle deletes it after the days of "Keep logs for" (logstore_standard), and the tab links there.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit implements named_templatable, renderable {
    /** @var system_report Report, with the filters as parameters. */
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
     * Filters of the link: catalogid, clientid (a client site of the provider, from the link of its page), user (part
     * of the name), event (class), from and to.
     *
     * @return array
     */
    public static function get_filters(): array {
        $event = optional_param('event', '', PARAM_RAW_TRIMMED);
        return [
            'catalogid' => max(0, optional_param('catalogid', 0, PARAM_INT)),
            'clientid' => max(0, optional_param('clientid', 0, PARAM_INT)),
            'user' => \core_text::substr(trim(optional_param('user', '', PARAM_NOTAGS)), 0, 100),
            'event' => array_key_exists($event, audit_log::get_event_options()) ? $event : '',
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
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/panel_audit';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_tresipuntmarket';
        $logstores = explode(',', (string)get_config('tool_log', 'enabled_stores'));
        $lifetime = (int)get_config('logstore_standard', 'loglifetime');
        $filters = $this->filters;

        $catalogs = [];
        foreach (catalog_source::get_all() as $catalog) {
            $catalogs[$catalog->get('id')] = format_string($catalog->get('name'));
        }
        $events = audit_log::get_event_options();
        \core_collator::asort($events);
        $fields = [
            report_filters::select(
                'catalogid',
                get_string('panel_report_catalog', $component),
                get_string('panel_filters_allcatalogs', $component),
                $catalogs,
                $filters['catalogid'] ? (string)$filters['catalogid'] : ''
            ),
            report_filters::text(
                'user',
                get_string('user'),
                $filters['user'],
                get_string('panel_filters_user_placeholder', $component)
            ),
            report_filters::select(
                'event',
                get_string('panel_report_action', $component),
                get_string('panel_filters_allactions', $component),
                $events,
                $filters['event']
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
        $active = (bool)self::get_report_parameters($filters);

        return [
            'report' => $this->report->output(),
            'months' => audit_log::WINDOW_MONTHS,
            'nologstore' => !in_array('logstore_standard', $logstores, true),
            'retention' => $lifetime > 0 ? get_string('panel_audit_retention', $component, $lifetime) :
                get_string('panel_audit_retention_keep', $component),
            'retentionurl' => (new moodle_url('/admin/settings.php', ['section' => 'logsettingstandard']))->out(false),
            'canretention' => has_capability('moodle/site:config', \context_system::instance()),
            'filters' => report_filters::export('audit', get_string('panel_audit_filter', $component), $fields, $active),
            'downloadurl' => report_filters::download_url($this->report, self::get_report_parameters($filters)),
        ];
    }
}
