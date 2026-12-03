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

namespace local_tresipuntmarket\local\log;

use core_text;
use local_tresipuntmarket\local\catalog\catalog;

/**
 * Error log of the catalogues: connection, provider API, deployment, image and LTI tool errors.
 *
 * The rows are shown in the panel to administrators and kept for "errorretention" days (1 to 365), so nothing that
 * opens a connection may be stored: keys, tokens and passwords are removed from the details and masked in the texts
 * before the row is written. Logging never breaks the caller: an error log that cannot be written is reported as
 * debugging.
 *
 * The log tells the administrator that something fails and since when, not each time it failed: the same error of the
 * same catalogue is written once per THROTTLE_SECONDS, and the administrator can empty the log from the panel.
 *
 * Call it outside any database transaction that may be rolled back, or the row goes with the rollback.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class error_logger {
    /** @var string Table of the error log. */
    public const TABLE = 'local_tresipuntmarket_errorlog';

    /** @var string Testing the connection of a catalogue failed. */
    public const TYPE_CONNECTION = 'connection';

    /** @var string The API of the provider failed while searching or reading contents. */
    public const TYPE_API = 'api';

    /** @var string Creating the course or its activities failed. */
    public const TYPE_DEPLOY = 'deploy';

    /** @var string The image of a content could not be used. */
    public const TYPE_IMAGE = 'image';

    /** @var string The LTI tool of the catalogue cannot be used. */
    public const TYPE_LTI = 'lti';

    /** @var string[] Valid types, in the order the panel lists them. */
    public const TYPES = [
        self::TYPE_CONNECTION,
        self::TYPE_API,
        self::TYPE_DEPLOY,
        self::TYPE_IMAGE,
        self::TYPE_LTI,
    ];

    /** @var int Days the rows are kept when the "errorretention" setting is not set. */
    public const DEFAULT_RETENTION_DAYS = 90;

    /** @var int Most days the rows are kept: the log is not an archive. */
    public const MAX_RETENTION_DAYS = 365;

    /** @var int Seconds in which the same error of the same catalogue is written only once. */
    public const THROTTLE_SECONDS = HOURSECS;

    /** @var string Text that replaces a secret. */
    public const REDACTED = '[redacted]';

    /** @var int Longest text kept, in characters: the log is read by people, not used as a dump. */
    private const MAX_TEXT_LENGTH = 2000;

    /** @var int Deepest level of nested details kept. */
    private const MAX_DEPTH = 5;

    /** @var int Shortest secret value searched in the texts: shorter ones would mask ordinary words. */
    private const MIN_SECRET_LENGTH = 4;

    /**
     * Words that make a detail key sensitive when they are one of its parts ("api_key", "X-API-Key", "wstoken"...).
     *
     * Matching whole parts keeps keys such as "keyword" or "author" readable.
     */
    private const SENSITIVE_KEY_PARTS = [
        'apikey', 'auth', 'authorization', 'bearer', 'clientsecret', 'cookie', 'cookies', 'credential', 'credentials',
        'key', 'keys', 'pass', 'passwd', 'password', 'privatekey', 'pwd', 'secret', 'secrets', 'sesskey', 'signature',
        'token', 'tokens', 'wstoken',
    ];

    /** @var string[] Sensitive keys written together ("apiKey", "accessToken") once lower-cased and joined. */
    private const SENSITIVE_KEY_JOINED = [
        'accesstoken', 'apikey', 'clientsecret', 'privatekey', 'refreshtoken', 'xapikey', 'wstoken',
    ];

    /**
     * Write an error.
     *
     * @param int|null $catalogid Catalogue the error belongs to, null if none
     * @param string $type One of the TYPE_* constants
     * @param string $message Plain-language message for the administrator
     * @param array $details Technical details (HTTP code, service, elapsed time...); secrets are removed
     * @return int Id of the row, or 0 if it could not be written
     */
    public static function log(?int $catalogid, string $type, string $message, array $details = []): int {
        global $DB, $USER;

        if (!in_array($type, self::TYPES, true)) {
            debugging('Unknown tmarket error log type: ' . $type, DEBUG_DEVELOPER);
            return 0;
        }

        try {
            $secrets = self::get_catalog_secrets($catalogid);
            $details = self::sanitise_details($details, $secrets);

            $record = (object)[
                'catalogid' => $catalogid ?: null,
                'type' => $type,
                'message' => self::redact_text($message, $secrets),
                'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'userid' => !empty($USER->id) ? (int)$USER->id : 0,
                'timecreated' => time(),
            ];
            $repeated = self::find_repeated($record);
            return $repeated ?: (int)$DB->insert_record(self::TABLE, $record);
        } catch (\Throwable $e) {
            debugging('The tmarket error log could not be written: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return 0;
        }
    }

    /**
     * The same error of the same catalogue written in the last THROTTLE_SECONDS, if any.
     *
     * @param \stdClass $record Row about to be written
     * @return int Id of that row, 0 if there is none
     */
    private static function find_repeated(\stdClass $record): int {
        global $DB;
        $catalog = $record->catalogid ? 'catalogid = :catalogid' : 'catalogid IS NULL';
        $message = $DB->sql_compare_text('message', 1333) . ' = ' . $DB->sql_compare_text(':message', 1333);
        $id = $DB->get_field_sql(
            "SELECT MAX(id)
               FROM {" . self::TABLE . "}
              WHERE {$catalog} AND timecreated >= :since AND type = :type AND {$message}",
            [
                'catalogid' => $record->catalogid,
                'since' => $record->timecreated - self::THROTTLE_SECONDS,
                'type' => $record->type,
                'message' => $record->message,
            ]
        );
        return (int)$id;
    }

    /**
     * SQL of the filters of the panel, for the report and to delete what it shows.
     *
     * @param array $filters catalogid (-1: no catalogue), type, from and to (Unix times; "to" is not included)
     * @param string $alias Alias of the table, with no dot; empty for none
     * @return array SQL (TRUE if there are no filters) and its named parameters
     */
    public static function get_filter_sql(array $filters, string $alias = ''): array {
        $prefix = $alias === '' ? '' : $alias . '.';
        // Report builder only takes parameters with its own names; they also work in a plain query.
        [$pcatalogid, $ptype, $pfrom, $pto] = \core_reportbuilder\local\helpers\database::generate_param_names(4);
        $where = [];
        $params = [];
        $catalogid = (int)($filters['catalogid'] ?? 0);
        if ($catalogid < 0) {
            $where[] = "{$prefix}catalogid IS NULL";
        } else if ($catalogid > 0) {
            $where[] = "{$prefix}catalogid = :{$pcatalogid}";
            $params[$pcatalogid] = $catalogid;
        }
        $type = (string)($filters['type'] ?? '');
        if (in_array($type, self::TYPES, true)) {
            $where[] = "{$prefix}type = :{$ptype}";
            $params[$ptype] = $type;
        }
        if (!empty($filters['from'])) {
            $where[] = "{$prefix}timecreated >= :{$pfrom}";
            $params[$pfrom] = (int)$filters['from'];
        }
        if (!empty($filters['to'])) {
            $where[] = "{$prefix}timecreated < :{$pto}";
            $params[$pto] = (int)$filters['to'];
        }
        return [$where ? implode(' AND ', $where) : '1 = 1', $params];
    }

    /**
     * Delete the rows the filters of the panel show, or every row without filters.
     *
     * @param array $filters As get_filter_sql()
     * @return int Rows deleted
     */
    public static function delete(array $filters = []): int {
        global $DB;
        [$select, $params] = self::get_filter_sql($filters);
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        if ($count) {
            $DB->delete_records_select(self::TABLE, $select, $params);
        }
        return $count;
    }

    /**
     * Labels of the types, for the filters and columns of the panel.
     *
     * @return string[] Labels keyed by type
     */
    public static function get_type_options(): array {
        $options = [];
        foreach (self::TYPES as $type) {
            $options[$type] = get_string('errortype_' . $type, 'local_tresipuntmarket');
        }
        return $options;
    }

    /**
     * Days the rows are kept, from 1 to MAX_RETENTION_DAYS. The 0 of earlier versions ("keep them all") is the most.
     *
     * @return int Days
     */
    public static function get_retention_days(): int {
        $value = get_config('local_tresipuntmarket', 'errorretention');
        if ($value === false || $value === null || trim((string)$value) === '' || !is_numeric($value)) {
            return self::DEFAULT_RETENTION_DAYS;
        }
        $days = (int)$value;
        return $days <= 0 ? self::MAX_RETENTION_DAYS : min($days, self::MAX_RETENTION_DAYS);
    }

    /**
     * Delete the rows older than the retention.
     *
     * @param int|null $days Days to keep; the "errorretention" setting if null
     * @return int Rows deleted
     */
    public static function cleanup(?int $days = null): int {
        global $DB;

        $days = $days ?? self::get_retention_days();
        if ($days <= 0) {
            return 0;
        }

        $select = 'timecreated < :before';
        $params = ['before' => time() - ($days * DAYSECS)];
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        if ($count > 0) {
            $DB->delete_records_select(self::TABLE, $select, $params);
        }
        return $count;
    }

    /**
     * Details without secrets: sensitive keys are replaced by REDACTED and the texts are masked.
     *
     * @param array $details Details as given by the caller
     * @param string[] $secrets Secret values to mask wherever they appear
     * @param int $depth Current depth (internal)
     * @return array
     */
    public static function sanitise_details(array $details, array $secrets = [], int $depth = 0): array {
        $clean = [];
        foreach ($details as $key => $value) {
            if (is_string($key) && self::is_sensitive_key($key)) {
                $clean[$key] = self::REDACTED;
                continue;
            }
            if (is_object($value)) {
                $value = method_exists($value, '__toString') ? (string)$value : get_object_vars($value);
            }
            if (is_array($value)) {
                $clean[$key] = $depth + 1 < self::MAX_DEPTH
                    ? self::sanitise_details($value, $secrets, $depth + 1)
                    : self::REDACTED;
            } else if (is_string($value)) {
                $clean[$key] = self::redact_text($value, $secrets);
            } else if (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            }
        }
        return $clean;
    }

    /**
     * Mask the secrets of a text and cut it to a readable length.
     *
     * Besides the known secret values, it masks what usually carries one: URL parameters such as "token" or "key",
     * authentication headers, bearer tokens and credentials in URLs.
     *
     * @param string $text Text
     * @param string[] $secrets Secret values to mask
     * @return string
     */
    public static function redact_text(string $text, array $secrets = []): string {
        foreach ($secrets as $secret) {
            $secret = (string)$secret;
            if (core_text::strlen($secret) >= self::MIN_SECRET_LENGTH) {
                $text = str_replace($secret, self::REDACTED, $text);
            }
        }

        $patterns = [
            // Query parameters named like a token, a key, a password or a signature.
            '/([?&;][^=&#\s]*(?:token|key|secret|pass|password|signature|sig|auth)[^=&#\s]*=)[^&#\s"\'<>]+/i' => '$1' .
                self::REDACTED,
            // Authentication headers.
            '/\b(authorization|proxy-authorization|x-api-key|api-key|apikey|cookie|set-cookie)\s*:\s*[^\r\n]+/i' => '$1: ' .
                self::REDACTED,
            // Bearer tokens anywhere in the text.
            '/\bbearer\s+[A-Za-z0-9\-._~+\/]+=*/i' => 'Bearer ' . self::REDACTED,
            // Credentials in URLs: https://user:password@host.
            '#\b([a-z][a-z0-9+.\-]*://)[^/\s:@]+:[^/\s@]+@#i' => '$1' . self::REDACTED . '@',
        ];
        $text = preg_replace(array_keys($patterns), array_values($patterns), $text) ?? $text;

        if (core_text::strlen($text) > self::MAX_TEXT_LENGTH) {
            $text = core_text::substr($text, 0, self::MAX_TEXT_LENGTH) . '…';
        }
        return $text;
    }

    /**
     * Whether a detail key names a secret.
     *
     * @param string $key Key
     * @return bool
     */
    public static function is_sensitive_key(string $key): bool {
        // Split camelCase before lower-casing, so "accessToken" also gives the part "token".
        $words = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $key);
        $normalised = core_text::strtolower((string)$words);
        $parts = preg_split('/[^a-z0-9]+/', $normalised, -1, PREG_SPLIT_NO_EMPTY);
        if (array_intersect($parts, self::SENSITIVE_KEY_PARTS)) {
            return true;
        }
        return in_array(implode('', $parts), self::SENSITIVE_KEY_JOINED, true);
    }

    /**
     * Secret values of a catalogue, to mask them if the provider echoes them back.
     *
     * @param int|null $catalogid Catalogue id
     * @return string[]
     */
    private static function get_catalog_secrets(?int $catalogid): array {
        if (empty($catalogid)) {
            return [];
        }
        try {
            $catalog = catalog::get_record(['id' => $catalogid]);
            return $catalog ? $catalog->get_secret_values() : [];
        } catch (\Throwable $e) {
            // Unreadable secrets cannot be echoed by the provider either.
            return [];
        }
    }
}
