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

namespace local_tresipuntmarket\local\catalog;

use context;
use context_coursecat;
use context_system;
use core_component;
use local_tresipuntmarket\event\catalog_connection_tested;
use local_tresipuntmarket\event\catalog_created;
use local_tresipuntmarket\event\catalog_deleted;
use local_tresipuntmarket\event\catalog_updated;
use local_tresipuntmarket\local\connection_result;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\provider;
use local_tresipuntmarket\search\provider_cache;
use moodle_exception;
use stdClass;

/**
 * Catalogues: who can use them, where, and how they are created, changed, tested and deleted.
 *
 * Permissions:
 * - local/tresipuntmarket:managecatalogs (system) manages them in the panel and can use every catalogue, also the
 *   disabled ones (to check them before enabling them) and those of any tenant;
 * - local/tresipuntmarket:view lets search a catalogue and local/tresipuntmarket:manage lets import from it, both in
 *   the context get_context() gives: the system, or in Moodle Workplace the category of the tenant of the user when
 *   the catalogue is for some tenants only.
 *
 * Moodle Workplace is detected with class_exists('\tool_tenant\tenancy'): without it the scope is ignored and the
 * plugin works the same in Moodle LMS.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog_manager {
    /** @var string Subplugin type of the connectors. */
    public const PROVIDER_TYPE = 'tresipuntmarket';

    /** @var string Capability to manage the catalogues. */
    public const CAP_MANAGECATALOGS = 'local/tresipuntmarket:managecatalogs';

    /** @var string Capability to search a catalogue. */
    public const CAP_VIEW = 'local/tresipuntmarket:view';

    /** @var string Capability to import from a catalogue. */
    public const CAP_MANAGE = 'local/tresipuntmarket:manage';

    /** @var string[] Field types a connector can declare in get_config_definition(). */
    public const FIELD_TYPES = ['text', 'url', 'password', 'select', 'int'];

    /** @var string[] Logo file types: SVG is left out because it can carry scripts. */
    private const LOGO_TYPES = ['.png', '.jpg', '.jpeg', '.gif', '.webp'];

    /** @var int Largest logo, in bytes. */
    private const LOGO_MAX_BYTES = 512 * 1024;

    /**
     * A catalogue.
     *
     * @param int $id Catalogue id
     * @return catalog
     * @throws moodle_exception If it does not exist
     */
    public static function get(int $id): catalog {
        $catalog = $id > 0 ? catalog::get_record(['id' => $id]) : false;
        if (!$catalog) {
            throw new moodle_exception('catalognotfound', catalog::COMPONENT);
        }
        return $catalog;
    }

    /**
     * Every catalogue, for the panel.
     *
     * @return catalog[] Keyed by id, in display order
     */
    public static function get_all(): array {
        return self::index(catalog::get_records_select('', null, 'sortorder ASC, name ASC, id ASC'));
    }

    /**
     * Catalogues of a connector, in display order.
     *
     * @param string $provider Connector name
     * @return catalog[] Keyed by id
     */
    public static function get_by_provider(string $provider): array {
        return self::index(catalog::get_records_select(
            'provider = :provider',
            ['provider' => $provider],
            'sortorder ASC, name ASC, id ASC'
        ));
    }

    /**
     * Catalogues a user can search: enabled, with their connector installed, in their scope and with
     * local/tresipuntmarket:view.
     *
     * @param int|null $userid User id, the current user if null
     * @return catalog[] Keyed by id, in display order
     */
    public static function get_visible(?int $userid = null): array {
        $installed = core_component::get_plugin_list(self::PROVIDER_TYPE);
        $catalogs = self::get_all();
        // In Moodle Workplace the scope of each catalogue of some tenants reads its tenants: one query for all of them,
        // not one per catalogue. Those who manage the catalogues skip the scope (is_in_scope()), so they need none.
        if (self::is_tenancy_available() && !has_capability(self::CAP_MANAGECATALOGS, context_system::instance(), $userid)) {
            catalog::preload_tenant_ids(array_filter(
                $catalogs,
                static fn(catalog $catalog): bool => $catalog->get('enabled') && $catalog->get('scope') === catalog::SCOPE_TENANTS
            ));
        }
        $visible = [];
        foreach ($catalogs as $id => $catalog) {
            if (!isset($installed[$catalog->get('provider')])) {
                continue;
            }
            if (self::is_visible_to_user($catalog, $userid)) {
                $visible[$id] = $catalog;
            }
        }
        return $visible;
    }

    /**
     * Whether a user sees a catalogue in the market: enabled, in their scope and with local/tresipuntmarket:view.
     *
     * @param catalog $catalog Catalogue
     * @param int|null $userid User id, the current user if null
     * @return bool
     */
    public static function is_visible_to_user(catalog $catalog, ?int $userid = null): bool {
        return $catalog->get('enabled')
            && self::is_in_scope($catalog, $userid)
            && has_capability(self::CAP_VIEW, self::get_context($catalog, $userid), $userid);
    }

    /**
     * Check that a user can search a catalogue.
     *
     * Those who manage the catalogues can also use a disabled one, to check it before enabling it.
     *
     * @param catalog $catalog Catalogue
     * @param int|null $userid User id, the current user if null
     * @return void
     * @throws moodle_exception If the catalogue is disabled or not shared with the tenant of the user
     * @throws \required_capability_exception Without local/tresipuntmarket:view
     */
    public static function require_use(catalog $catalog, ?int $userid = null): void {
        $canmanage = has_capability(self::CAP_MANAGECATALOGS, context_system::instance(), $userid);
        if ((!$catalog->get('enabled') && !$canmanage) || !self::is_in_scope($catalog, $userid)) {
            // Tenants only exist in Moodle Workplace: in Moodle the catalogue can only be disabled.
            throw new moodle_exception(
                self::is_tenancy_available() ? 'catalognotavailable' : 'catalognotavailable_disabled',
                catalog::COMPONENT
            );
        }
        require_capability(self::CAP_VIEW, self::get_context($catalog, $userid), $userid);
    }

    /**
     * Check that a user can import from a catalogue: require_use() and local/tresipuntmarket:manage.
     *
     * Creating the courses also needs moodle/course:create in the destination category, which the deployment checks.
     *
     * @param catalog $catalog Catalogue
     * @param int|null $userid User id, the current user if null
     * @return void
     * @throws moodle_exception
     */
    public static function require_manage(catalog $catalog, ?int $userid = null): void {
        self::require_use($catalog, $userid);
        require_capability(self::CAP_MANAGE, self::get_context($catalog, $userid), $userid);
    }

    /**
     * Context where local/tresipuntmarket:view and :manage are checked for a catalogue.
     *
     * The system, except in Moodle Workplace for a catalogue of some tenants: then the category of the tenant of the
     * user, so the tenant administrator works with the permissions Workplace gives them there.
     *
     * @param catalog $catalog Catalogue
     * @param int|null $userid User id, the current user if null
     * @return context
     */
    public static function get_context(catalog $catalog, ?int $userid = null): context {
        $system = context_system::instance();
        if ($catalog->get('scope') !== catalog::SCOPE_TENANTS || !self::is_tenancy_available()) {
            return $system;
        }

        $tenantid = self::get_user_tenant_id($userid);
        $categoryid = $tenantid ? self::get_tenant_category_id($tenantid) : null;
        if ($categoryid) {
            $context = context_coursecat::instance($categoryid, IGNORE_MISSING);
            if ($context) {
                return $context;
            }
        }
        return $system;
    }

    /**
     * Context the usage of a content is counted in for a user: the courses that use it and they may hear about.
     *
     * It does not depend on the catalogue: in Moodle Workplace a course of another tenant is never theirs to see, also
     * from a catalogue shared with every tenant, so the usage stays in the category of their tenant. Who manages the
     * catalogues sees it all, as everybody does in Moodle LMS.
     *
     * @param int|null $userid User id, the current user if null
     * @return context|null Null when the user has no tenant category to count in: then no usage is shown
     */
    public static function get_usage_context(?int $userid = null): ?context {
        $system = context_system::instance();
        if (!self::is_tenancy_available() || has_capability(self::CAP_MANAGECATALOGS, $system, $userid)) {
            return $system;
        }
        $tenantid = self::get_user_tenant_id($userid);
        $categoryid = $tenantid ? self::get_tenant_category_id($tenantid) : null;
        $context = $categoryid ? context_coursecat::instance($categoryid, IGNORE_MISSING) : false;
        return $context ?: null;
    }

    /**
     * Whether a catalogue is shared with the tenant of a user.
     *
     * Always true in Moodle LMS, for catalogues of every tenant, and for those who manage the catalogues.
     *
     * @param catalog $catalog Catalogue
     * @param int|null $userid User id, the current user if null
     * @return bool
     */
    private static function is_in_scope(catalog $catalog, ?int $userid): bool {
        if ($catalog->get('scope') !== catalog::SCOPE_TENANTS || !self::is_tenancy_available()) {
            return true;
        }
        if (has_capability(self::CAP_MANAGECATALOGS, context_system::instance(), $userid)) {
            return true;
        }
        $tenantid = self::get_user_tenant_id($userid);
        return $tenantid !== null && in_array($tenantid, $catalog->get_tenant_ids(), true);
    }

    /**
     * Whether Moodle Workplace tenants exist in this site.
     *
     * @return bool
     */
    public static function is_tenancy_available(): bool {
        return class_exists('\tool_tenant\tenancy');
    }

    /**
     * Tenants a catalogue can be shared with.
     *
     * @return string[] Tenant names keyed by id; empty in Moodle LMS
     */
    public static function get_tenant_options(): array {
        if (!self::is_tenancy_available()) {
            return [];
        }
        $options = [];
        foreach (\tool_tenant\tenancy::get_tenants() as $tenant) {
            $options[(int)$tenant->id] = format_string($tenant->name, true, ['context' => context_system::instance()]);
        }
        return $options;
    }

    /**
     * Tenant of a user.
     *
     * @param int|null $userid User id, the current user if null
     * @return int|null Null in Moodle LMS or if it cannot be known
     */
    private static function get_user_tenant_id(?int $userid): ?int {
        if (!self::is_tenancy_available()) {
            return null;
        }
        try {
            $tenantid = (int)\tool_tenant\tenancy::get_tenant_id($userid);
        } catch (\Throwable $e) {
            debugging('The tenant of the user could not be read: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
        return $tenantid > 0 ? $tenantid : null;
    }

    /**
     * Course category of a tenant.
     *
     * @param int $tenantid Tenant id
     * @return int|null Null if the tenant has none
     */
    private static function get_tenant_category_id(int $tenantid): ?int {
        $tenants = \tool_tenant\tenancy::get_tenants();
        if (empty($tenants[$tenantid]->categoryid)) {
            return null;
        }
        return (int)$tenants[$tenantid]->categoryid;
    }

    /**
     * Class of a connector.
     *
     * @param string $provider Connector name (goodhabitz, moodle...)
     * @return string Class name, a subclass of \local_tresipuntmarket\provider
     * @throws moodle_exception If it is not installed or does not follow the contract
     */
    public static function get_provider_class(string $provider): string {
        $plugins = core_component::get_plugin_list(self::PROVIDER_TYPE);
        if ($provider === '' || !isset($plugins[$provider])) {
            throw new moodle_exception('invalidprovider', catalog::COMPONENT, '', s($provider));
        }
        $classname = '\\' . self::PROVIDER_TYPE . '_' . $provider . '\\' . $provider;
        if (!class_exists($classname) || !is_subclass_of($classname, provider::class)) {
            throw new moodle_exception('invalidproviderclass', catalog::COMPONENT, '', $classname);
        }
        return $classname;
    }

    /**
     * Installed connectors, with what the panel needs to create a catalogue of each one.
     *
     * @return array[] Keyed by connector name: name, component, label, logourl and iconurl (moodle_url), configdefinition,
     *                 multiplecatalogs, catalogcount and cancreate
     */
    public static function get_providers(): array {
        global $DB;

        $counts = $DB->get_records_sql_menu(
            'SELECT provider, COUNT(1) FROM {' . catalog::TABLE . '} GROUP BY provider'
        );

        $providers = [];
        foreach (array_keys(core_component::get_plugin_list(self::PROVIDER_TYPE)) as $name) {
            try {
                $classname = self::get_provider_class($name);
            } catch (moodle_exception $e) {
                debugging('Connector ' . $name . ' ignored: ' . $e->getMessage(), DEBUG_DEVELOPER);
                continue;
            }
            $component = self::PROVIDER_TYPE . '_' . $name;
            $multiple = (bool)$classname::supports_multiple_catalogs();
            $count = (int)($counts[$name] ?? 0);
            $providers[$name] = [
                'name' => $name,
                'component' => $component,
                'label' => get_string('pluginname', $component),
                'logourl' => $classname::get_default_logo_url(),
                'iconurl' => $classname::get_provider_icon_url(),
                'configdefinition' => self::get_config_definition($name),
                'multiplecatalogs' => $multiple,
                'catalogcount' => $count,
                'cancreate' => $multiple || $count === 0,
            ];
        }
        return $providers;
    }

    /**
     * Connection fields of a connector, checked against the contract.
     *
     * @param string $provider Connector name
     * @return array[] Fields keyed by name
     * @throws moodle_exception If the connector is not installed
     */
    public static function get_config_definition(string $provider): array {
        $classname = self::get_provider_class($provider);
        $fields = [];
        foreach ($classname::get_config_definition() as $field) {
            if (empty($field['name']) || !in_array($field['type'] ?? '', self::FIELD_TYPES, true)) {
                debugging('Invalid connection field in ' . $provider . ': ' . json_encode($field), DEBUG_DEVELOPER);
                continue;
            }
            $fields[$field['name']] = $field + ['required' => false, 'default' => null, 'options' => []];
        }
        return $fields;
    }

    /**
     * Errors of the data of a catalogue form, keyed by field.
     *
     * Connection fields are keyed by their own name, so a form that names its elements after the config definition
     * can return this from its validation().
     *
     * @param stdClass $data Data as create() and update() take it
     * @param catalog|null $existing Catalogue being edited, null when creating
     * @return string[] Error messages keyed by field; empty if valid
     */
    public static function validate_data(stdClass $data, ?catalog $existing = null): array {
        $errors = [];

        $provider = $existing ? (string)$existing->get('provider') : trim((string)($data->provider ?? ''));
        $definition = [];
        try {
            $definition = self::get_config_definition($provider);
            if (!$existing) {
                $classname = self::get_provider_class($provider);
                if (!$classname::supports_multiple_catalogs() && self::get_by_provider($provider)) {
                    $errors['provider'] = get_string('catalogproviderunique', catalog::COMPONENT, s($provider));
                }
            }
        } catch (moodle_exception $e) {
            $errors['provider'] = $e->getMessage();
        }

        if (!$existing || property_exists($data, 'name')) {
            $name = trim((string)($data->name ?? ''));
            if ($name === '') {
                $errors['name'] = get_string('required');
            } else if (\core_text::strlen($name) > 255) {
                $errors['name'] = get_string('maximumchars', '', 255);
            }
        }

        $color = trim((string)($data->primarycolor ?? ''));
        if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $errors['primarycolor'] = get_string('invalidprimarycolor', catalog::COMPONENT);
        }

        $scope = $data->scope ?? ($existing ? $existing->get('scope') : catalog::SCOPE_ALL);
        if (!in_array($scope, [catalog::SCOPE_ALL, catalog::SCOPE_TENANTS], true)) {
            $errors['scope'] = get_string('invalidscope', catalog::COMPONENT);
        } else if ($scope === catalog::SCOPE_TENANTS) {
            if (!self::is_tenancy_available()) {
                $errors['scope'] = get_string('invalidscope', catalog::COMPONENT);
            } else {
                $tenantids = $data->tenantids ?? ($existing ? $existing->get_tenant_ids() : []);
                $valid = array_keys(self::get_tenant_options());
                $tenantids = array_map('intval', (array)$tenantids);
                if (!$tenantids || array_diff($tenantids, $valid)) {
                    $errors['tenantids'] = get_string('invalidtenants', catalog::COMPONENT);
                }
            }
        }

        if (!empty($data->ltitypeid) && !self::lti_type_exists((int)$data->ltitypeid)) {
            $errors['ltitypeid'] = get_string('ltitool_missing', catalog::COMPONENT, (int)$data->ltitypeid);
        }

        $config = (array)($data->config ?? ($existing ? $existing->get('config') : []));
        $secrets = (array)($data->secrets ?? []);
        $moved = $existing && $definition && isset($data->config) && self::changes_address($existing, (array)$data->config);
        foreach ($definition as $name => $field) {
            if ($field['type'] === 'password') {
                $value = trim((string)($secrets[$name] ?? ''));
                $kept = $existing && $existing->has_secret($name);
                if ($value === '' && $kept && $moved) {
                    $errors[$name] = get_string('catalogsecret_retype', catalog::COMPONENT);
                    continue;
                }
                $isset = $value !== '' || $kept;
            } else {
                $value = trim((string)($config[$name] ?? ''));
                $isset = $value !== '';
            }
            if (!$isset) {
                if (!empty($field['required'])) {
                    $errors[$name] = get_string('required');
                }
                continue;
            }
            if ($value !== '' && !self::is_valid_field_value($field, $value)) {
                $errors[$name] = get_string('invalidcatalogfield', catalog::COMPONENT);
            }
        }

        return $errors;
    }

    /**
     * Whether new connection values take a catalogue to another address: a url field with a value other than the
     * saved one. The saved secrets were given for the old address and do not go to the new one until they are typed
     * again: a mistaken URL must not take the key of the catalogue to another server.
     *
     * @param catalog $catalog Saved catalogue
     * @param array $config New connection values keyed by field; the fields left out keep their value
     * @return bool
     */
    public static function changes_address(catalog $catalog, array $config): bool {
        $saved = (array)$catalog->get('config');
        foreach (self::get_config_definition((string)$catalog->get('provider')) as $name => $field) {
            if ($field['type'] !== 'url' || !array_key_exists($name, $config)) {
                continue;
            }
            // A final slash or the case of the host do not make another address.
            $new = \core_text::strtolower(rtrim(trim((string)$config[$name]), '/'));
            if ($new !== \core_text::strtolower(rtrim(trim((string)($saved[$name] ?? '')), '/'))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a value fits the type of a connection field.
     *
     * @param array $field Field definition
     * @param string $value Value, trimmed
     * @return bool
     */
    private static function is_valid_field_value(array $field, string $value): bool {
        switch ($field['type']) {
            case 'url':
                return clean_param($value, PARAM_URL) === $value && preg_match('#^https?://#i', $value);
            case 'int':
                return preg_match('/^\d+$/', $value) === 1;
            case 'select':
                return array_key_exists($value, (array)$field['options']);
            default:
                return true;
        }
    }

    /**
     * Whether an LTI tool type exists.
     *
     * @param int $typeid lti_types.id
     * @return bool
     */
    private static function lti_type_exists(int $typeid): bool {
        global $DB;
        return $DB->record_exists('lti_types', ['id' => $typeid]);
    }

    /**
     * Create a catalogue.
     *
     * @param stdClass $data provider, name, description, descriptionformat, showname, primarycolor, cachettl, ltitypeid,
     *                       launchcontainer, scope, enabled, sortorder,
     *                       config (array), secrets (array), tenantids (int[]) and logo (draft item id), the last
     *                       ones optional
     * @return catalog
     * @throws moodle_exception If the data is not valid (see validate_data())
     */
    public static function create(stdClass $data): catalog {
        global $DB;

        self::require_valid($data, null);

        $transaction = $DB->start_delegated_transaction();
        $catalog = new catalog();
        $catalog->set('provider', trim((string)$data->provider));
        if (!isset($data->sortorder)) {
            $data->sortorder = (int)$DB->get_field_sql('SELECT MAX(sortorder) FROM {' . catalog::TABLE . '}') + 1;
        }
        self::apply_data($catalog, $data);
        $catalog->create();
        self::save_tenants($catalog, $data);
        if (!empty($data->logo)) {
            self::save_logo($catalog, (int)$data->logo);
        }
        $transaction->allow_commit();

        catalog_created::create_from_catalog($catalog)->trigger();
        return $catalog;
    }

    /**
     * Change a catalogue. The fields not set in $data keep their value; empty secrets keep theirs.
     *
     * @param catalog $catalog Catalogue
     * @param stdClass $data As create() takes it, without provider
     * @return catalog The same catalogue, saved
     * @throws moodle_exception If the data is not valid (see validate_data())
     */
    public static function update(catalog $catalog, stdClass $data): catalog {
        global $DB;

        self::require_valid($data, $catalog);

        $before = self::get_change_snapshot($catalog);
        $transaction = $DB->start_delegated_transaction();
        self::apply_data($catalog, $data);
        $catalog->update();
        self::save_tenants($catalog, $data);
        if (!empty($data->logo)) {
            self::save_logo($catalog, (int)$data->logo);
        }
        $transaction->allow_commit();

        $changed = array_keys(array_diff_assoc($before, self::get_change_snapshot($catalog)));
        // A secret typed in the form is a change, even though it is never compared or logged.
        foreach ((array)($data->secrets ?? []) as $value) {
            if (trim((string)$value) !== '') {
                $changed[] = 'secrets';
                break;
            }
        }
        catalog_updated::create_from_catalog($catalog, $changed)->trigger();
        return $catalog;
    }

    /**
     * Enable or disable a catalogue.
     *
     * @param catalog $catalog Catalogue
     * @param bool $enabled Whether it can be used
     * @return void
     */
    public static function set_enabled(catalog $catalog, bool $enabled): void {
        if ((bool)$catalog->get('enabled') === $enabled) {
            return;
        }
        $catalog->set('enabled', $enabled);
        $catalog->update();
        catalog_updated::create_from_catalog($catalog, ['enabled'])->trigger();
    }

    /**
     * What an update can change, as comparable strings, for the audit to say what changed.
     *
     * Secrets are left out on purpose: their stored value is encrypted and must never reach a log.
     *
     * @param catalog $catalog Catalogue
     * @return array Field => value
     */
    private static function get_change_snapshot(catalog $catalog): array {
        global $DB;

        $snapshot = [];
        $fields = ['name', 'description', 'descriptionformat', 'showname', 'primarycolor', 'cachettl', 'ltitypeid',
            'launchcontainer', 'scope', 'enabled'];
        foreach ($fields as $field) {
            $snapshot[$field] = (string)$catalog->get($field);
        }
        $config = $catalog->get('config');
        ksort($config);
        $snapshot['config'] = json_encode($config);
        $tenants = $catalog->get_tenant_ids();
        sort($tenants);
        $snapshot['tenants'] = implode(',', $tenants);
        $id = (int)$catalog->get('id');
        $snapshot['logo'] = $id > 0 ? (string)$DB->get_field_sql(
            "SELECT MAX(contenthash) FROM {files}
              WHERE component = :component AND filearea = :filearea AND itemid = :itemid AND filename <> '.'",
            ['component' => catalog::COMPONENT, 'filearea' => catalog::LOGO_FILEAREA, 'itemid' => $id]
        ) : '';
        return $snapshot;
    }

    /**
     * Delete a catalogue.
     *
     * The courses imported from it keep working; they just stop counting as its usage. Its errors stay in the log,
     * without catalogue, until the retention removes them. Its connector forgets what it keeps of it
     * (provider::on_catalog_deleted()), unless it was uninstalled.
     *
     * @param catalog $catalog Catalogue
     * @return void
     */
    public static function delete(catalog $catalog): void {
        global $DB;

        $id = (int)$catalog->get('id');
        $event = catalog_deleted::create_from_catalog($catalog);
        try {
            $providerclass = self::get_provider_class((string)$catalog->get('provider'));
        } catch (moodle_exception $e) {
            // The connector was uninstalled, and Moodle deleted its settings with it.
            $providerclass = null;
        }

        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('local_tresipuntmarket_cat_tenant', ['catalogid' => $id]);
        $DB->delete_records('local_tresipuntmarket_import', ['catalogid' => $id]);
        $DB->set_field(error_logger::TABLE, 'catalogid', null, ['catalogid' => $id]);
        get_file_storage()->delete_area_files(context_system::instance()->id, catalog::COMPONENT, catalog::LOGO_FILEAREA, $id);
        $catalog->delete();
        $transaction->allow_commit();
        $catalog->reset_logo_and_tenants();

        provider_cache::purge_catalog($id);
        provider_cache::forget_total($id);
        if ($providerclass !== null) {
            $providerclass::on_catalog_deleted($id);
        }
        $event->trigger();
    }

    /**
     * Number of courses imported from a catalogue, for the warning before deleting it.
     *
     * @param catalog $catalog Catalogue
     * @return int
     */
    public static function count_imports(catalog $catalog): int {
        global $DB;
        return $DB->count_records('local_tresipuntmarket_import', ['catalogid' => (int)$catalog->get('id')]);
    }

    /**
     * Test the connection of a catalogue.
     *
     * For a saved catalogue it stores only timelasttest and lasttestok (never other unsaved changes of the object),
     * logs a failure in the error log and triggers catalog_connection_tested. For an unsaved one (id 0, built from a
     * form to test before saving) it only returns the result.
     *
     * @param catalog $catalog Catalogue
     * @return connection_result
     */
    public static function test_connection(catalog $catalog): connection_result {
        global $DB;

        $start = microtime(true);
        try {
            $result = $catalog->get_provider_instance()->test_connection();
        } catch (\Throwable $e) {
            $result = connection_result::failure(
                get_string('connection_failed', catalog::COMPONENT, $e->getMessage()),
                ['exception' => get_class($e)]
            );
        }
        $result = $result->with_details(['elapsedms' => (int)round((microtime(true) - $start) * 1000)]);

        $id = (int)$catalog->get('id');
        if ($id <= 0) {
            return $result;
        }

        $now = time();
        $DB->update_record(catalog::TABLE, (object)[
            'id' => $id,
            'timelasttest' => $now,
            'lasttestok' => $result->is_ok() ? 1 : 0,
        ]);
        // Keep the object in step without marking the other properties as saved.
        $catalog->from_record((object)['timelasttest' => $now, 'lasttestok' => $result->is_ok() ? 1 : 0]);

        $errorid = 0;
        if (!$result->is_ok()) {
            $errorid = error_logger::log($id, error_logger::TYPE_CONNECTION, $result->get_message(), $result->get_details());
        }
        catalog_connection_tested::create_from_result($catalog, $result, $errorid)->trigger();

        return $result;
    }

    /**
     * Options of the logo file manager of the catalogue form.
     *
     * @return array
     */
    public static function get_logo_filemanager_options(): array {
        return [
            'subdirs' => 0,
            'maxfiles' => 1,
            'maxbytes' => self::LOGO_MAX_BYTES,
            'accepted_types' => self::LOGO_TYPES,
        ];
    }

    /**
     * Save the logo of the catalogue form (an empty file manager removes it).
     *
     * @param catalog $catalog Saved catalogue
     * @param int $draftitemid Draft item id of the file manager
     * @return void
     */
    public static function save_logo(catalog $catalog, int $draftitemid): void {
        $id = (int)$catalog->get('id');
        if ($id <= 0 || $draftitemid <= 0) {
            return;
        }
        file_save_draft_area_files(
            $draftitemid,
            context_system::instance()->id,
            catalog::COMPONENT,
            catalog::LOGO_FILEAREA,
            $id,
            self::get_logo_filemanager_options()
        );
        // The object may have read the previous logo: the new one shows at once.
        $catalog->reset_logo_and_tenants();
    }

    /**
     * Send a catalogue logo. local_tresipuntmarket_pluginfile() delegates to it after require_login().
     *
     * The URL is "<catalogue id>/<file time>/<file name>" (see catalog::get_logo_url()): the time changes with the
     * file, so it can be cached for long.
     *
     * @param array $args Path arguments after the file area
     * @param bool $forcedownload Whether to force the download
     * @param array $options Sending options
     * @return bool False if there is no such logo (otherwise the file is sent and the script ends)
     */
    public static function serve_logo(array $args, bool $forcedownload, array $options = []): bool {
        if (count($args) < 2) {
            return false;
        }
        $itemid = (int)array_shift($args);
        $filename = (string)array_pop($args);
        // What is left is the revision, which only makes the URL change with the file.

        $file = get_file_storage()->get_file(
            context_system::instance()->id,
            catalog::COMPONENT,
            catalog::LOGO_FILEAREA,
            $itemid,
            '/',
            $filename
        );
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, YEARSECS, 0, $forcedownload, $options + ['immutable' => true]);
        return true;
    }

    /**
     * Throw if the data of a catalogue is not valid.
     *
     * @param stdClass $data Data
     * @param catalog|null $existing Catalogue being edited
     * @return void
     * @throws moodle_exception
     */
    private static function require_valid(stdClass $data, ?catalog $existing): void {
        $errors = self::validate_data($data, $existing);
        if ($errors) {
            throw new moodle_exception('invalidcatalogdata', catalog::COMPONENT, '', implode(', ', array_keys($errors)));
        }
    }

    /**
     * Copy the form data to a catalogue, keeping only the connection fields of its connector.
     *
     * @param catalog $catalog Catalogue
     * @param stdClass $data Data
     * @return void
     */
    private static function apply_data(catalog $catalog, stdClass $data): void {
        foreach (['name', 'description'] as $field) {
            if (property_exists($data, $field)) {
                $value = $data->$field === null ? null : trim((string)$data->$field);
                $catalog->set($field, $field === 'description' && $value === '' ? null : $value);
            }
        }
        if (property_exists($data, 'primarycolor')) {
            $color = trim((string)$data->primarycolor);
            $catalog->set('primarycolor', $color === '' ? null : strtolower($color));
        }
        foreach (['ltitypeid', 'sortorder'] as $field) {
            if (isset($data->$field)) {
                $catalog->set($field, (int)$data->$field);
            }
        }
        if (isset($data->enabled)) {
            $catalog->set('enabled', (bool)$data->enabled);
        }
        if (isset($data->descriptionformat)) {
            $catalog->set('descriptionformat', (int)$data->descriptionformat);
        }
        if (isset($data->showname)) {
            $catalog->set('showname', (bool)$data->showname);
        }
        if (isset($data->cachettl)) {
            $catalog->set('cachettl', max(0, (int)$data->cachettl));
        }
        if (isset($data->launchcontainer)) {
            $launch = (int)$data->launchcontainer;
            $catalog->set('launchcontainer', in_array($launch, [catalog::LAUNCH_EMBED, catalog::LAUNCH_WINDOW], true) ?
                $launch : catalog::LAUNCH_DEFAULT);
        }
        if (isset($data->scope)) {
            $catalog->set('scope', self::is_tenancy_available() ? (string)$data->scope : catalog::SCOPE_ALL);
        }

        $definition = self::get_config_definition((string)$catalog->get('provider'));
        if (isset($data->config)) {
            $config = $catalog->get('config');
            foreach ($definition as $name => $field) {
                if ($field['type'] === 'password' || !array_key_exists($name, (array)$data->config)) {
                    continue;
                }
                $config[$name] = self::clean_field_value($field, ((array)$data->config)[$name]);
            }
            $catalog->set('config', $config);
        }
        if (isset($data->secrets)) {
            $secrets = [];
            foreach ($definition as $name => $field) {
                if ($field['type'] === 'password' && isset(((array)$data->secrets)[$name])) {
                    $secrets[$name] = trim((string)((array)$data->secrets)[$name]);
                }
            }
            $catalog->set('secrets', $secrets);
        }
    }

    /**
     * Clean a connection value by its field type.
     *
     * @param array $field Field definition
     * @param mixed $value Value
     * @return string|int|null
     */
    private static function clean_field_value(array $field, $value) {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }
        switch ($field['type']) {
            case 'int':
                return (int)$value;
            case 'url':
                return clean_param($value, PARAM_URL);
            case 'select':
                return (string)$value;
            default:
                return clean_param($value, PARAM_TEXT);
        }
    }

    /**
     * Save the tenants of a catalogue: those of $data with the tenants scope, none otherwise.
     *
     * @param catalog $catalog Saved catalogue
     * @param stdClass $data Data
     * @return void
     */
    private static function save_tenants(catalog $catalog, stdClass $data): void {
        global $DB;

        // The tenants the object read before may be old: compare with those saved, and read them again after saving.
        $catalog->reset_logo_and_tenants();
        $id = (int)$catalog->get('id');
        if ($catalog->get('scope') !== catalog::SCOPE_TENANTS) {
            $DB->delete_records('local_tresipuntmarket_cat_tenant', ['catalogid' => $id]);
            return;
        }
        if (!isset($data->tenantids)) {
            return;
        }

        $wanted = array_unique(array_map('intval', (array)$data->tenantids));
        $current = $catalog->get_tenant_ids();
        foreach (array_diff($current, $wanted) as $tenantid) {
            $DB->delete_records('local_tresipuntmarket_cat_tenant', ['catalogid' => $id, 'tenantid' => $tenantid]);
        }
        foreach (array_diff($wanted, $current) as $tenantid) {
            $DB->insert_record('local_tresipuntmarket_cat_tenant', (object)['catalogid' => $id, 'tenantid' => $tenantid]);
        }
        $catalog->reset_logo_and_tenants();
    }

    /**
     * Key a list of catalogues by id.
     *
     * @param catalog[] $catalogs Catalogues
     * @return catalog[]
     */
    private static function index(array $catalogs): array {
        $indexed = [];
        foreach ($catalogs as $catalog) {
            $indexed[(int)$catalog->get('id')] = $catalog;
        }
        return $indexed;
    }
}
