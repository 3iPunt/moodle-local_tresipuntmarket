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
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;
use stdClass;

/**
 * Report builder entity: catalogue of tresipuntmarket.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog extends base {
    /**
     * Tables of the entity.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return ['local_tresipuntmarket_catalog'];
    }

    /**
     * Title of the entity.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('panel_report_catalog', 'local_tresipuntmarket');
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
     * Columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $alias = $this->get_table_alias('local_tresipuntmarket_catalog');
        $columns = [];
        $columns[] = (new column(
            'name',
            new lang_string('panel_report_catalog', 'local_tresipuntmarket'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.name")
            ->set_is_sortable(true)
            ->add_callback(static function (?string $name, stdClass $row): string {
                return $name === null || $name === '' ? get_string('panel_report_nocatalog', 'local_tresipuntmarket') :
                    format_string($name);
            });
        $columns[] = (new column(
            'provider',
            new lang_string('panel_report_provider', 'local_tresipuntmarket'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.provider")
            ->set_is_sortable(true)
            ->add_callback(static function (?string $provider): string {
                if ($provider === null || $provider === '') {
                    return '';
                }
                $sm = get_string_manager();
                return $sm->string_exists('pluginname', 'tresipuntmarket_' . $provider) ?
                    get_string('pluginname', 'tresipuntmarket_' . $provider) : s($provider);
            });
        return $columns;
    }

    /**
     * Filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $alias = $this->get_table_alias('local_tresipuntmarket_catalog');
        $filters = [];
        $filters[] = (new filter(
            select::class,
            'catalog',
            new lang_string('panel_report_catalog', 'local_tresipuntmarket'),
            $this->get_entity_name(),
            "{$alias}.id"
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback(static function (): array {
                global $DB;
                // A tenant administrator only learns the names of the catalogues open to their tenant.
                if (!has_capability('local/tresipuntmarket:managecatalogs', \context_system::instance())) {
                    return array_map(
                        fn($catalog) => $catalog->get_formatted_name(),
                        \local_tresipuntmarket\local\catalog\catalog_manager::get_visible()
                    );
                }
                $options = [];
                foreach ($DB->get_records('local_tresipuntmarket_catalog', null, 'sortorder, name', 'id, name') as $record) {
                    $options[$record->id] = format_string($record->name);
                }
                return $options;
            });
        return $filters;
    }
}
