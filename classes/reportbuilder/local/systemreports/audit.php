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
use local_tresipuntmarket\reportbuilder\local\entities\audit_log;

/**
 * System report: who did what in tresipuntmarket, from the standard log (Panel-Auditoria).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit extends system_report {
    /**
     * Initialise the report.
     */
    protected function initialise(): void {
        $log = new audit_log();
        $alias = $log->get_table_alias('logstore_standard_log');
        $this->set_main_table('logstore_standard_log', $alias);
        $this->add_entity($log);
        $this->add_base_fields("{$alias}.id");

        [$where, $params] = audit_log::get_condition_sql($alias);
        $this->add_base_condition_sql($where, $params);

        // The filters of the panel (report_filters) come as parameters, so the pages, the order and the download keep them.
        [$where, $params] = audit_log::get_filter_sql([
            'catalogid' => (int)$this->get_parameter('catalogid', 0, PARAM_INT),
            'clientid' => (int)$this->get_parameter('clientid', 0, PARAM_INT),
            'user' => (string)$this->get_parameter('user', '', PARAM_NOTAGS),
            'event' => (string)$this->get_parameter('event', '', PARAM_RAW),
            'from' => (int)$this->get_parameter('from', 0, PARAM_INT),
            'to' => (int)$this->get_parameter('to', 0, PARAM_INT),
        ], $alias);
        if ($where !== '') {
            $this->add_base_condition_sql($where, $params);
        }

        $user = new user();
        $useralias = $user->get_table_alias('user');
        $this->add_entity($user->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$alias}.userid"));

        $this->add_columns_from_entities([
            'audit_log:timecreated',
            'user:fullname',
            'audit_log:action',
            'audit_log:catalog',
            'audit_log:detail',
        ]);
        $this->get_column('user:fullname')->set_title(new lang_string('user'));
        $this->set_initial_sort_column('audit_log:timecreated', SORT_DESC);

        $this->set_downloadable(true, get_string('panel_audit_download', 'local_tresipuntmarket'));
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
        return get_string('panel_tab_audit', 'local_tresipuntmarket');
    }
}
