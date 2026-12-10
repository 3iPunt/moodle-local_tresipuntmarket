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
use core_text;
use DateTimeImmutable;
use invalid_parameter_exception;
use local_tresipuntmarket\event\client_created;
use local_tresipuntmarket\event\client_reactivated;
use local_tresipuntmarket\event\client_registration_regenerated;
use local_tresipuntmarket\event\client_revoked;
use local_tresipuntmarket\event\client_scope_updated;
use local_tresipuntmarket\event\client_suspended;
use local_tresipuntmarket\event\client_token_renewed;
use local_tresipuntmarket\event\client_updated;
use moodle_exception;
use moodle_url;
use stdClass;

/**
 * The client sites of the catalogue provider: create them with their service user, token and LTI registration, and
 * renew, suspend, reactivate, revoke and list them.
 *
 * The token is created with \core_external\util::generate_token() and never kept by Tresipunt Market: only the id of
 * its row in external_tokens and its last 4 characters. It comes back once, in the client_kit of the response that
 * creates or renews it. Market never suspends nor deletes users.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client_manager {
    /** @var int Days the previous token keeps working after a renewal, by default. */
    public const RENEW_GRACE_DEFAULT = 7;

    /** @var int[] Days the previous token can keep working after a renewal; 0 stops it at once. */
    public const RENEW_GRACE_OPTIONS = [0, 1, 7, 15, 30];

    /** @var string Service user: a new one, created for the client. */
    public const USERMODE_NEW = 'new';

    /** @var string Service user: an existing one. */
    public const USERMODE_EXISTING = 'existing';

    /** @var string Setting: months a new token lasts (client::EXPIRY_MONTHS). */
    public const SETTING_EXPIRY = 'origin_expiry';

    /** @var string Setting: days before the expiry of a token when the warning is sent; 0 does not warn. */
    public const SETTING_EXPIRYWARN = 'origin_expirywarn';

    /** @var string Setting: who gets that warning, "admins" and user ids separated by commas. */
    public const SETTING_EXPIRYNOTIFY = 'origin_expirynotify';

    /** @var string Setting: days without reading the catalogue after which a client is inactive. */
    public const SETTING_INACTIVEDAYS = 'origin_inactivedays';

    /** @var int Default of SETTING_EXPIRYWARN. */
    public const EXPIRYWARN_DEFAULT = 30;

    /** @var string Default of SETTING_EXPIRYNOTIFY. */
    public const EXPIRYNOTIFY_DEFAULT = 'admins';

    /** @var int Default of SETTING_INACTIVEDAYS. */
    public const INACTIVEDAYS_DEFAULT = 90;

    /** @var int Days of the recent activity: launches and learners. */
    public const ACTIVITY_DAYS = 30;

    /** @var int Weeks of the launches by week. */
    public const ACTIVITY_WEEKS = 8;

    /** @var int Courses in the list of the most opened. */
    public const ACTIVITY_TOPCOURSES = 5;

    /** @var string Prefix of the usernames of the service users created. */
    private const USERNAME_PREFIX = 'tmarket_';

    /** @var string First name of the service users created: «Tresipunt Market · <client>». */
    public const SERVICE_FIRSTNAME = 'Tresipunt Market ·';

    /**
     * @var string Top-level domain of the email of the service users created: reserved (RFC 2606, RFC 6761), it never
     * resolves, so no message reaches anyone.
     */
    public const EMAIL_TLD = 'invalid';

    /** @var string Domain of that email when the host of the site does not make a valid one. */
    public const EMAIL_FALLBACK_DOMAIN = 'tresipuntmarket.invalid';

    /** @var int Longest local part of that email, before the number that makes it unique. */
    private const EMAIL_LOCAL_MAX = 40;

    /** @var int Longest email: the column user.email takes 100 characters, with room for that number. */
    private const EMAIL_MAX = 94;

    /** @var string Event of a course view, the closest the core logs to an LTI launch. */
    private const EVENT_COURSE_VIEWED = '\core\event\course_viewed';

    /**
     * Create a client: its service user if needed, the role, the token and the draft of its LTI registration.
     *
     * An existing user (USERMODE_EXISTING) asks for moodle/site:config as well: the token acts as that user.
     *
     * @param stdClass $data name, url, contact, usermode (USERMODE_*), userid (with USERMODE_EXISTING), expirymonths
     *                       (client::EXPIRY_MONTHS; the default of the settings if missing), iprestriction and scope
     * @return client_kit What the client needs, with the token: shown once, never kept
     * @throws moodle_exception origin_client_userinuse, origin_client_usernotallowed, origin_client_userincomplete,
     *                          origin_client_newuserincomplete (the site asks for required profile fields that a new
     *                          user lacks), origin_client_noservice, origin_client_norole or origin_client_invalidip;
     *                          nothing is created then
     * @throws \required_capability_exception With an existing user, without moodle/site:config
     */
    public static function create(stdClass $data): client_kit {
        global $CFG, $DB;

        $name = trim((string)($data->name ?? ''));
        if ($name === '') {
            throw new invalid_parameter_exception('The name of the client is required.');
        }
        $months = isset($data->expirymonths) ? (int)$data->expirymonths : self::get_default_expiry();
        if (!in_array($months, client::EXPIRY_MONTHS, true)) {
            throw new invalid_parameter_exception('Months of expiry not allowed: ' . $months);
        }
        $scope = (string)($data->scope ?? client::SCOPE_ALL);
        if (!in_array($scope, [client::SCOPE_ALL, client::SCOPE_SELECTION], true)) {
            throw new invalid_parameter_exception('Unknown scope: ' . $scope);
        }
        $ip = self::clean_iprestriction((string)($data->iprestriction ?? ''));
        $service = self::require_service();
        $role = site_setup::get_role();
        if (!$role) {
            throw new moodle_exception('origin_client_norole', share::COMPONENT);
        }
        $system = context_system::instance();
        $existing = ($data->usermode ?? self::USERMODE_NEW) === self::USERMODE_EXISTING;
        if ($existing) {
            require_capability('moodle/site:config', $system);
            self::require_allowed_user((int)($data->userid ?? 0));
        }

        $transaction = $DB->start_delegated_transaction();
        $userid = $existing ? (int)$data->userid : self::create_service_user($name);
        // Required profile fields of the site: a new user lacks them, and the core would refuse its token.
        if (!$existing && user_not_fully_set_up(\core\user::get_user($userid, '*', MUST_EXIST), true)) {
            $transaction->rollback(new moodle_exception('origin_client_newuserincomplete', share::COMPONENT));
        }
        role_assign($role->id, $userid, $system->id);
        $now = di::get(clock::class)->time();
        $validuntil = self::get_valid_until($months, $now);
        $token = self::generate_token($service, $userid, $validuntil, $ip, $name);

        $client = new client(0, (object)[
            'name' => $name,
            'url' => self::clean_url((string)($data->url ?? '')),
            'contact' => self::clean_text((string)($data->contact ?? '')),
            'userid' => $userid,
            'usercreated' => !$existing,
            'tokenid' => $token->id,
            'tokenhint' => $token->hint,
            'expirymonths' => $months,
            'timeexpires' => $validuntil,
            'iprestriction' => $ip === '' ? null : $ip,
            'ltiregistrationid' => lti_registration::create_draft($name),
            'status' => client::STATUS_ACTIVE,
            'scope' => $scope,
        ]);
        $client->create();
        $transaction->allow_commit();

        client_created::create_from_client($client)->trigger();
        return new client_kit($CFG->wwwroot, $token->token, $client->get_registration_url(), $client->get_formatted_name());
    }

    /**
     * New token with the same expiry and IP restriction, counted from today. The previous one stops at once (0 days)
     * or keeps working for the days chosen, never beyond its own expiry; a previous one still in its grace is deleted
     * first. The service user must still be allowed (require_allowed_user()): never a token for a user deleted,
     * suspended or made an administrator since.
     *
     * @param client $client The client
     * @param int $gracedays Days the previous token keeps working, of RENEW_GRACE_OPTIONS
     * @return client_kit With the new token, and the registration URL if the registration is still a draft
     * @throws moodle_exception origin_client_revoked, origin_client_usernotallowed or origin_client_noservice
     */
    public static function renew(client $client, int $gracedays): client_kit {
        global $CFG, $DB;

        self::require_not_revoked($client);
        if (!in_array($gracedays, self::RENEW_GRACE_OPTIONS, true)) {
            throw new invalid_parameter_exception('Days of grace not allowed: ' . $gracedays);
        }
        self::require_allowed_user((int)$client->get('userid'), $client);
        $service = self::require_service();
        $now = di::get(clock::class)->time();

        $transaction = $DB->start_delegated_transaction();
        if ($client->get('prevtokenid')) {
            self::delete_token((int)$client->get('prevtokenid'));
        }
        $old = $client->get('tokenid') ?
            $DB->get_record('external_tokens', ['id' => $client->get('tokenid')], 'id, validuntil') : null;
        $prevtokenid = null;
        $prevuntil = 0;
        if ($old) {
            $until = $now + $gracedays * DAYSECS;
            if ($old->validuntil > 0 && $old->validuntil < $until) {
                $until = (int)$old->validuntil;
            }
            if ($until <= $now) {
                self::delete_token((int)$old->id);
            } else {
                // The core has no API to change the expiry of a token (TPM-011).
                $DB->set_field('external_tokens', 'validuntil', $until, ['id' => $old->id]);
                $prevtokenid = (int)$old->id;
                $prevuntil = $until;
            }
        }
        $validuntil = self::get_valid_until((int)$client->get('expirymonths'), $now);
        // The restriction of the client, not of the old token: the core deletes an expired token when it is used.
        $token = self::generate_token(
            $service,
            (int)$client->get('userid'),
            $validuntil,
            (string)$client->get('iprestriction'),
            (string)$client->get('name')
        );
        $client->set('tokenid', $token->id);
        $client->set('tokenhint', $token->hint);
        $client->set('timeexpires', $validuntil);
        $client->set('prevtokenid', $prevtokenid);
        $client->set('prevtokenuntil', $prevuntil);
        $client->set('timeexpirynotified', 0);
        $client->update();
        $transaction->allow_commit();

        client_token_renewed::create_from_client($client, ['gracedays' => $gracedays])->trigger();
        return new client_kit($CFG->wwwroot, $token->token, $client->get_registration_url(), $client->get_formatted_name());
    }

    /**
     * Suspend a client: it stops reading the catalogue (client_filter) and its learners stop opening the courses
     * (lti_gate) until it is reactivated. Nothing is deleted.
     *
     * @param client $client The client
     * @return void
     * @throws moodle_exception origin_client_revoked
     */
    public static function suspend(client $client): void {
        self::require_not_revoked($client);
        if ((int)$client->get('status') === client::STATUS_SUSPENDED) {
            return;
        }
        $client->set('status', client::STATUS_SUSPENDED);
        $client->update();
        client_suspended::create_from_client($client)->trigger();
    }

    /**
     * Reactivate a suspended client.
     *
     * @param client $client The client
     * @return void
     * @throws moodle_exception origin_client_revoked
     */
    public static function reactivate(client $client): void {
        self::require_not_revoked($client);
        if ((int)$client->get('status') === client::STATUS_ACTIVE) {
            return;
        }
        $client->set('status', client::STATUS_ACTIVE);
        $client->update();
        client_reactivated::create_from_client($client)->trigger();
    }

    /**
     * Revoke a client for good: its tokens are deleted and a draft registration too, so its URL stops working.
     *
     * A complete registration is kept: deleting it would delete its deployments and unenrol every learner
     * (tool_deployment_service::delete_tool_deployment()). lti_gate stops its launches instead. The user is not
     * suspended nor deleted; it only loses the role of the client sites, unless it is the user of another client that
     * is not revoked.
     *
     * @param client $client The client
     * @return void
     */
    public static function revoke(client $client): void {
        global $DB;
        if ((int)$client->get('status') === client::STATUS_REVOKED) {
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        foreach ([$client->get('tokenid'), $client->get('prevtokenid')] as $tokenid) {
            if ($tokenid) {
                self::delete_token((int)$tokenid);
            }
        }
        $registration = $client->get_registration();
        if ($registration && !$registration->complete && lti_registration::delete_draft((int)$registration->id)) {
            $client->set('ltiregistrationid', null);
        }
        $client->set('status', client::STATUS_REVOKED);
        $client->set('tokenid', null);
        $client->set('prevtokenid', null);
        $client->set('prevtokenuntil', 0);
        $client->update();
        self::unassign_role_if_unused((int)$client->get('userid'));
        $transaction->allow_commit();
        client_revoked::create_from_client($client)->trigger();
    }

    /**
     * New registration URL, for a client that has not completed its LTI registration: the draft is deleted and
     * another one created.
     *
     * @param client $client The client
     * @return moodle_url The new registration URL
     * @throws moodle_exception origin_client_revoked or origin_client_notpending
     */
    public static function regenerate_registration(client $client): moodle_url {
        global $DB;
        self::require_not_revoked($client);
        $registration = $client->get_registration();
        if ($registration && $registration->complete) {
            throw new moodle_exception('origin_client_notpending', share::COMPONENT);
        }
        $transaction = $DB->start_delegated_transaction();
        if ($registration) {
            lti_registration::delete_draft((int)$registration->id);
        }
        $client->set('ltiregistrationid', lti_registration::create_draft((string)$client->get('name')));
        $client->update();
        $transaction->allow_commit();
        client_registration_regenerated::create_from_client($client)->trigger();
        return $client->get_registration_url();
    }

    /**
     * Change the name, the address, the contact or the IP restriction of a client. The IP restriction is the one of
     * its tokens, in external_tokens.
     *
     * @param client $client The client
     * @param stdClass $data name, url, contact and iprestriction; those missing keep their value
     * @return void
     * @throws moodle_exception origin_client_invalidip
     */
    public static function update(client $client, stdClass $data): void {
        global $DB;
        $changed = [];
        $values = [];
        if (isset($data->name)) {
            $name = trim((string)$data->name);
            if ($name === '') {
                throw new invalid_parameter_exception('The name of the client is required.');
            }
            $values['name'] = $name;
        }
        if (isset($data->url)) {
            $values['url'] = self::clean_url((string)$data->url);
        }
        if (isset($data->contact)) {
            $values['contact'] = self::clean_text((string)$data->contact);
        }
        foreach ($values as $field => $value) {
            if ((string)$client->get($field) !== (string)$value) {
                $client->set($field, $value);
                $changed[] = $field;
            }
        }
        $ip = null;
        if (isset($data->iprestriction)) {
            $ip = self::clean_iprestriction((string)$data->iprestriction);
            if ((string)$client->get('iprestriction') !== $ip) {
                $client->set('iprestriction', $ip === '' ? null : $ip);
                $changed[] = 'iprestriction';
            } else {
                $ip = null;
            }
        }
        if (!$changed) {
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        if ($ip !== null) {
            // The core has no API to change the IP restriction of a token (TPM-011).
            foreach ([$client->get('tokenid'), $client->get('prevtokenid')] as $tokenid) {
                if ($tokenid) {
                    $DB->set_field('external_tokens', 'iprestriction', $ip === '' ? null : $ip, ['id' => $tokenid]);
                }
            }
        }
        $client->update();
        $transaction->allow_commit();
        client_updated::create_from_client($client, ['changed' => $changed])->trigger();
    }

    /**
     * What a client sees: the whole offer, or a selection of categories and courses.
     *
     * An excluded category or course must be inside an included category.
     *
     * @param client $client The client
     * @param string $scope client::SCOPE_ALL or client::SCOPE_SELECTION
     * @param array $rules With SCOPE_SELECTION: each one itemtype (client_filter::ITEM_*), itemid and included
     *                     (client_filter::INCLUDED or EXCLUDED), as arrays or objects
     * @return void
     * @throws moodle_exception origin_scope_invalidexclude
     */
    public static function set_scope(client $client, string $scope, array $rules): void {
        global $DB;
        if (!in_array($scope, [client::SCOPE_ALL, client::SCOPE_SELECTION], true)) {
            throw new invalid_parameter_exception('Unknown scope: ' . $scope);
        }
        $clean = [];
        foreach ($scope === client::SCOPE_SELECTION ? $rules : [] as $rule) {
            $rule = (object)$rule;
            $type = (string)($rule->itemtype ?? '');
            $itemid = (int)($rule->itemid ?? 0);
            $included = (int)($rule->included ?? -1);
            if (
                !in_array($type, [client_filter::ITEM_CATEGORY, client_filter::ITEM_COURSE], true) || $itemid <= 0 ||
                !in_array($included, [client_filter::INCLUDED, client_filter::EXCLUDED], true)
            ) {
                throw new invalid_parameter_exception('Rule of the scope not valid.');
            }
            $clean[$type . ':' . $itemid] = (object)['itemtype' => $type, 'itemid' => $itemid, 'included' => $included];
        }
        self::require_valid_exclusions(array_values($clean));

        $now = di::get(clock::class)->time();
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(client_filter::TABLE, ['clientid' => $client->get('id')]);
        foreach ($clean as $rule) {
            $DB->insert_record(client_filter::TABLE, (object)[
                'clientid' => $client->get('id'),
                'itemtype' => $rule->itemtype,
                'itemid' => $rule->itemid,
                'included' => $rule->included,
                'timecreated' => $now,
            ]);
        }
        $client->set('scope', $scope);
        $client->update();
        $transaction->allow_commit();
        client_scope_updated::create_from_client($client, ['scope' => $scope, 'rules' => count($clean)])->trigger();
    }

    /**
     * Rules of the selection of a client.
     *
     * @param client $client The client
     * @return stdClass[] itemtype, itemid and included, categories first
     */
    public static function get_scope_rules(client $client): array {
        global $DB;
        $records = $DB->get_records(
            client_filter::TABLE,
            ['clientid' => $client->get('id')],
            'itemtype, itemid',
            'id, itemtype, itemid, included'
        );
        return array_values(array_map(static fn($r) => (object)[
            'itemtype' => (string)$r->itemtype,
            'itemid' => (int)$r->itemid,
            'included' => (int)$r->included,
        ], $records));
    }

    /**
     * A client.
     *
     * @param int $id Id of the client
     * @return client
     * @throws \dml_missing_record_exception If it does not exist
     */
    public static function get(int $id): client {
        return new client($id);
    }

    /**
     * The client whose service user is $userid.
     *
     * @param int $userid User
     * @return client|null
     */
    public static function get_by_userid(int $userid): ?client {
        if ($userid <= 0) {
            return null;
        }
        $clients = client::get_records(['userid' => $userid], 'id', 'ASC', 0, 1);
        return $clients ? reset($clients) : null;
    }

    /**
     * Read the registrations of several clients at once, so each one does not read its own.
     *
     * @param client[] $clients Clients
     * @return void
     */
    public static function preload_registrations(array $clients): void {
        $ids = [];
        foreach ($clients as $client) {
            $ids[] = (int)$client->get('ltiregistrationid');
        }
        $registrations = lti_registration::get_many($ids);
        foreach ($clients as $client) {
            $client->set_registration($registrations[(int)$client->get('ltiregistrationid')] ?? null);
        }
    }

    /**
     * A page of clients, with what the list shows of each one, in the same few queries whatever the page size.
     *
     * @param array $filters state (client::STATE_*, or empty for all), hiderevoked (bool: without a state, leave the
     *                       revoked ones out, as the list of the provider does) and search (part of the name or the
     *                       address)
     * @param int $page Page, from 0
     * @param int $perpage Clients per page
     * @return array total (int) and clients: each one client (client), state, lastaccess (0 if never), timeexpires,
     *               sees (courses of the offer it sees), offer (courses offered), categories and courses (included in
     *               its selection) and launches (30 days, null without the standard log)
     */
    public static function get_list(array $filters, int $page, int $perpage): array {
        global $DB;
        $perpage = max(1, $perpage);
        $page = max(0, $page);
        $where = ['1 = 1'];
        $params = [];
        $state = (string)($filters['state'] ?? '');
        if ($state !== '' && in_array($state, client::STATES, true)) {
            [$statesql, $stateparams] = client::get_state_sql('cl', 'reg', 'lst');
            $where[] = "{$statesql} = :lststate";
            $params += $stateparams + ['lststate' => $state];
        } else if (!empty($filters['hiderevoked'])) {
            $where[] = 'cl.status <> :lsrevoked';
            $params['lsrevoked'] = client::STATUS_REVOKED;
        }
        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $DB->sql_like_escape($search) . '%';
            $where[] = '(' . $DB->sql_like('cl.name', ':lsname', false, false) . ' OR ' .
                $DB->sql_like('cl.url', ':lsurl', false, false) . ')';
            $params += ['lsname' => $like, 'lsurl' => $like];
        }
        $from = "FROM {" . client::TABLE . "} cl
            LEFT JOIN {" . lti_registration::TABLE . "} reg ON reg.id = cl.ltiregistrationid
                WHERE " . implode(' AND ', $where);
        $total = (int)$DB->count_records_sql("SELECT COUNT(1) {$from}", $params);
        $records = $DB->get_records_sql("SELECT cl.* {$from} ORDER BY cl.name, cl.id", $params, $page * $perpage, $perpage);

        $clients = [];
        foreach ($records as $record) {
            $clients[(int)$record->id] = new client(0, $record);
        }
        if (!$clients) {
            return ['total' => $total, 'clients' => []];
        }
        self::preload_registrations($clients);
        $ids = array_keys($clients);
        $lastaccess = self::get_last_access($clients);
        $rules = self::count_rules($ids);
        $offer = course_readiness::get_offered_course_ids();
        $sees = client_filter::count_courses_for_clients($ids, $offer);
        $launches = self::count_launches($clients);

        $items = [];
        foreach ($clients as $id => $client) {
            $items[] = (object)[
                'client' => $client,
                'state' => $client->get_state(),
                'lastaccess' => $lastaccess[$id] ?? 0,
                'timeexpires' => (int)$client->get('timeexpires'),
                'sees' => $sees[$id] ?? 0,
                'offer' => count($offer),
                'categories' => $rules[$id][client_filter::ITEM_CATEGORY] ?? 0,
                'courses' => $rules[$id][client_filter::ITEM_COURSE] ?? 0,
                'launches' => $launches === null ? null : ($launches[$id] ?? 0),
            ];
        }
        return ['total' => $total, 'clients' => $items];
    }

    /**
     * Number of clients in each state.
     *
     * @return int[] Keyed by every state of client::STATES, in that order
     */
    public static function count_by_state(): array {
        global $DB;
        $counts = array_fill_keys(client::STATES, 0);
        [$statesql, $params] = client::get_state_sql('cl', 'reg', 'cbs');
        $records = $DB->get_recordset_sql(
            "SELECT cl.id, {$statesql} AS state
               FROM {" . client::TABLE . "} cl
          LEFT JOIN {" . lti_registration::TABLE . "} reg ON reg.id = cl.ltiregistrationid",
            $params
        );
        foreach ($records as $record) {
            $counts[(string)$record->state]++;
        }
        $records->close();
        return $counts;
    }

    /**
     * Active clients whose token expires within some days.
     *
     * @param int $days Days from now
     * @return client[] The one that expires first, first
     */
    public static function get_expiring(int $days): array {
        $now = di::get(clock::class)->time();
        return array_values(client::get_records_select(
            'status = :status AND timeexpires > :now AND timeexpires <= :until',
            ['status' => client::STATUS_ACTIVE, 'now' => $now, 'until' => $now + max(0, $days) * DAYSECS],
            'timeexpires, id'
        ));
    }

    /**
     * Active clients that have not read the catalogue for some days (nor ever, if they were created before).
     *
     * @param int $days Days
     * @return client[]
     */
    public static function get_inactive(int $days): array {
        global $DB;
        $limit = di::get(clock::class)->time() - max(0, $days) * DAYSECS;
        [$activesql, $params] = client::get_active_sql('cl', 'reg', 'gin');
        $records = $DB->get_records_sql(
            "SELECT cl.*
               FROM {" . client::TABLE . "} cl
          LEFT JOIN {" . lti_registration::TABLE . "} reg ON reg.id = cl.ltiregistrationid
          LEFT JOIN {external_tokens} tk ON tk.id = cl.tokenid
          LEFT JOIN {external_tokens} ptk ON ptk.id = cl.prevtokenid
              WHERE {$activesql} AND cl.timecreated < :created
                AND COALESCE(tk.lastaccess, 0) < :access AND COALESCE(ptk.lastaccess, 0) < :prevaccess
           ORDER BY cl.name, cl.id",
            $params + ['created' => $limit, 'access' => $limit, 'prevaccess' => $limit]
        );
        return array_values(array_map(static fn($record) => new client(0, $record), $records));
    }

    /**
     * Tokens of the service "Tresipunt Market" that belong to no client: created by hand, before the provider.
     *
     * @return int
     */
    public static function count_unlinked_tokens(): int {
        global $DB;
        $service = site_setup::get_service();
        if (!$service) {
            return 0;
        }
        return (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {external_tokens} t
              WHERE t.externalserviceid = :serviceid AND t.tokentype = :tokentype
                AND NOT EXISTS (SELECT 1 FROM {" . client::TABLE . "} cl WHERE cl.tokenid = t.id)
                AND NOT EXISTS (SELECT 1 FROM {" . client::TABLE . "} pcl WHERE pcl.prevtokenid = t.id)",
            ['serviceid' => $service->id, 'tokentype' => EXTERNAL_TOKEN_PERMANENT]
        );
    }

    /**
     * Activity of a client, for its page.
     *
     * The core logs no LTI launch, so the learners come from enrol_lti_users (one row per person and publication:
     * first arrival and last launch), through the deployments of its registration, and the launches are approximated
     * with the course views of those learners in the courses they opened, from the standard log.
     *
     * @param client $client The client
     * @return array lastaccess (0 if never), learners (total) and learnersrecent (ACTIVITY_DAYS), and, null without the
     *               standard log: launches (ACTIVITY_DAYS), weeks (ACTIVITY_WEEKS items with start and launches, the
     *               oldest first) and courses (the ACTIVITY_TOPCOURSES most opened, with courseid, name as plain text
     *               that must be escaped, share::format_plain(), and launches)
     */
    public static function get_activity(client $client): array {
        global $DB;
        $now = di::get(clock::class)->time();
        $registrationid = (int)$client->get('ltiregistrationid');
        $activity = [
            'lastaccess' => self::get_last_access([$client])[(int)$client->get('id')] ?? 0,
            'learners' => 0,
            'learnersrecent' => 0,
            'launches' => null,
            'weeks' => null,
            'courses' => null,
        ];
        if (!$registrationid) {
            if (self::is_logstore_enabled()) {
                $activity['launches'] = 0;
                $activity['weeks'] = self::empty_weeks($now);
                $activity['courses'] = [];
            }
            return $activity;
        }
        $learners = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT lu.userid) AS total,
                    COUNT(DISTINCT CASE WHEN lu.lastaccess >= :since THEN lu.userid END) AS recent
               FROM {enrol_lti_users} lu
               JOIN {enrol_lti_deployment} d ON d.id = lu.ltideploymentid
              WHERE d.platformid = :registrationid",
            ['since' => $now - self::ACTIVITY_DAYS * DAYSECS, 'registrationid' => $registrationid]
        );
        $activity['learners'] = (int)$learners->total;
        $activity['learnersrecent'] = (int)$learners->recent;
        if (!self::is_logstore_enabled()) {
            return $activity;
        }

        [$from, $params] = self::launches_from([$registrationid], $now - self::ACTIVITY_WEEKS * WEEKSECS);
        $activity['launches'] = (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT l.id) {$from} AND l.timecreated >= :recent",
            $params + ['recent' => $now - self::ACTIVITY_DAYS * DAYSECS]
        );

        // By week, the oldest first: the week of each view in a subquery, so the grouping has no parameters.
        $start = $now - self::ACTIVITY_WEEKS * WEEKSECS;
        $weeks = self::empty_weeks($now);
        $rows = $DB->get_records_sql(
            "SELECT w.week, COUNT(1) AS launches
               FROM (SELECT DISTINCT l.id, FLOOR((l.timecreated - :weekstart) / " . WEEKSECS . ") AS week {$from}) w
           GROUP BY w.week",
            $params + ['weekstart' => $start]
        );
        foreach ($rows as $row) {
            $index = (int)$row->week;
            if (isset($weeks[$index])) {
                $weeks[$index]['launches'] = (int)$row->launches;
            }
        }
        $activity['weeks'] = array_values($weeks);

        $top = $DB->get_records_sql(
            "SELECT e.courseid, COUNT(DISTINCT l.id) AS launches {$from} AND l.timecreated >= :toprecent
           GROUP BY e.courseid
           ORDER BY launches DESC, e.courseid",
            $params + ['toprecent' => $now - self::ACTIVITY_DAYS * DAYSECS],
            0,
            self::ACTIVITY_TOPCOURSES
        );
        $names = $top ? $DB->get_records_list('course', 'id', array_keys($top), '', 'id, fullname') : [];
        $activity['courses'] = [];
        foreach ($top as $courseid => $row) {
            if (isset($names[$courseid])) {
                $activity['courses'][] = [
                    'courseid' => (int)$courseid,
                    'name' => share::format_plain($names[$courseid]->fullname, \context_course::instance($courseid)),
                    'launches' => (int)$row->launches,
                ];
            }
        }
        return $activity;
    }

    /**
     * Launches of the last ACTIVITY_DAYS days of several clients, in one query.
     *
     * @param client[] $clients Clients
     * @return int[]|null Keyed by client id; null without the standard log
     */
    public static function count_launches(array $clients): ?array {
        global $DB;
        if (!self::is_logstore_enabled()) {
            return null;
        }
        $byregistration = [];
        foreach ($clients as $client) {
            if ($client->get('ltiregistrationid')) {
                $byregistration[(int)$client->get('ltiregistrationid')][] = (int)$client->get('id');
            }
        }
        $counts = [];
        if (!$byregistration) {
            return $counts;
        }
        [$from, $params] = self::launches_from(
            array_keys($byregistration),
            di::get(clock::class)->time() - self::ACTIVITY_DAYS * DAYSECS
        );
        $rows = $DB->get_records_sql_menu("SELECT d.platformid, COUNT(DISTINCT l.id) {$from} GROUP BY d.platformid", $params);
        foreach ($rows as $registrationid => $launches) {
            foreach ($byregistration[(int)$registrationid] ?? [] as $clientid) {
                $counts[$clientid] = (int)$launches;
            }
        }
        return $counts;
    }

    /**
     * Distinct learners that came through the registrations of some clients.
     *
     * @param client[] $clients Clients
     * @return int
     */
    public static function count_learners(array $clients): int {
        global $DB;
        $ids = [];
        foreach ($clients as $client) {
            if ($client->get('ltiregistrationid')) {
                $ids[] = (int)$client->get('ltiregistrationid');
            }
        }
        if (!$ids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'lreg');
        return (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT lu.userid)
               FROM {enrol_lti_users} lu
               JOIN {enrol_lti_deployment} d ON d.id = lu.ltideploymentid
              WHERE d.platformid {$insql}",
            $params
        );
    }

    /**
     * Whether the standard log is on: the launches are read from it.
     *
     * @return bool
     */
    public static function is_logstore_enabled(): bool {
        return in_array('logstore_standard', explode(',', (string)get_config('tool_log', 'enabled_stores')), true);
    }

    /**
     * Months a new token lasts, from the settings.
     *
     * @return int Of client::EXPIRY_MONTHS
     */
    public static function get_default_expiry(): int {
        $value = get_config(share::COMPONENT, self::SETTING_EXPIRY);
        if ($value === false || $value === '' || !in_array((int)$value, client::EXPIRY_MONTHS, true)) {
            return client::EXPIRY_DEFAULT;
        }
        return (int)$value;
    }

    /**
     * Days before the expiry of a token when the warning is sent, from the settings.
     *
     * @return int 0 does not warn
     */
    public static function get_expiry_warn_days(): int {
        $value = get_config(share::COMPONENT, self::SETTING_EXPIRYWARN);
        return $value === false || $value === '' ? self::EXPIRYWARN_DEFAULT : max(0, (int)$value);
    }

    /**
     * Days without reading the catalogue after which a client is inactive, from the settings.
     *
     * @return int
     */
    public static function get_inactive_days(): int {
        $value = get_config(share::COMPONENT, self::SETTING_INACTIVEDAYS);
        return $value === false || $value === '' ? self::INACTIVEDAYS_DEFAULT : max(1, (int)$value);
    }

    /**
     * Who gets the warning before a token expires: the administrators ("admins") and the users listed who can still
     * manage the provider.
     *
     * @return stdClass[] Users, keyed by id
     */
    public static function get_expiry_recipients(): array {
        global $DB;
        $value = get_config(share::COMPONENT, self::SETTING_EXPIRYNOTIFY);
        $value = $value === false ? self::EXPIRYNOTIFY_DEFAULT : (string)$value;
        $recipients = [];
        $ids = [];
        foreach (array_filter(array_map('trim', explode(',', $value)), 'strlen') as $item) {
            if (core_text::strtolower($item) === 'admins') {
                $recipients += get_admins();
            } else if (ctype_digit($item)) {
                $ids[] = (int)$item;
            }
        }
        $ids = array_diff($ids, array_keys($recipients));
        if ($ids) {
            $system = context_system::instance();
            $users = $DB->get_records_list('user', 'id', $ids);
            foreach ($users as $user) {
                $canmanage = has_capability('local/tresipuntmarket:manageprovider', $system, $user);
                if (!$user->deleted && !$user->suspended && $canmanage) {
                    $recipients[(int)$user->id] = $user;
                }
            }
        }
        return $recipients;
    }

    /**
     * Expiry of a token that lasts some months from a time.
     *
     * @param int $months Months, 0 without expiry
     * @param int $from Unix time
     * @return int Unix time, 0 without expiry
     */
    public static function get_valid_until(int $months, int $from): int {
        if ($months <= 0) {
            return 0;
        }
        return (new DateTimeImmutable('@' . $from))->modify("+{$months} months")->getTimestamp();
    }

    /**
     * Check that a user can be the service user of a client: of a new one, or of $client when its token is renewed.
     *
     * Not allowed: whoever is doing it, an administrator, the guest, a suspended, deleted or unconfirmed user, the
     * authentication "No login" and, where the core refuses the web services of a disabled authentication (5.3,
     * \core_auth\validate_user), a disabled one. Nor a user whose profile is not complete (name, surname, email or a
     * required profile field): require_login() of each function of the web service refuses its token with
     * usernotfullysetup.
     *
     * @param int $userid User
     * @param client|null $client The client the user already belongs to, when its token is renewed
     * @return stdClass The user
     * @throws moodle_exception origin_client_usernotallowed, origin_client_userincomplete or origin_client_userinuse
     *                          (the user of another client)
     */
    public static function require_allowed_user(int $userid, ?client $client = null): stdClass {
        global $DB, $USER;
        $user = $userid > 0 ? $DB->get_record('user', ['id' => $userid]) : null;
        if (
            !$user || $user->deleted || $user->suspended || !$user->confirmed || isguestuser($user) || is_siteadmin($user)
            || (int)$user->id === (int)$USER->id || $user->auth === 'nologin' || !self::is_auth_allowed((string)$user->auth)
        ) {
            throw new moodle_exception('origin_client_usernotallowed', share::COMPONENT);
        }
        if (user_not_fully_set_up($user, true)) {
            throw new moodle_exception('origin_client_userincomplete', share::COMPONENT);
        }
        $owner = self::get_by_userid($userid);
        if ($owner && (!$client || (int)$owner->get('id') !== (int)$client->get('id'))) {
            throw new moodle_exception('origin_client_userinuse', share::COMPONENT);
        }
        return $user;
    }

    /**
     * Take the role of the client sites from a service user that is no longer the user of any client that is not
     * revoked. A suspended client keeps it, so it can be reactivated.
     *
     * @param int $userid Service user (0 does nothing)
     * @return void
     */
    public static function unassign_role_if_unused(int $userid): void {
        $role = site_setup::get_role();
        if ($userid <= 0 || !$role) {
            return;
        }
        $inuse = client::count_records_select(
            'userid = :userid AND status <> :revoked',
            ['userid' => $userid, 'revoked' => client::STATUS_REVOKED]
        );
        if (!$inuse) {
            role_unassign((int)$role->id, $userid, context_system::instance()->id);
        }
    }

    /**
     * Whether a user with an authentication method can use the web services. From 5.3 the core refuses the disabled
     * ones (\core_auth\validate_user::validate_auth_not_disabled()); before, only "No login".
     *
     * @param string $auth Authentication method of the user
     * @return bool
     */
    public static function is_auth_allowed(string $auth): bool {
        if (!class_exists(\core_auth\validate_user::class)) {
            return true;
        }
        return is_enabled_auth($auth);
    }

    /**
     * Last time each client read the catalogue: the latest access of its current and previous tokens.
     *
     * @param client[] $clients Clients
     * @return int[] Keyed by client id; those that never did are left out
     */
    private static function get_last_access(array $clients): array {
        global $DB;
        $bytoken = [];
        foreach ($clients as $client) {
            foreach ([$client->get('tokenid'), $client->get('prevtokenid')] as $tokenid) {
                if ($tokenid) {
                    $bytoken[(int)$tokenid] = (int)$client->get('id');
                }
            }
        }
        if (!$bytoken) {
            return [];
        }
        $access = [];
        foreach ($DB->get_records_list('external_tokens', 'id', array_keys($bytoken), '', 'id, lastaccess') as $token) {
            $clientid = $bytoken[(int)$token->id];
            $access[$clientid] = max($access[$clientid] ?? 0, (int)$token->lastaccess);
        }
        return array_filter($access);
    }

    /**
     * Rules that include something, by client and type: «3 categories · 11 courses».
     *
     * @param int[] $clientids Clients
     * @return array[] Count keyed by client id and item type
     */
    private static function count_rules(array $clientids): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($clientids, SQL_PARAMS_NAMED, 'rcl');
        $counts = [];
        $records = $DB->get_recordset_select(
            client_filter::TABLE,
            "clientid {$insql} AND included = :included",
            $params + ['included' => client_filter::INCLUDED],
            '',
            'id, clientid, itemtype'
        );
        foreach ($records as $record) {
            $counts[(int)$record->clientid][$record->itemtype] = ($counts[(int)$record->clientid][$record->itemtype] ?? 0) + 1;
        }
        $records->close();
        return $counts;
    }

    /**
     * FROM and WHERE of the course views of the learners of some registrations since a time, through the index
     * course-time of the standard log.
     *
     * @param int[] $registrationids Registrations
     * @param int $since Unix time
     * @return array [sql, params], ending in a WHERE that can take more conditions with AND
     */
    private static function launches_from(array $registrationids, int $since): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($registrationids, SQL_PARAMS_NAMED, 'lfreg');
        return [
            "FROM {enrol_lti_users} lu
              JOIN {enrol_lti_deployment} d ON d.id = lu.ltideploymentid
              JOIN {enrol_lti_tools} elt ON elt.id = lu.toolid
              JOIN {enrol} e ON e.id = elt.enrolid
              JOIN {logstore_standard_log} l ON l.courseid = e.courseid AND l.anonymous = 0
                   AND l.timecreated >= :lfsince AND l.userid = lu.userid AND l.eventname = :lfevent
             WHERE d.platformid {$insql}",
            $params + ['lfsince' => $since, 'lfevent' => self::EVENT_COURSE_VIEWED],
        ];
    }

    /**
     * The weeks of the launches by week, at zero.
     *
     * @param int $now Unix time
     * @return array[] ACTIVITY_WEEKS items with start (Unix time) and launches, the oldest first
     */
    private static function empty_weeks(int $now): array {
        $start = $now - self::ACTIVITY_WEEKS * WEEKSECS;
        $weeks = [];
        for ($i = 0; $i < self::ACTIVITY_WEEKS; $i++) {
            $weeks[$i] = ['start' => $start + $i * WEEKSECS, 'launches' => 0];
        }
        return $weeks;
    }

    /**
     * The external service, which must exist.
     *
     * @return stdClass
     * @throws moodle_exception origin_client_noservice
     */
    private static function require_service(): stdClass {
        $service = site_setup::get_service();
        if (!$service) {
            throw new moodle_exception('origin_client_noservice', share::COMPONENT);
        }
        return $service;
    }

    /**
     * A revoked client cannot change any more.
     *
     * @param client $client The client
     * @return void
     * @throws moodle_exception origin_client_revoked
     */
    private static function require_not_revoked(client $client): void {
        if ((int)$client->get('status') === client::STATUS_REVOKED) {
            throw new moodle_exception('origin_client_revoked', share::COMPONENT);
        }
    }

    /**
     * Create a token of the service and keep only its id and last characters.
     *
     * generate_token() leaves the id in $SESSION->webservicenewlycreatedtoken, so the token page of the core would show
     * the token again: it is removed at once.
     *
     * @param stdClass $service The external service
     * @param int $userid Service user
     * @param int $validuntil Expiry, 0 without one
     * @param string $iprestriction IP restriction, or empty
     * @param string $clientname Name of the client, for the name of the token
     * @return stdClass token (in full, only for the kit), id and hint
     */
    private static function generate_token(
        stdClass $service,
        int $userid,
        int $validuntil,
        string $iprestriction,
        string $clientname
    ): stdClass {
        global $DB, $SESSION;
        $name = core_text::substr(get_string('origin_client_tokenname', share::COMPONENT, $clientname), 0, 255);
        $token = \core_external\util::generate_token(
            EXTERNAL_TOKEN_PERMANENT,
            $service,
            $userid,
            context_system::instance(),
            $validuntil,
            $iprestriction,
            $name
        );
        unset($SESSION->webservicenewlycreatedtoken);
        $id = (int)$DB->get_field('external_tokens', 'id', ['token' => $token], MUST_EXIST);
        return (object)['token' => $token, 'id' => $id, 'hint' => core_text::substr($token, -4)];
    }

    /**
     * Delete a token.
     *
     * @param int $tokenid Id of the token
     * @return void
     */
    private static function delete_token(int $tokenid): void {
        global $CFG;
        require_once($CFG->dirroot . '/webservice/lib.php');
        (new \webservice())->delete_user_ws_token($tokenid);
    }

    /**
     * Create the service user of a new client: a manual account without a password that can be used, named
     * «Tresipunt Market · <client>».
     *
     * The password is AUTH_PASSWORD_NOT_CACHED and no hash is written (create_user(..., false)), so no password
     * validates for it: nobody can log in as the service user nor get a token with login/token.php. Its token, created
     * by the provider, works. The authentication stays manual: from 5.3 the core refuses the web services of a
     * disabled one, and "webservice" is disabled by default.
     *
     * Its profile is complete, or require_login() of each function of the web service would refuse the token
     * (usernotfullysetup): an email that reaches nobody (get_service_email()) and emailstop, so Moodle does not even
     * try to write to it.
     *
     * @param string $clientname Name of the client
     * @return int Id of the user
     */
    private static function create_service_user(string $clientname): int {
        global $CFG, $DB;
        $slug = preg_replace('/[^a-z0-9]+/', '', core_text::strtolower(core_text::specialtoascii($clientname)));
        $base = self::USERNAME_PREFIX . (core_text::substr((string)$slug, 0, 40) ?: 'client');
        $username = $base;
        for ($n = 2; $DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]); $n++) {
            $username = $base . $n;
        }
        $user = (object)[
            'username' => $username,
            'auth' => 'manual',
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
            'firstname' => self::SERVICE_FIRSTNAME,
            'lastname' => core_text::substr($clientname, 0, 100),
            'email' => self::get_service_email($username),
            'emailstop' => 1,
            // No password at all: the account only works with its token.
            'password' => AUTH_PASSWORD_NOT_CACHED,
        ];
        if (method_exists(\core\user::class, 'create_user')) {
            return (int)\core\user::create_user($user, false);
        }
        require_once($CFG->dirroot . '/user/lib.php');
        return (int)user_create_user($user, false);
    }

    /**
     * Email of a service user created by Tresipunt Market: <username>@<host of the site>.invalid, both cleaned to
     * letters, digits and hyphens. tmarket_campusnorte on campus.example.org gets
     * tmarket-campusnorte@campus.example.org.invalid.
     *
     * The domain .invalid is reserved (RFC 2606, RFC 6761) and never resolves: no message reaches anyone, and nobody
     * can get a password reset for the account. validate_email() of 4.5, 5.1 and 5.3 (PHPMailer, FILTER_VALIDATE_EMAIL)
     * accepts it. It is unique, case-insensitively, among the users of the site, as the profile form of the core asks
     * when allowaccountssameemail is off: a number is added if another user has it. A host that does not make a valid
     * domain, or a long one, gives way to EMAIL_FALLBACK_DOMAIN.
     *
     * @param string $username Username of the service user
     * @param int $userid Id of the service user, so its own email does not count; 0 for a new one
     * @return string
     */
    public static function get_service_email(string $username, int $userid = 0): string {
        global $CFG, $DB;
        $clean = static fn(string $value): string =>
            trim((string)preg_replace('/[^a-z0-9]+/', '-', core_text::strtolower($value)), '-');
        $local = rtrim(core_text::substr($clean($username), 0, self::EMAIL_LOCAL_MAX), '-') ?: 'tmarket';
        $labels = array_filter(array_map($clean, explode('.', (string)parse_url($CFG->wwwroot, PHP_URL_HOST))), 'strlen');
        $domain = implode('.', $labels ?: ['localhost']) . '.' . self::EMAIL_TLD;
        if (strlen($local . '@' . $domain) > self::EMAIL_MAX || !validate_email($local . '@' . $domain)) {
            $domain = self::EMAIL_FALLBACK_DOMAIN;
        }
        $select = $DB->sql_equal('email', ':email', false) . ' AND mnethostid = :mnethostid AND id <> :userid';
        $params = ['mnethostid' => $CFG->mnet_localhost_id, 'userid' => $userid];
        $email = $local . '@' . $domain;
        for ($n = 2; $DB->record_exists_select('user', $select, ['email' => $email] + $params); $n++) {
            $email = $local . '-' . $n . '@' . $domain;
        }
        return $email;
    }

    /**
     * Check and tidy the IP restriction: addresses or ranges separated by commas, as the core accepts them.
     *
     * @param string $value What was typed
     * @return string Empty for none
     * @throws moodle_exception origin_client_invalidip
     */
    private static function clean_iprestriction(string $value): string {
        $parts = array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
        foreach ($parts as $part) {
            if (!preg_match('/^[0-9a-f:.\/\-]+$/i', $part)) {
                throw new moodle_exception('origin_client_invalidip', share::COMPONENT);
            }
        }
        $clean = implode(',', $parts);
        if (core_text::strlen($clean) > 255) {
            throw new moodle_exception('origin_client_invalidip', share::COMPONENT);
        }
        return $clean;
    }

    /**
     * The address of a client, or null.
     *
     * @param string $value What was typed
     * @return string|null
     */
    private static function clean_url(string $value): ?string {
        $value = trim(clean_param(trim($value), PARAM_URL));
        return $value === '' ? null : core_text::substr($value, 0, 1333);
    }

    /**
     * A free text of a client (the contact), or null.
     *
     * @param string $value What was typed
     * @return string|null
     */
    private static function clean_text(string $value): ?string {
        $value = trim(clean_param($value, PARAM_TEXT));
        return $value === '' ? null : core_text::substr($value, 0, 255);
    }

    /**
     * Check that every excluded category or course is inside an included category.
     *
     * @param stdClass[] $rules Rules, clean
     * @return void
     * @throws moodle_exception origin_scope_invalidexclude
     */
    private static function require_valid_exclusions(array $rules): void {
        global $DB;
        $included = [];
        $excluded = [];
        foreach ($rules as $rule) {
            if ($rule->included === client_filter::INCLUDED && $rule->itemtype === client_filter::ITEM_CATEGORY) {
                $included[] = $rule->itemid;
            } else if ($rule->included === client_filter::EXCLUDED) {
                $excluded[] = $rule;
            }
        }
        if (!$excluded) {
            return;
        }
        $courseids = [];
        foreach ($excluded as $rule) {
            if ($rule->itemtype === client_filter::ITEM_COURSE) {
                $courseids[] = $rule->itemid;
            }
        }
        $coursecategories = $courseids ? $DB->get_records_list('course', 'id', $courseids, '', 'id, category') : [];
        $categoryids = array_merge(
            array_map(static fn($r) => $r->itemid, array_filter($excluded, static fn($r) => $r->itemtype === 'category')),
            array_map(static fn($c) => (int)$c->category, $coursecategories)
        );
        $paths = $categoryids ? $DB->get_records_list('course_categories', 'id', array_unique($categoryids), '', 'id, path') : [];
        foreach ($excluded as $rule) {
            if ($rule->itemtype === client_filter::ITEM_CATEGORY) {
                // Strictly below an included one: the categories above it, not itself.
                $above = array_slice(self::path_ids($paths[$rule->itemid]->path ?? ''), 0, -1);
            } else {
                $above = self::path_ids($paths[(int)($coursecategories[$rule->itemid]->category ?? 0)]->path ?? '');
            }
            if (!array_intersect($above, $included)) {
                throw new moodle_exception('origin_scope_invalidexclude', share::COMPONENT);
            }
        }
    }

    /**
     * Ids of a category path ("/1/5/7").
     *
     * @param string $path Path
     * @return int[]
     */
    private static function path_ids(string $path): array {
        return array_values(array_map('intval', array_filter(explode('/', $path), 'strlen')));
    }
}
