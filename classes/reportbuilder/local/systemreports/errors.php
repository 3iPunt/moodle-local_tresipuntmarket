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

namespace local_tresipuntmarket\reportbuilder\local\systemreports;

use context_system;
use core_reportbuilder\local\entities\user;
use core_reportbuilder\system_report;
use lang_string;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\reportbuilder\local\entities\catalog;
use local_tresipuntmarket\reportbuilder\local\entities\errorlog;
use stdClass;

/**
 * System report: error log, the recent errors highlighted and the technical detail folded (Panel-Errores).
 *
 * Parameters, the filters of the panel: "catalogid" (-1 for the errors of no catalogue; also the link "See errors" of
 * the Health tab), "type", and "from" and "to" (Unix times, "to" not included).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class errors extends system_report {
    /**
     * Initialise the report.
     */
    protected function initialise(): void {
        $errorlog = new errorlog();
        $alias = $errorlog->get_table_alias('local_tresipuntmarket_errorlog');
        $this->set_main_table('local_tresipuntmarket_errorlog', $alias);
        $this->add_entity($errorlog);
        $this->add_base_fields("{$alias}.id, {$alias}.timecreated");

        $catalog = new catalog();
        $catalogalias = $catalog->get_table_alias('local_tresipuntmarket_catalog');
        $this->add_entity($catalog->add_join(
            "LEFT JOIN {local_tresipuntmarket_catalog} {$catalogalias} ON {$catalogalias}.id = {$alias}.catalogid"
        ));

        $user = new user();
        $useralias = $user->get_table_alias('user');
        $this->add_entity($user->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$alias}.userid"));

        // The filters of the panel (report_filters) come as parameters, so the pages, the order and the download keep them.
        [$where, $params] = error_logger::get_filter_sql([
            'catalogid' => (int)$this->get_parameter('catalogid', 0, PARAM_INT),
            'type' => (string)$this->get_parameter('type', '', PARAM_ALPHA),
            'from' => (int)$this->get_parameter('from', 0, PARAM_INT),
            'to' => (int)$this->get_parameter('to', 0, PARAM_INT),
        ], $alias);
        if ($where !== '1 = 1') {
            $this->add_base_condition_sql($where, $params);
        }

        $this->add_columns_from_entities([
            'errorlog:timecreated',
            'catalog:name',
            'errorlog:type',
            'errorlog:message',
            'errorlog:details',
            'user:fullname',
        ]);
        $this->get_column('user:fullname')->set_title(new lang_string('user'));
        $this->set_initial_sort_column('errorlog:timecreated', SORT_DESC);

        $this->set_downloadable(true, get_string('panel_errors_download', 'local_tresipuntmarket'));
    }

    /**
     * Recent errors (last 24 hours) are highlighted.
     *
     * @param stdClass $row Row
     * @return string
     */
    public function get_row_class(stdClass $row): string {
        return (int)$row->timecreated >= time() - DAYSECS ? 'tpm-panel-row-recent' : '';
    }

    /**
     * Who can see it.
     *
     * @return bool
     */
    protected function can_view(): bool {
        return has_capability('local/tresipuntmarket:managecatalogs', context_system::instance());
    }

    /**
     * Name of the report.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('panel_tab_errors', 'local_tresipuntmarket');
    }
}
