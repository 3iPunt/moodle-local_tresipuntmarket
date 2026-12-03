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

use context_system;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;
use moodle_url;
use stdClass;

/**
 * Data the panel reads about catalogues, providers, tenants and usage.
 *
 * The panel goes through this class to reach the catalogue API, so the pages, the checks and the
 * services share one reading of it.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog_source {
    /** @var string Table of the catalogues. */
    public const TABLE_CATALOG = 'local_tresipuntmarket_catalog';

    /** @var string Table of the imports (usage). */
    public const TABLE_IMPORT = 'local_tresipuntmarket_import';

    /** @var string Table of the error log. */
    public const TABLE_ERRORLOG = 'local_tresipuntmarket_errorlog';

    /** @var string[] Types of the error log, in the order the panel lists them. */
    public const ERROR_TYPES = ['connection', 'api', 'deploy', 'image', 'lti'];

    /** @var bool[] Memory of table_exists(), per table. */
    private static array $tables = [];

    /**
     * Whether the catalogue API and its tables are installed (they may not be during an upgrade).
     *
     * @return bool
     */
    public static function is_ready(): bool {
        return class_exists(catalog_manager::class) && self::table_exists(self::TABLE_CATALOG);
    }

    /**
     * Whether a table of the plugin exists.
     *
     * @param string $table Table name without prefix
     * @return bool
     */
    public static function table_exists(string $table): bool {
        global $DB;
        if (!array_key_exists($table, self::$tables)) {
            self::$tables[$table] = $DB->get_manager()->table_exists($table);
        }
        return self::$tables[$table];
    }

    /**
     * All the catalogues, in their order.
     *
     * @return catalog[]
     */
    public static function get_all(): array {
        if (!self::is_ready()) {
            return [];
        }
        $catalogs = [];
        foreach (catalog_manager::get_all() as $catalog) {
            $catalogs[(int)$catalog->get('id')] = $catalog;
        }
        return $catalogs;
    }

    /**
     * Catalogues the current user can use: active, in its scope and with the permissions.
     *
     * @return catalog[]
     */
    public static function get_visible(): array {
        if (!self::is_ready()) {
            return [];
        }
        $catalogs = [];
        foreach (catalog_manager::get_visible() as $catalog) {
            $catalogs[(int)$catalog->get('id')] = $catalog;
        }
        return $catalogs;
    }

    /**
     * One catalogue.
     *
     * @param int $id Catalogue id
     * @return catalog
     */
    public static function get(int $id): catalog {
        return catalog_manager::get($id);
    }

    /**
     * Creates or updates a catalogue from the data of its form (logo and tenants included).
     *
     * @param catalog|null $catalog Catalogue to update, null to create one
     * @param stdClass $data Data from catalog_form::get_catalog_data()
     * @return catalog
     */
    public static function save(?catalog $catalog, stdClass $data): catalog {
        return $catalog ? catalog_manager::update($catalog, $data) : catalog_manager::create($data);
    }

    /**
     * Turns a catalogue on or off.
     *
     * @param catalog $catalog Catalogue
     * @param bool $enabled On or off
     */
    public static function set_enabled(catalog $catalog, bool $enabled): void {
        catalog_manager::set_enabled($catalog, $enabled);
    }

    /**
     * Deletes a catalogue, its logo and its usage. The courses created from it stay as they are.
     *
     * @param catalog $catalog Catalogue
     */
    public static function delete(catalog $catalog): void {
        catalog_manager::delete($catalog);
    }

    /**
     * Number of courses imported from a catalogue.
     *
     * @param catalog $catalog Catalogue
     * @return int
     */
    public static function count_catalog_imports(catalog $catalog): int {
        return catalog_manager::count_imports($catalog);
    }

    /**
     * Installed providers, keyed by name.
     *
     * Each one has `name`, `label`, `logourl` (default logo of its catalogues) and `iconurl` (icon of the kind of
     * provider, which no catalogue replaces), as strings, `definition` (fields of its connection), `multiple`
     * (whether it admits more than one catalogue), `count` (its catalogues) and `cancreate`.
     *
     * @return stdClass[]
     */
    public static function get_providers(): array {
        if (!class_exists(catalog_manager::class)) {
            return [];
        }
        $providers = [];
        foreach (catalog_manager::get_providers() as $key => $info) {
            $info = (object)$info;
            $name = (string)($info->name ?? $key);
            $logo = $info->logourl ?? '';
            $icon = $info->iconurl ?? '';
            $providers[$name] = (object)[
                'name' => $name,
                'label' => (string)($info->label ?? $name),
                'logourl' => $logo instanceof moodle_url ? $logo->out(false) : (string)$logo,
                'iconurl' => $icon instanceof moodle_url ? $icon->out(false) : (string)$icon,
                'definition' => self::normalise_definition($info->configdefinition ?? []),
                'multiple' => (bool)($info->multiplecatalogs ?? true),
                'count' => (int)($info->catalogcount ?? 0),
                'cancreate' => (bool)($info->cancreate ?? true),
            ];
        }
        return $providers;
    }

    /**
     * Normalises the connection fields of a provider.
     *
     * @param array $definition Fields as get_config_definition() returns them
     * @return stdClass[] Each one with name, type, required, default, label, options and hideif
     */
    public static function normalise_definition(array $definition): array {
        $fields = [];
        foreach ($definition as $key => $field) {
            $field = (object)$field;
            $name = (string)($field->name ?? $key);
            $label = $field->label ?? $name;
            $fields[$name] = (object)[
                'name' => $name,
                'type' => (string)($field->type ?? 'text'),
                'required' => !empty($field->required),
                'default' => $field->default ?? '',
                'label' => (string)$label,
                'help' => isset($field->help) ? (string)$field->help : '',
                'options' => (array)($field->options ?? []),
                'hideif' => (array)($field->hideif ?? []),
            ];
        }
        return $fields;
    }

    /**
     * Account a catalogue connects to, to tell apart catalogues of the same provider: the host of its first URL.
     *
     * @param catalog $catalog Catalogue
     * @param stdClass|null $provider Provider of the catalogue, from get_providers()
     * @return string Host, or empty
     */
    public static function get_account(catalog $catalog, ?stdClass $provider): string {
        $config = (array)$catalog->get('config');
        foreach (($provider->definition ?? []) as $field) {
            if ($field->type === 'url' && !empty($config[$field->name])) {
                return (string)(parse_url((string)$config[$field->name], PHP_URL_HOST) ?: '');
            }
        }
        return '';
    }

    /**
     * Imports of each catalogue: total, last 30 days and the last one.
     *
     * @param int $since Count only imports from this time (0 = always)
     * @param int[]|null $categoryids Count only courses in these categories (tenant view), null = all
     * @return stdClass[] Keyed by catalogue id: total, recent, lasttime, lastcourseid, lastcoursename
     */
    public static function get_usage_by_catalog(int $since = 0, ?array $categoryids = null): array {
        global $DB;
        if (!self::table_exists(self::TABLE_IMPORT)) {
            return [];
        }
        [$where, $params] = self::usage_where($since, $categoryids);
        $sql = "SELECT i.catalogid, COUNT(i.id) AS total,
                       SUM(CASE WHEN i.timecreated >= :recent THEN 1 ELSE 0 END) AS recent,
                       MAX(i.timecreated) AS lasttime
                  FROM {" . self::TABLE_IMPORT . "} i
             LEFT JOIN {course} c ON c.id = i.courseid
                 WHERE {$where}
              GROUP BY i.catalogid";
        $usage = [];
        foreach ($DB->get_records_sql($sql, $params + ['recent' => time() - 30 * DAYSECS]) as $row) {
            $usage[(int)$row->catalogid] = (object)[
                'total' => (int)$row->total,
                'recent' => (int)$row->recent,
                'lasttime' => (int)$row->lasttime,
                'lastcourseid' => 0,
                'lastcoursename' => '',
            ];
        }
        if (!$usage) {
            return [];
        }

        // The course of the last import of every catalogue in one query, not one per catalogue: the imports made at
        // the last time of their catalogue (worked out with the same filters) whose course still exists. On a tie the
        // newest import wins, so the rows come newest first and the first one of each catalogue is kept.
        [$lastwhere, $lastparams] = self::usage_where($since, $categoryids, 'l');
        $sql = "SELECT i.id, i.catalogid, i.courseid, c.fullname
                  FROM {" . self::TABLE_IMPORT . "} i
                  JOIN {course} c ON c.id = i.courseid
                  JOIN (SELECT il.catalogid, MAX(il.timecreated) AS lasttime
                          FROM {" . self::TABLE_IMPORT . "} il
                     LEFT JOIN {course} cl ON cl.id = il.courseid
                         WHERE {$lastwhere}
                      GROUP BY il.catalogid) l ON l.catalogid = i.catalogid AND l.lasttime = i.timecreated
                 WHERE {$where}
              ORDER BY i.id DESC";
        foreach ($DB->get_records_sql($sql, $params + $lastparams) as $last) {
            $row = $usage[(int)$last->catalogid] ?? null;
            if ($row && !$row->lastcourseid) {
                $row->lastcourseid = (int)$last->courseid;
                $row->lastcoursename = format_string($last->fullname);
            }
        }
        return $usage;
    }

    /**
     * Most used contents: how many courses were created from each.
     *
     * @param int $limit How many
     * @param int $since Count only imports from this time (0 = always)
     * @param int[]|null $categoryids Count only courses in these categories (tenant view), null = all
     * @return stdClass[] catalogid, contentid, total and the name of its last course
     */
    public static function get_top_contents(int $limit, int $since = 0, ?array $categoryids = null): array {
        global $DB;
        if (!self::table_exists(self::TABLE_IMPORT)) {
            return [];
        }
        [$where, $params] = self::usage_where($since, $categoryids);
        $sql = "SELECT i.catalogid, i.contentid, COUNT(i.id) AS total, MAX(i.courseid) AS courseid
                  FROM {" . self::TABLE_IMPORT . "} i
             LEFT JOIN {course} c ON c.id = i.courseid
                 WHERE {$where}
              GROUP BY i.catalogid, i.contentid
              ORDER BY COUNT(i.id) DESC, MAX(i.timecreated) DESC";
        // Several contents per catalogue: a recordset, as the first column is not unique.
        $rows = [];
        $recordset = $DB->get_recordset_sql($sql, $params, 0, $limit);
        foreach ($recordset as $row) {
            $rows[] = $row;
        }
        $recordset->close();
        $courseids = array_filter(array_map(fn($row) => (int)$row->courseid, $rows));
        $names = $courseids ? $DB->get_records_list('course', 'id', $courseids, '', 'id, fullname') : [];
        foreach ($rows as $row) {
            $row->name = isset($names[$row->courseid]) ? format_string($names[$row->courseid]->fullname) : (string)$row->contentid;
            $row->total = (int)$row->total;
        }
        return $rows;
    }

    /**
     * Total of imports.
     *
     * @param int $since Count only imports from this time (0 = always)
     * @param int[]|null $categoryids Count only courses in these categories (tenant view), null = all
     * @return int
     */
    public static function count_imports(int $since = 0, ?array $categoryids = null): int {
        global $DB;
        if (!self::table_exists(self::TABLE_IMPORT)) {
            return 0;
        }
        [$where, $params] = self::usage_where($since, $categoryids);
        return (int)$DB->count_records_sql("SELECT COUNT(i.id)
                                              FROM {" . self::TABLE_IMPORT . "} i
                                         LEFT JOIN {course} c ON c.id = i.courseid
                                             WHERE {$where}", $params);
    }

    /**
     * WHERE of the usage queries (alias i for the imports and c for the course).
     *
     * @param int $since Only imports from this time (0 = always)
     * @param int[]|null $categoryids Only courses in these categories, null = all
     * @param string $suffix Added to the aliases (i{suffix}, c{suffix}) and to the parameters, so one query can use
     *                       the WHERE twice: Moodle does not allow a named parameter twice
     * @return array SQL and parameters
     */
    private static function usage_where(int $since, ?array $categoryids, string $suffix = ''): array {
        global $DB;
        $where = '1 = 1';
        $params = [];
        if ($since > 0) {
            $where .= " AND i{$suffix}.timecreated >= :since{$suffix}";
            $params['since' . $suffix] = $since;
        }
        if ($categoryids !== null) {
            if (!$categoryids) {
                return ['1 = 0', []];
            }
            [$insql, $inparams] = $DB->get_in_or_equal($categoryids, SQL_PARAMS_NAMED, 'cat' . $suffix);
            $where .= " AND c{$suffix}.category {$insql}";
            $params += $inparams;
        }
        return [$where, $params];
    }

    /**
     * Errors of the log from a time on, per catalogue (0 = without catalogue).
     *
     * @param int $since From this time
     * @return int[] Keyed by catalogue id
     */
    public static function count_errors_by_catalog(int $since): array {
        global $DB;
        if (!self::table_exists(self::TABLE_ERRORLOG)) {
            return [];
        }
        $sql = "SELECT COALESCE(catalogid, 0) AS catalogid, COUNT(id) AS total
                  FROM {" . self::TABLE_ERRORLOG . "}
                 WHERE timecreated >= :since
              GROUP BY COALESCE(catalogid, 0)";
        return array_map('intval', $DB->get_records_sql_menu($sql, ['since' => $since]));
    }

    /**
     * Errors of the log per type.
     *
     * @param int $since From this time (0 = all)
     * @return int[] Keyed by type
     */
    public static function count_errors_by_type(int $since = 0): array {
        global $DB;
        if (!self::table_exists(self::TABLE_ERRORLOG)) {
            return [];
        }
        $sql = "SELECT type, COUNT(id) AS total
                  FROM {" . self::TABLE_ERRORLOG . "}
                 WHERE timecreated >= :since
              GROUP BY type";
        return array_map('intval', $DB->get_records_sql_menu($sql, ['since' => $since]));
    }

    /**
     * Last error of a type for a catalogue, to explain a failed check.
     *
     * @param int $catalogid Catalogue id
     * @param string $type Error type
     * @return stdClass|null
     */
    public static function get_last_error(int $catalogid, string $type): ?stdClass {
        global $DB;
        if (!self::table_exists(self::TABLE_ERRORLOG)) {
            return null;
        }
        $records = $DB->get_records(
            self::TABLE_ERRORLOG,
            ['catalogid' => $catalogid, 'type' => $type],
            'timecreated DESC, id DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Whether Moodle Workplace (multi-tenancy) is installed.
     *
     * @return bool
     */
    public static function is_workplace(): bool {
        return catalog_manager::is_tenancy_available();
    }

    /**
     * Tenants of the site, for the scope of a catalogue.
     *
     * @return string[] Names keyed by tenant id
     */
    public static function get_tenants(): array {
        return catalog_manager::get_tenant_options();
    }

    /**
     * Tenant of the current user and the context of its category, for the tenant view of the panel.
     *
     * @return array|null [tenant id, tenant name, category context] or null outside Workplace or without category
     */
    public static function get_user_tenant(): ?array {
        if (!self::is_workplace()) {
            return null;
        }
        $tenantid = \tool_tenant\tenancy::get_tenant_id();
        $tenant = \tool_tenant\tenancy::get_tenants()[$tenantid] ?? null;
        if (!$tenant || empty($tenant->categoryid)) {
            return null;
        }
        $category = \core_course_category::get((int)$tenant->categoryid, IGNORE_MISSING, true);
        if (!$category) {
            return null;
        }
        $name = format_string($tenant->name, true, ['context' => context_system::instance()]);
        return [(int)$tenantid, $name, \context_coursecat::instance($category->id)];
    }

    /**
     * Ids of a category and all its subcategories, to filter the usage of a tenant.
     *
     * @param int $categoryid Category id
     * @return int[]
     */
    public static function get_category_tree(int $categoryid): array {
        global $DB;
        $path = $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        if ($path === false) {
            return [];
        }
        $like = $DB->sql_like('path', ':path');
        $ids = $DB->get_fieldset_select(
            'course_categories',
            'id',
            "id = :id OR {$like}",
            ['id' => $categoryid, 'path' => $path . '/%']
        );
        return array_map('intval', $ids);
    }

    /**
     * Scope of a catalogue, in words: all the tenants or their names.
     *
     * @param catalog $catalog Catalogue
     * @param string[] $tenants Names of the tenants, from get_tenants()
     * @return string
     */
    public static function get_scope_text(catalog $catalog, array $tenants): string {
        if ((string)$catalog->get('scope') !== catalog::SCOPE_TENANTS) {
            return get_string('panel_scope_all', 'local_tresipuntmarket');
        }
        $names = [];
        foreach ($catalog->get_tenant_ids() as $tenantid) {
            if (isset($tenants[$tenantid])) {
                $names[] = $tenants[$tenantid];
            }
        }
        return $names ? implode(', ', $names) : get_string('panel_scope_none', 'local_tresipuntmarket');
    }

    /**
     * LTI 1.3 tools of the site, for the tool of a catalogue.
     *
     * @return string[] Names keyed by tool type id
     */
    public static function get_lti_tools(): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $records = $DB->get_records_select(
            'lti_types',
            'ltiversion = :version AND course = :site',
            ['version' => LTI_VERSION_1P3, 'site' => SITEID],
            'name ASC',
            'id, name, state'
        );
        $tools = [];
        foreach ($records as $record) {
            $name = format_string($record->name, true, ['context' => context_system::instance()]);
            if ((int)$record->state !== LTI_TOOL_STATE_CONFIGURED) {
                $name = get_string('panel_form_ltitool_pending', 'local_tresipuntmarket', $name);
            }
            $tools[(int)$record->id] = $name;
        }
        return $tools;
    }

    /**
     * URL of the logo of a catalogue: the uploaded one or the one of its provider.
     *
     * @param catalog $catalog Catalogue
     * @return string
     */
    public static function get_logo_url(catalog $catalog): string {
        $url = $catalog->get_logo_url();
        return $url instanceof moodle_url ? $url->out(false) : (string)$url;
    }

    /**
     * Reads the uploaded logos of a list of catalogues with one query, before a loop shows them.
     *
     * @param catalog[] $catalogs Catalogues
     * @return void
     */
    public static function preload_logos(array $catalogs): void {
        catalog::preload_logos($catalogs);
    }

    /**
     * Reads with one query the tenants of the catalogues of a list that are for some tenants only, before a loop
     * writes their scope (get_scope_text()). Outside Moodle Workplace no catalogue has that scope: nothing is read.
     *
     * @param catalog[] $catalogs Catalogues
     * @return void
     */
    public static function preload_tenants(array $catalogs): void {
        catalog::preload_tenant_ids(array_filter(
            $catalogs,
            static fn(catalog $catalog): bool => (string)$catalog->get('scope') === catalog::SCOPE_TENANTS
        ));
    }

    /**
     * Options of the logo file manager: one image.
     *
     * @return array
     */
    public static function get_logo_options(): array {
        return catalog_manager::get_logo_filemanager_options();
    }
}
