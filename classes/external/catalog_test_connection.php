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

namespace local_tresipuntmarket\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use invalid_parameter_exception;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\local\connection_result;
use local_tresipuntmarket\output\panel\catalog_source;

/**
 * Service: test the connection of a catalogue, saved or still in the form.
 *
 * With the saved values the result is stored in the catalogue (last test) and a failure goes to the error
 * log. With values typed in the form and not saved yet, the test runs on a copy that is not stored.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog_test_connection extends external_api {
    /** @var string[] Parts of a detail name that may hold a secret: such details are never returned. */
    private const SECRET_WORDS = ['key', 'token', 'secret', 'password', 'authorization', 'cookie'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'catalogid' => new external_value(PARAM_INT, 'Catalogue id, 0 for a catalogue not saved yet', VALUE_DEFAULT, 0),
            'provider' => new external_value(PARAM_PLUGIN, 'Provider of a catalogue not saved yet', VALUE_DEFAULT, ''),
            // Raw JSON of the connection fields in the form: each value is cleaned with the type of its field.
            'config' => new external_value(
                PARAM_RAW,
                'Connection fields typed in the form, as JSON; empty to use the saved ones',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Tests the connection.
     *
     * @param int $catalogid Catalogue id, 0 for a new one
     * @param string $provider Provider of a new catalogue
     * @param string $config Connection fields typed in the form, as JSON
     * @return array
     */
    public static function execute(int $catalogid = 0, string $provider = '', string $config = ''): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['catalogid' => $catalogid, 'provider' => $provider, 'config' => $config]
        );
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('local/tresipuntmarket:managecatalogs', $context);
        // A test may wait seconds on the platform, and "Check now" runs two at once: the session is not written below,
        // so it is released for the other requests of the administrator.
        \core\session\manager::write_close();

        $catalog = $params['catalogid'] ? catalog_source::get($params['catalogid']) : null;
        $values = $params['config'] === '' ? null : json_decode($params['config'], true);
        if ($params['config'] !== '' && !is_array($values)) {
            throw new invalid_parameter_exception('config must be a JSON object');
        }

        $start = microtime(true);
        if ($catalog && $values !== null && self::needs_secret_again($catalog, $values)) {
            // Another address with the key left empty: nothing is sent, the saved key does not go to another server.
            $result = new connection_result(false, get_string('catalogsecret_retype', 'local_tresipuntmarket'));
            $stored = false;
        } else if ($catalog && ($values === null || !self::differs($catalog, $values))) {
            // Same values as saved: the test is stored in the catalogue, and a failure goes to the error log.
            $result = catalog_manager::test_connection($catalog);
            $stored = true;
        } else {
            // Values not saved yet: the test runs on a catalogue that is not stored (id 0).
            $result = catalog_manager::test_connection(self::build_transient($catalog, $params['provider'], $values ?? []));
            $stored = false;
        }
        $elapsed = (int)round((microtime(true) - $start) * 1000);

        $ok = (bool)self::read($result, 'ok');
        $time = time();
        return [
            'ok' => $ok,
            'message' => clean_param((string)self::read($result, 'message'), PARAM_TEXT),
            'details' => self::export_details((array)self::read($result, 'details')),
            'elapsedms' => $elapsed,
            'stored' => $stored,
            'timetested' => $time,
            'timetestedtext' => userdate($time, get_string('strftimedatetimeshort', 'core_langconfig')),
        ];
    }

    /**
     * Whether the values typed in the form differ from the saved ones (an empty secret keeps the saved one).
     *
     * @param catalog $catalog Saved catalogue
     * @param array $values Values of the form
     * @return bool
     */
    private static function differs(catalog $catalog, array $values): bool {
        $saved = (array)$catalog->get('config');
        $definition = self::get_definition((string)$catalog->get('provider'));
        foreach ($definition as $field) {
            $value = $values[$field->name] ?? null;
            if ($field->type === 'password') {
                if ((string)$value !== '') {
                    return true;
                }
                continue;
            }
            if ($value !== null && (string)$value !== (string)($saved[$field->name] ?? '')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the form takes a saved catalogue to another address and leaves empty a key that it has saved: the key
     * has to be typed again (catalog_manager::changes_address()).
     *
     * @param catalog $catalog Saved catalogue
     * @param array $values Values of the form
     * @return bool
     */
    private static function needs_secret_again(catalog $catalog, array $values): bool {
        $definition = self::get_definition((string)$catalog->get('provider'));
        if (!catalog_manager::changes_address($catalog, self::address_values($definition, $values))) {
            return false;
        }
        foreach ($definition as $field) {
            if (
                $field->type === 'password' && $catalog->has_secret($field->name) &&
                self::clean_value($field, $values[$field->name] ?? '') === ''
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * The url fields of the form, cleaned.
     *
     * @param \stdClass[] $definition Connection fields
     * @param array $values Values of the form
     * @return array Values keyed by field
     */
    private static function address_values(array $definition, array $values): array {
        $address = [];
        foreach ($definition as $field) {
            if ($field->type === 'url' && array_key_exists($field->name, $values)) {
                $address[$field->name] = self::clean_value($field, $values[$field->name]);
            }
        }
        return $address;
    }

    /**
     * Builds a catalogue with the values of the form, not stored (id 0).
     *
     * @param catalog|null $saved Saved catalogue, whose values (secrets included, unless the form changes its address)
     *     fill what the form leaves empty
     * @param string $provider Provider of a new catalogue
     * @param array $values Values of the form
     * @return catalog
     */
    private static function build_transient(?catalog $saved, string $provider, array $values): catalog {
        $provider = $saved ? (string)$saved->get('provider') : $provider;
        if (!isset(catalog_source::get_providers()[$provider])) {
            throw new invalid_parameter_exception('Unknown provider');
        }
        $definition = self::get_definition($provider);
        $config = $saved ? (array)$saved->get('config') : [];
        // The saved secrets were given for the saved address: they do not go to another one.
        $keepsecrets = $saved && !catalog_manager::changes_address($saved, self::address_values($definition, $values));
        $secrets = [];
        foreach ($definition as $field) {
            if ($field->type === 'password' && $keepsecrets && $saved->has_secret($field->name)) {
                $secrets[$field->name] = $saved->get_secret($field->name);
            }
            if (!array_key_exists($field->name, $values)) {
                continue;
            }
            $value = self::clean_value($field, $values[$field->name]);
            if ($field->type === 'password') {
                // Empty keeps the saved secret.
                if ($value !== '') {
                    $secrets[$field->name] = $value;
                }
            } else {
                $config[$field->name] = $value;
            }
        }
        $catalog = new catalog(0, (object)[
            'provider' => $provider,
            'name' => $saved ? (string)$saved->get('name') : $provider,
            'ltitypeid' => $saved ? (int)$saved->get('ltitypeid') : 0,
        ]);
        $catalog->set('config', $config);
        $catalog->set('secrets', $secrets);
        return $catalog;
    }

    /**
     * Cleans a value of the form with the type of its field.
     *
     * @param \stdClass $field Field of the connection
     * @param mixed $value Value typed
     * @return string|int
     */
    private static function clean_value(\stdClass $field, $value) {
        $value = is_scalar($value) ? (string)$value : '';
        switch ($field->type) {
            case 'url':
                return clean_param(trim($value), PARAM_URL);
            case 'int':
                return clean_param($value, PARAM_INT);
            case 'select':
                return array_key_exists($value, $field->options) ? $value : (string)$field->default;
            case 'password':
                return trim($value);
            default:
                return clean_param(trim($value), PARAM_TEXT);
        }
    }

    /**
     * Connection fields of a provider.
     *
     * @param string $provider Provider name
     * @return \stdClass[]
     */
    private static function get_definition(string $provider): array {
        return catalog_source::get_providers()[$provider]->definition ?? [];
    }

    /**
     * Reads a value of the result of a test, as a property or a getter.
     *
     * @param object $result Result of the test
     * @param string $name Value name
     * @return mixed
     */
    private static function read(object $result, string $name) {
        if (method_exists($result, 'get_' . $name)) {
            return $result->{'get_' . $name}();
        }
        if ($name === 'ok' && method_exists($result, 'is_ok')) {
            return $result->is_ok();
        }
        return $result->$name ?? null;
    }

    /**
     * Technical details of the test, without anything that may be a secret.
     *
     * @param array $details Details given by the provider
     * @return array
     */
    private static function export_details(array $details): array {
        $export = [];
        foreach ($details as $name => $value) {
            $lower = strtolower((string)$name);
            foreach (self::SECRET_WORDS as $word) {
                if (str_contains($lower, $word)) {
                    continue 2;
                }
            }
            if (!is_scalar($value)) {
                continue;
            }
            $export[] = ['name' => clean_param((string)$name, PARAM_TEXT), 'value' => clean_param((string)$value, PARAM_TEXT)];
        }
        return $export;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Whether the connection works'),
            'message' => new external_value(PARAM_TEXT, 'Result in plain words'),
            'details' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_TEXT, 'Detail name'),
                'value' => new external_value(PARAM_TEXT, 'Detail value'),
            ]), 'Technical details, without keys or tokens'),
            'elapsedms' => new external_value(PARAM_INT, 'Time the test took, in milliseconds'),
            'stored' => new external_value(PARAM_BOOL, 'Whether the result was stored in the catalogue'),
            'timetested' => new external_value(PARAM_INT, 'Time of the test'),
            'timetestedtext' => new external_value(PARAM_TEXT, 'Time of the test, formatted'),
        ]);
    }
}
