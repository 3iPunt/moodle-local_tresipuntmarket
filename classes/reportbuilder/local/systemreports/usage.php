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
use core_reportbuilder\local\entities\course;
use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\filter;
use core_reportbuilder\system_report;
use lang_string;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\output\panel\catalog_source;
use local_tresipuntmarket\reportbuilder\local\entities\catalog;
use local_tresipuntmarket\reportbuilder\local\entities\import;

/**
 * System report: last imports, with the course created, the catalogue and who did it (Panel-Uso).
 *
 * Parameters:
 * - "since": show only the imports from this time on (the period chosen in the Usage tab, its only period control);
 * - "tenantcategory": category of a tenant, to show only its courses. Only the panel administrator can choose it;
 *   anyone else always gets the category of their own tenant, because the parameters travel through the browser.
 *
 * In Moodle Workplace the panel administrator can also filter by tenant.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usage extends system_report {
    /**
     * Initialise the report.
     */
    protected function initialise(): void {
        global $DB;
        $import = new import();
        $importalias = $import->get_table_alias('local_tresipuntmarket_import');
        $this->set_main_table('local_tresipuntmarket_import', $importalias);
        $this->add_entity($import);
        $this->add_base_fields("{$importalias}.id");

        $catalog = new catalog();
        $catalogalias = $catalog->get_table_alias('local_tresipuntmarket_catalog');
        $this->add_entity($catalog->add_join(
            "LEFT JOIN {local_tresipuntmarket_catalog} {$catalogalias} ON {$catalogalias}.id = {$importalias}.catalogid"
        ));

        $course = new course();
        $coursealias = $course->get_table_alias('course');
        $this->add_entity($course->add_join("LEFT JOIN {course} {$coursealias} ON {$coursealias}.id = {$importalias}.courseid"));

        $user = new user();
        $useralias = $user->get_table_alias('user');
        $this->add_entity($user->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$importalias}.userid"));

        $tenantcategory = $this->get_tenant_category();
        if ($tenantcategory !== 0) {
            $categoryids = ($tenantcategory > 0 ? catalog_source::get_category_tree($tenantcategory) : []) ?: [0];
            [$insql, $params] = $DB->get_in_or_equal($categoryids, SQL_PARAMS_NAMED, database::generate_param_name());
            $this->add_base_condition_sql("{$coursealias}.category {$insql}", $params);
        }

        $since = (int)$this->get_parameter('since', 0, PARAM_INT);
        if ($since > 0) {
            $param = database::generate_param_name();
            $this->add_base_condition_sql("{$importalias}.timecreated >= :{$param}", [$param => $since]);
        }

        $this->add_columns_from_entities([
            'import:timecreated',
            'course:coursefullnamewithlink',
            'catalog:name',
            'user:fullnamewithlink',
        ]);
        $this->get_column('course:coursefullnamewithlink')
            ->set_title(new lang_string('panel_usage_course', 'local_tresipuntmarket'));
        $this->get_column('user:fullnamewithlink')
            ->set_title(new lang_string('panel_usage_who', 'local_tresipuntmarket'));
        $this->set_initial_sort_column('import:timecreated', SORT_DESC);

        $this->add_filters_from_entities(['catalog:catalog', 'user:fullname']);
        if (catalog_manager::is_tenancy_available() && $this->get_tenant_category() === 0) {
            $this->add_filter($this->get_tenant_filter($import->get_entity_name(), $importalias, $coursealias));
        }

        $this->set_downloadable(true, get_string('panel_usage_download', 'local_tresipuntmarket'));
    }

    /**
     * Who can see it: the panel administrator, or a tenant administrator for the courses of their tenant.
     *
     * @return bool
     */
    protected function can_view(): bool {
        if (has_capability('local/tresipuntmarket:managecatalogs', context_system::instance())) {
            return true;
        }
        $tenant = catalog_source::get_user_tenant();
        return $tenant !== null && has_capability('local/tresipuntmarket:view', $tenant[2]);
    }

    /**
     * Filter by tenant (Moodle Workplace): the tenant whose category holds the course created.
     *
     * @param string $entityname Entity the filter belongs to
     * @param string $importalias Alias of the imports table
     * @param string $coursealias Alias of the course table
     * @return filter
     */
    private function get_tenant_filter(string $entityname, string $importalias, string $coursealias): filter {
        global $DB;
        $category = database::generate_alias();
        $tenant = database::generate_alias();
        $tenantcategory = database::generate_alias();
        // The pattern is a column of the query, not a value: sql_like() only takes bound parameters (it warns of SQL
        // injection otherwise). Paths hold only digits and slashes, so a plain LIKE has nothing to escape or fold.
        $insidetenant = "{$category}.path LIKE " . $DB->sql_concat("{$tenantcategory}.path", "'/%'");
        $field = "(SELECT MIN({$tenant}.id)
                     FROM {tool_tenant} {$tenant}
                     JOIN {course_categories} {$tenantcategory} ON {$tenantcategory}.id = {$tenant}.categoryid
                    WHERE {$category}.id = {$tenantcategory}.id OR {$insidetenant})";
        return (new filter(
            select::class,
            'tenant',
            new lang_string('panel_usage_tenant', 'local_tresipuntmarket'),
            $entityname,
            $field
        ))
            ->add_join("LEFT JOIN {course} {$coursealias} ON {$coursealias}.id = {$importalias}.courseid")
            ->add_join("LEFT JOIN {course_categories} {$category} ON {$category}.id = {$coursealias}.category")
            ->set_options_callback(static fn(): array => catalog_manager::get_tenant_options());
    }

    /**
     * Category whose courses the report shows.
     *
     * The panel administrator sees every course, or those of the category asked for. Anyone else sees those of the
     * category of their own tenant, whatever the parameters say.
     *
     * @return int Category id; 0 for every course; -1 for none (the user has no tenant)
     */
    private function get_tenant_category(): int {
        if (has_capability('local/tresipuntmarket:managecatalogs', context_system::instance())) {
            return max(0, (int)$this->get_parameter('tenantcategory', 0, PARAM_INT));
        }
        $tenant = catalog_source::get_user_tenant();
        return $tenant ? (int)$tenant[2]->instanceid : -1;
    }

    /**
     * Name of the report.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('panel_usage_last', 'local_tresipuntmarket');
    }
}
