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

use coding_exception;
use context_system;
use core\encryption;
use core\persistent;
use lang_string;
use local_tresipuntmarket\provider;
use local_tresipuntmarket\search\provider_cache;
use moodle_exception;
use moodle_url;

/**
 * A catalogue: one configuration of an installed connector (provider).
 *
 * There can be several catalogues of the same connector, with other accounts or other hosts. Each one has its own
 * identity (name, logo and colour), its connection, its LTI tool and, in Moodle Workplace, its tenants.
 *
 * The connection is split in two columns: "config" (JSON, readable) and "secrets" (JSON encrypted with the site
 * key). Persistent custom getters and setters handle both:
 * - get('config') returns an array and set('config', array) stores it as JSON;
 * - set('secrets', array) encrypts and merges, keeping the previous value of an empty one, so a form can leave a
 *   password field empty without losing it; get('secrets') returns the encrypted text, never the plain one.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog extends persistent {
    /** @var string Table. */
    public const TABLE = 'local_tresipuntmarket_catalog';

    /** @var string Component that owns the files and the strings. */
    public const COMPONENT = 'local_tresipuntmarket';

    /** @var string Every user that can use the market (and every tenant in Moodle Workplace). */
    public const SCOPE_ALL = 'all';

    /** @var string Only the chosen Moodle Workplace tenants. */
    public const SCOPE_TENANTS = 'tenants';

    /** @var int The courses open as their LTI tool says (LTI_LAUNCH_CONTAINER_DEFAULT of mod_lti). */
    public const LAUNCH_DEFAULT = 1;

    /** @var int The courses open embedded in the page of the course (LTI_LAUNCH_CONTAINER_EMBED). */
    public const LAUNCH_EMBED = 2;

    /** @var int The courses open in a new window (LTI_LAUNCH_CONTAINER_WINDOW). */
    public const LAUNCH_WINDOW = 4;

    /** @var string File area of the uploaded logo, in the system context, with the catalogue id as item id. */
    public const LOGO_FILEAREA = 'cataloglogo';

    /** @var string Text colour on a dark primary colour. */
    public const TEXT_LIGHT = '#ffffff';

    /** @var string Text colour on a light primary colour. */
    public const TEXT_DARK = '#000000';

    /** @var array|null Decrypted secrets, so each read in a request does not decrypt them again. */
    private ?array $secretscache = null;

    /** @var string|null Encrypted text the cache was decrypted from, to notice when it changes. */
    private ?string $secretscachesource = null;

    /** @var provider|null Connector instance for this catalogue. */
    private ?provider $providerinstance = null;

    /**
     * @var \stored_file|false|null Uploaded logo, read once per object: null until read, false when there is none.
     *
     * It lives in the object, as its fields do, so a later request (a new object) always reads it again.
     */
    private $logofile = null;

    /** @var int[]|null Ids of its Moodle Workplace tenants, read once per object: null until read. */
    private ?array $tenantids = null;

    /**
     * Properties of the catalogue.
     *
     * @return array
     */
    protected static function define_properties(): array {
        return [
            'provider' => [
                'type' => PARAM_ALPHANUMEXT,
            ],
            'name' => [
                'type' => PARAM_TEXT,
            ],
            'description' => [
                'type' => PARAM_RAW,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'descriptionformat' => [
                'type' => PARAM_INT,
                'default' => FORMAT_HTML,
            ],
            'primarycolor' => [
                'type' => PARAM_RAW,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'showname' => [
                'type' => PARAM_BOOL,
                'default' => true,
            ],
            'cachettl' => [
                'type' => PARAM_INT,
                'default' => provider_cache::DEFAULT_TTL,
            ],
            'launchcontainer' => [
                'type' => PARAM_INT,
                'default' => self::LAUNCH_DEFAULT,
                'choices' => [self::LAUNCH_DEFAULT, self::LAUNCH_EMBED, self::LAUNCH_WINDOW],
            ],
            'config' => [
                'type' => PARAM_RAW,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'secrets' => [
                'type' => PARAM_RAW,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'ltitypeid' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'scope' => [
                'type' => PARAM_ALPHA,
                'default' => self::SCOPE_ALL,
                'choices' => [self::SCOPE_ALL, self::SCOPE_TENANTS],
            ],
            'enabled' => [
                'type' => PARAM_BOOL,
                'default' => true,
            ],
            'sortorder' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'timelasttest' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'lasttestok' => [
                'type' => PARAM_BOOL,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
        ];
    }

    /**
     * Connection settings, decoded (custom getter of get('config')).
     *
     * @return array
     */
    protected function get_config(): array {
        $raw = $this->raw_get('config');
        if ($raw === null || $raw === '') {
            return [];
        }
        $decoded = json_decode((string)$raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Store the connection settings as JSON (custom setter of set('config', ...)).
     *
     * Only scalar values are kept: the settings are form fields, and secrets go to set('secrets', ...).
     *
     * @param array|string|null $value Settings, or their JSON
     * @return void
     */
    protected function set_config($value): void {
        if (is_string($value) || $value === null) {
            $this->raw_set('config', $value === '' ? null : $value);
            return;
        }
        if (!is_array($value)) {
            throw new coding_exception('The catalogue settings must be an array.');
        }
        $config = array_filter($value, static fn($item): bool => is_scalar($item) || $item === null);
        $this->raw_set('config', $config ? json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null);
    }

    /**
     * One connection setting.
     *
     * @param string $name Setting name, as in the connector config definition
     * @param mixed $default Value if it is not set
     * @return mixed
     */
    public function get_config_value(string $name, $default = null) {
        $config = $this->get('config');
        return array_key_exists($name, $config) && $config[$name] !== null && $config[$name] !== ''
            ? $config[$name]
            : $default;
    }

    /**
     * Encrypt and merge secrets (custom setter of set('secrets', ...)).
     *
     * An empty or null value keeps the stored one. If the stored secrets cannot be decrypted (the site key changed),
     * the new values replace them: that is how an administrator repairs the catalogue.
     *
     * @param array $value Secrets keyed by name
     * @return void
     */
    protected function set_secrets($value): void {
        if (!is_array($value)) {
            throw new coding_exception('The catalogue secrets must be an array of values keyed by name.');
        }

        try {
            $secrets = $this->get_decrypted_secrets();
        } catch (moodle_exception $e) {
            $secrets = [];
        }

        foreach ($value as $name => $secret) {
            if ($secret === null || $secret === '' || !is_scalar($secret)) {
                continue;
            }
            $secrets[(string)$name] = (string)$secret;
        }

        $encrypted = $secrets ? encryption::encrypt(json_encode($secrets, JSON_UNESCAPED_UNICODE)) : null;
        $this->raw_set('secrets', $encrypted);
        $this->secretscache = $secrets;
        $this->secretscachesource = $encrypted;
    }

    /**
     * One secret, decrypted.
     *
     * @param string $name Secret name, as in the connector config definition
     * @return string|null Null if it is not set
     * @throws moodle_exception If the stored secrets cannot be decrypted
     */
    public function get_secret(string $name): ?string {
        $secrets = $this->get_decrypted_secrets();
        return isset($secrets[$name]) && $secrets[$name] !== '' ? (string)$secrets[$name] : null;
    }

    /**
     * Whether a secret has a value, to show it masked in a form.
     *
     * @param string $name Secret name
     * @return bool
     */
    public function has_secret(string $name): bool {
        try {
            return $this->get_secret($name) !== null;
        } catch (moodle_exception $e) {
            return false;
        }
    }

    /**
     * Every secret value, only to mask them in the error log.
     *
     * @return string[]
     * @throws moodle_exception If the stored secrets cannot be decrypted
     */
    public function get_secret_values(): array {
        return array_values(array_map('strval', $this->get_decrypted_secrets()));
    }

    /**
     * Decrypted secrets.
     *
     * @return array Secrets keyed by name
     * @throws moodle_exception If they cannot be decrypted
     */
    private function get_decrypted_secrets(): array {
        $raw = $this->raw_get('secrets');
        $raw = $raw === null ? null : (string)$raw;
        if ($this->secretscache !== null && $this->secretscachesource === $raw) {
            return $this->secretscache;
        }

        $secrets = [];
        if ($raw !== null && $raw !== '') {
            try {
                $decoded = json_decode(encryption::decrypt($raw), true);
            } catch (\Throwable $e) {
                throw new moodle_exception('catalogsecretsunreadable', self::COMPONENT, '', $this->get_formatted_name());
            }
            $secrets = is_array($decoded) ? $decoded : [];
        }

        $this->secretscache = $secrets;
        $this->secretscachesource = $raw;
        return $secrets;
    }

    /**
     * Check the primary colour: empty or "#rrggbb".
     *
     * @param string|null $value Colour
     * @return true|lang_string
     */
    protected function validate_primarycolor($value) {
        if ($value === null || $value === '' || preg_match('/^#[0-9a-fA-F]{6}$/', (string)$value)) {
            return true;
        }
        return new lang_string('invalidprimarycolor', self::COMPONENT);
    }

    /**
     * Check the name is not blank.
     *
     * @param string $value Name
     * @return true|lang_string
     */
    protected function validate_name($value) {
        if (trim((string)$value) === '') {
            return new lang_string('required');
        }
        return true;
    }

    /**
     * Name ready to show.
     *
     * @return string
     */
    public function get_formatted_name(): string {
        return format_string((string)$this->raw_get('name'), true, ['context' => context_system::instance()]);
    }

    /**
     * Short description of the catalogue, ready to show: HTML written in the editor of its form.
     *
     * It can say {limit} (courses per import, from the plugin settings), {name} (the catalogue) and {site} (the site),
     * also written {{limit}}, so the same text stays right when the setting changes.
     *
     * @return string Empty when it has none
     */
    public function get_formatted_description(): string {
        global $SITE;

        $description = trim((string)$this->raw_get('description'));
        if ($description === '') {
            return '';
        }
        $context = context_system::instance();
        $limit = max(0, (int)get_config(self::COMPONENT, 'limit'));
        $values = [
            'limit' => $limit > 0 ? (string)$limit : '',
            'name' => format_string((string)$this->raw_get('name'), true, ['context' => $context]),
            'site' => format_string((string)$SITE->fullname, true, ['context' => $context]),
        ];
        $text = format_text($description, (int)$this->raw_get('descriptionformat'), ['context' => $context, 'para' => false]);
        $replace = function (array $match) use ($values): string {
            return $values[strtolower($match[1])];
        };
        return trim(preg_replace_callback('/\{\{?\s*(limit|name|site)\s*\}?\}/i', $replace, $text));
    }

    /**
     * Primary colour of the pages of the catalogue.
     *
     * @return string|null "#rrggbb" in lower case, or null to use the theme colour
     */
    public function get_primary_color(): ?string {
        $color = $this->raw_get('primarycolor');
        if ($color === null || !preg_match('/^#[0-9a-fA-F]{6}$/', (string)$color)) {
            return null;
        }
        return strtolower((string)$color);
    }

    /**
     * Text colour on the primary colour: white or black, the one with more contrast (WCAG).
     *
     * @return string|null "#ffffff" or "#000000", or null if the catalogue uses the theme colour
     */
    public function get_text_on_primary(): ?string {
        $color = $this->get_primary_color();
        if ($color === null) {
            return null;
        }
        return self::get_contrast_ratio($color, self::TEXT_LIGHT) >= self::get_contrast_ratio($color, self::TEXT_DARK)
            ? self::TEXT_LIGHT
            : self::TEXT_DARK;
    }

    /**
     * WCAG 2 contrast ratio between two colours (1 to 21; AA asks 4.5 for normal text).
     *
     * @param string $first "#rrggbb"
     * @param string $second "#rrggbb"
     * @return float
     */
    public static function get_contrast_ratio(string $first, string $second): float {
        $lighter = max(self::get_relative_luminance($first), self::get_relative_luminance($second));
        $darker = min(self::get_relative_luminance($first), self::get_relative_luminance($second));
        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * WCAG 2 relative luminance of a colour.
     *
     * @param string $color "#rrggbb"
     * @return float 0 (black) to 1 (white)
     */
    private static function get_relative_luminance(string $color): float {
        if (!preg_match('/^#?([0-9a-fA-F]{2})([0-9a-fA-F]{2})([0-9a-fA-F]{2})$/', $color, $matches)) {
            throw new coding_exception('Invalid colour: ' . $color);
        }
        $channels = [];
        foreach ([1, 2, 3] as $index) {
            $value = hexdec($matches[$index]) / 255;
            $channels[] = $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }
        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * Uploaded logo, if any.
     *
     * Read once per object; preload_logos() reads those of a whole list with one query.
     *
     * @return \stored_file|null
     */
    public function get_logo_file(): ?\stored_file {
        if ((int)$this->raw_get('id') <= 0) {
            return null;
        }
        if ($this->logofile === null) {
            self::preload_logos([$this]);
        }
        return $this->logofile ?: null;
    }

    /**
     * Reads the uploaded logos of several catalogues with one query, for the pages that list them.
     *
     * Without it each catalogue of a list asks the file storage for its own logo. The file area holds only these logos
     * (one per catalogue, the catalogue id as item id), so reading it whole is cheap. Catalogues already read are
     * left as they are.
     *
     * @param catalog[] $catalogs Catalogues
     * @return void
     */
    public static function preload_logos(array $catalogs): void {
        $pending = self::get_unread($catalogs, 'logofile');
        if (!$pending) {
            return;
        }
        $files = get_file_storage()->get_area_files(
            context_system::instance()->id,
            self::COMPONENT,
            self::LOGO_FILEAREA,
            count($pending) === 1 ? array_key_first($pending) : false,
            'itemid, filepath, filename',
            false
        );
        // The first file of each catalogue, in the same order as when each one read its own.
        $logos = [];
        foreach ($files as $file) {
            $logos[(int)$file->get_itemid()] ??= $file;
        }
        foreach ($pending as $id => $objects) {
            foreach ($objects as $catalog) {
                $catalog->logofile = $logos[$id] ?? false;
            }
        }
    }

    /**
     * Reads the Moodle Workplace tenants of several catalogues with one query, for the code that goes through a list
     * (which catalogues a user sees, the scope of each one in the panel).
     *
     * Without it each catalogue of the list reads its own. Catalogues already read are left as they are.
     *
     * @param catalog[] $catalogs Catalogues
     * @return void
     */
    public static function preload_tenant_ids(array $catalogs): void {
        global $DB;

        $pending = self::get_unread($catalogs, 'tenantids');
        if (!$pending) {
            return;
        }
        $tenantids = array_fill_keys(array_keys($pending), []);
        [$insql, $params] = $DB->get_in_or_equal(array_keys($pending), SQL_PARAMS_NAMED, 'catalog');
        $records = $DB->get_recordset_select(
            'local_tresipuntmarket_cat_tenant',
            "catalogid {$insql}",
            $params,
            'id ASC',
            'id, catalogid, tenantid'
        );
        foreach ($records as $record) {
            $tenantids[(int)$record->catalogid][] = (int)$record->tenantid;
        }
        $records->close();
        foreach ($pending as $id => $objects) {
            foreach ($objects as $catalog) {
                $catalog->tenantids = $tenantids[$id];
            }
        }
    }

    /**
     * Forgets the logo and the tenants read with the catalogue, after saving them, so the next read sees the new ones.
     *
     * @return void
     */
    public function reset_logo_and_tenants(): void {
        $this->logofile = null;
        $this->tenantids = null;
    }

    /**
     * Saved catalogues of a list whose logo or tenants are not read yet.
     *
     * @param catalog[] $catalogs Catalogues
     * @param string $property logofile or tenantids
     * @return catalog[][] Keyed by catalogue id: the objects of that catalogue (a list may hold one twice)
     */
    private static function get_unread(array $catalogs, string $property): array {
        $pending = [];
        foreach ($catalogs as $catalog) {
            $id = (int)$catalog->get('id');
            if ($id > 0 && $catalog->$property === null) {
                $pending[$id][] = $catalog;
            }
        }
        return $pending;
    }

    /**
     * Whether the catalogue has its own logo.
     *
     * @return bool
     */
    public function has_custom_logo(): bool {
        return $this->get_logo_file() !== null;
    }

    /**
     * Logo of the catalogue: the uploaded one, or the default one of its connector.
     *
     * The uploaded one carries its time in the path, so a new logo gets a new URL and can be cached for long.
     *
     * @return moodle_url
     */
    public function get_logo_url(): moodle_url {
        $file = $this->get_logo_file();
        if ($file !== null) {
            return moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                self::COMPONENT,
                self::LOGO_FILEAREA,
                $file->get_itemid(),
                '/' . $file->get_timemodified() . '/',
                $file->get_filename()
            );
        }

        try {
            $classname = catalog_manager::get_provider_class((string)$this->raw_get('provider'));
            return $classname::get_default_logo_url();
        } catch (moodle_exception $e) {
            // The connector was uninstalled: the catalogue still needs something to show in the panel.
            return new moodle_url('/local/tresipuntmarket/pix/icon.svg');
        }
    }

    /**
     * Ids of the Moodle Workplace tenants of the catalogue (only used with the tenants scope).
     *
     * Read once per object; preload_tenant_ids() reads those of a whole list with one query.
     *
     * @return int[]
     */
    public function get_tenant_ids(): array {
        if ((int)$this->raw_get('id') <= 0) {
            return [];
        }
        if ($this->tenantids === null) {
            self::preload_tenant_ids([$this]);
        }
        return $this->tenantids;
    }

    /**
     * Connector of the catalogue, configured with it.
     *
     * @return provider
     * @throws moodle_exception If the connector is not installed
     */
    public function get_provider_instance(): provider {
        if ($this->providerinstance === null) {
            $classname = catalog_manager::get_provider_class((string)$this->raw_get('provider'));
            $this->providerinstance = new $classname($this);
        }
        return $this->providerinstance;
    }

    /**
     * Forget the cached catalogue of the connector when the connection may have changed.
     *
     * @param bool $result Whether the update worked
     * @return void
     */
    protected function after_update($result): void {
        if ($result) {
            provider_cache::purge_catalog((int)$this->raw_get('id'));
        }
    }

    /**
     * Forget the cached catalogue of the connector.
     *
     * @param bool $result Whether the deletion worked
     * @return void
     */
    protected function after_delete($result): void {
        if ($result) {
            provider_cache::purge_catalog((int)$this->raw_get('id'));
        }
    }
}
