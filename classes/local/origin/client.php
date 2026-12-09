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

namespace local_tresipuntmarket\local\origin;

use context_system;
use core\clock;
use core\di;
use core\persistent;
use lang_string;
use moodle_url;
use stdClass;

/**
 * A client site of the catalogue provider: another Moodle that reads the courses this one offers.
 *
 * It has a service user, a token of the service "Tresipunt Market" and an LTI platform registration. Market never
 * keeps the token: only the id of its row in external_tokens and its last 4 characters (tokenhint).
 *
 * The columns name, url, status and scope would clash with getters of the same name (persistent calls get_<column>()
 * for get('<column>')), so they are read with get() and there is no get_name(), get_url()...
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client extends persistent {
    /** @var string Table. */
    public const TABLE = 'local_tresipuntmarket_client';

    /** @var int Status decided by the administrator: active. */
    public const STATUS_ACTIVE = 0;

    /** @var int Status decided by the administrator: suspended, it can be reactivated. */
    public const STATUS_SUSPENDED = 1;

    /** @var int Status decided by the administrator: revoked, for good. */
    public const STATUS_REVOKED = 2;

    /** @var string State: it reads the catalogue and its learners open the courses. */
    public const STATE_ACTIVE = 'active';

    /** @var string State: its LTI registration is not complete yet, or was deleted. */
    public const STATE_PENDING = 'pending';

    /** @var string State: suspended by the administrator. */
    public const STATE_SUSPENDED = 'suspended';

    /** @var string State: its token expired. */
    public const STATE_EXPIRED = 'expired';

    /** @var string State: revoked by the administrator. */
    public const STATE_REVOKED = 'revoked';

    /** @var string[] Every state, in the order get_state() decides them. */
    public const STATES = [
        self::STATE_REVOKED,
        self::STATE_SUSPENDED,
        self::STATE_EXPIRED,
        self::STATE_PENDING,
        self::STATE_ACTIVE,
    ];

    /** @var string It sees the whole offer. */
    public const SCOPE_ALL = 'all';

    /** @var string It sees the categories and courses of its rules (table local_tresipuntmarket_client_scope). */
    public const SCOPE_SELECTION = 'selection';

    /** @var int[] Months a token can last; 0 is without expiry. */
    public const EXPIRY_MONTHS = [3, 6, 12, 24, 0];

    /** @var int Months a token lasts by default. */
    public const EXPIRY_DEFAULT = 12;

    /** @var stdClass|false|null Its LTI registration (lti_registration::get()): null until read, false if missing. */
    private $registration = null;

    /**
     * Properties of the client.
     *
     * @return array
     */
    protected static function define_properties(): array {
        return [
            'name' => [
                'type' => PARAM_TEXT,
            ],
            'url' => [
                'type' => PARAM_URL,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'contact' => [
                'type' => PARAM_TEXT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'userid' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'usercreated' => [
                'type' => PARAM_BOOL,
                'default' => false,
            ],
            'tokenid' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'tokenhint' => [
                'type' => PARAM_ALPHANUM,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'expirymonths' => [
                'type' => PARAM_INT,
                'default' => self::EXPIRY_DEFAULT,
                'choices' => self::EXPIRY_MONTHS,
            ],
            'timeexpires' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            // The IP restriction of its tokens: the core deletes an expired token as soon as it is used, and "Renew"
            // must keep the restriction.
            'iprestriction' => [
                'type' => PARAM_RAW_TRIMMED,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'prevtokenid' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'prevtokenuntil' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'ltiregistrationid' => [
                'type' => PARAM_INT,
                'null' => NULL_ALLOWED,
                'default' => null,
            ],
            'status' => [
                'type' => PARAM_INT,
                'default' => self::STATUS_ACTIVE,
                'choices' => [self::STATUS_ACTIVE, self::STATUS_SUSPENDED, self::STATUS_REVOKED],
            ],
            'scope' => [
                'type' => PARAM_ALPHA,
                'default' => self::SCOPE_ALL,
                'choices' => [self::SCOPE_ALL, self::SCOPE_SELECTION],
            ],
            'timeexpirynotified' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
        ];
    }

    /**
     * The name is required.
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
     * State of the client, in this order: revoked, suspended, expired, pending (LTI registration not complete or
     * deleted) and active.
     *
     * @return string One of the STATE_* constants
     */
    public function get_state(): string {
        $status = (int)$this->raw_get('status');
        if ($status === self::STATUS_REVOKED) {
            return self::STATE_REVOKED;
        }
        if ($status === self::STATUS_SUSPENDED) {
            return self::STATE_SUSPENDED;
        }
        $expires = (int)$this->raw_get('timeexpires');
        if ($expires > 0 && $expires <= di::get(clock::class)->time()) {
            return self::STATE_EXPIRED;
        }
        if (!$this->is_registration_complete()) {
            return self::STATE_PENDING;
        }
        return self::STATE_ACTIVE;
    }

    /**
     * Whether it reads the catalogue and its learners open the courses.
     *
     * @return bool
     */
    public function is_active(): bool {
        return $this->get_state() === self::STATE_ACTIVE;
    }

    /**
     * Name, ready to show as HTML.
     *
     * @return string
     */
    public function get_formatted_name(): string {
        return format_string((string)$this->raw_get('name'), true, ['context' => context_system::instance()]);
    }

    /**
     * Name as plain text, for a template or a string that escapes it: formatted (filters, tags stripped) but not
     * escaped, so an entity typed in the name ("&lt;b&gt;") stays as typed and never turns into markup.
     *
     * @return string
     */
    public function get_plain_name(): string {
        return share::format_plain((string)$this->raw_get('name'), context_system::instance());
    }

    /**
     * Whether the client site completed its LTI registration.
     *
     * @return bool
     */
    public function is_registration_complete(): bool {
        $registration = $this->get_registration();
        return $registration && $registration->complete;
    }

    /**
     * Registration URL, only while the registration is a draft: /enrol/lti/register.php?token=<uniqueid>.
     *
     * @return moodle_url|null
     */
    public function get_registration_url(): ?moodle_url {
        $registration = $this->get_registration();
        return $registration ? lti_registration::get_registration_url($registration) : null;
    }

    /**
     * Its LTI registration, read once per object.
     *
     * @return stdClass|null See lti_registration::get()
     */
    public function get_registration(): ?stdClass {
        if ($this->registration === null) {
            $id = (int)$this->raw_get('ltiregistrationid');
            $this->registration = ($id ? lti_registration::get($id) : null) ?? false;
        }
        return $this->registration ?: null;
    }

    /**
     * Give the registration already read for a list of clients, so each one does not read it again.
     *
     * @param stdClass|null $registration See lti_registration::get(); null if it does not exist
     * @return void
     */
    public function set_registration(?stdClass $registration): void {
        $this->registration = $registration ?? false;
    }

    /**
     * After the registration id changes, read the registration again.
     *
     * @param int|null $value Id of the registration
     * @return void
     */
    protected function set_ltiregistrationid($value): void {
        $this->registration = null;
        $this->raw_set('ltiregistrationid', $value);
    }

    /**
     * SQL of the state of the client joined as $alias, with its registration LEFT JOINed as $regalias: the same order
     * as get_state().
     *
     * @param string $alias Alias of the client table
     * @param string $regalias Alias of the registration table
     * @param string $prefix Prefix of the parameter names, unique in the query
     * @return array [sql (CASE expression), params]
     */
    public static function get_state_sql(string $alias, string $regalias, string $prefix = 'st'): array {
        [$complete, $params] = lti_registration::get_complete_sql($regalias, "{$prefix}complete");
        $sql = "CASE WHEN {$alias}.status = :{$prefix}revoked THEN '" . self::STATE_REVOKED . "'
                     WHEN {$alias}.status = :{$prefix}suspended THEN '" . self::STATE_SUSPENDED . "'
                     WHEN {$alias}.timeexpires > 0 AND {$alias}.timeexpires <= :{$prefix}now THEN '" . self::STATE_EXPIRED . "'
                     WHEN NOT {$complete} THEN '" . self::STATE_PENDING . "'
                     ELSE '" . self::STATE_ACTIVE . "' END";
        return [$sql, $params + [
            "{$prefix}revoked" => self::STATUS_REVOKED,
            "{$prefix}suspended" => self::STATUS_SUSPENDED,
            "{$prefix}now" => di::get(clock::class)->time(),
        ]];
    }

    /**
     * SQL that is true for the active clients ($alias), with their registration LEFT JOINed as $regalias.
     *
     * @param string $alias Alias of the client table
     * @param string $regalias Alias of the registration table
     * @param string $prefix Prefix of the parameter names, unique in the query
     * @return array [sql, params]
     */
    public static function get_active_sql(string $alias, string $regalias, string $prefix = 'act'): array {
        [$complete, $params] = lti_registration::get_complete_sql($regalias, "{$prefix}complete");
        return [
            "({$alias}.status = :{$prefix}status AND ({$alias}.timeexpires = 0 OR {$alias}.timeexpires > :{$prefix}now)
              AND {$complete})",
            $params + ["{$prefix}status" => self::STATUS_ACTIVE, "{$prefix}now" => di::get(clock::class)->time()],
        ];
    }
}
