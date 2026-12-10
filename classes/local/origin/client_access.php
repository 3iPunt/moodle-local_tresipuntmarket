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
use moodle_exception;
use stdClass;

/**
 * The access of each client site, link by link: what its token goes through before the catalogue answers, and what
 * "Review and repair" puts back on its own.
 *
 * The core refuses the token at the first link that fails: the token itself (webservice::authenticate_user()), the
 * web service and its authorised users, the service user (deleted, unconfirmed, suspended, "No login" or a disabled
 * authentication), the permissions of the REST server and of the functions and, in require_login() of each function,
 * a profile that is not complete (usernotfullysetup). Only the clients that are not revoked are looked at.
 *
 * "Review and repair" (site_setup, step "clients") puts back what needs no decision: the role of the client sites,
 * the web service turned on with the user authorised if it only admits some, and the profile of the service users
 * created by Tresipunt Market (client_manager::get_service_email() and emailstop). The rest is shown with its fix and
 * left as it is: a token expired, deleted or of another service (Renew), a user deleted, suspended or chosen by hand.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client_access {
    /** @var string[] Links of the chain, in the order they are said. */
    public const LINKS = [
        'user', 'suspended', 'auth', 'profile', 'role', 'capabilities', 'token', 'ip', 'service', 'authorised',
    ];

    /**
     * The clients that are not revoked and have some link that fails, by name.
     *
     * @return array[] Keyed by client id: client (client) and problems (see get_problems())
     */
    public static function find_problems(): array {
        if (!share::is_origin_installed()) {
            return [];
        }
        $clients = client::get_records_select('status <> :revoked', ['revoked' => client::STATUS_REVOKED], 'name ASC, id ASC');
        return self::evaluate($clients);
    }

    /**
     * The links that fail for a client; none for a revoked one.
     *
     * @param client $client The client
     * @return array[] Keyed by link (LINKS), in their order, each with string (id of the string that says it, with
     *                 the prefix origin_access_), a (its parameter) and fixable (bool: "Review and repair" puts it
     *                 back)
     */
    public static function get_problems(client $client): array {
        if ((int)$client->get('status') === client::STATUS_REVOKED) {
            return [];
        }
        return self::evaluate([$client])[(int)$client->get('id')]['problems'] ?? [];
    }

    /**
     * Whether "Review and repair" has something to put back: the step "clients" of site_setup is fine without it.
     *
     * @return bool
     */
    public static function has_fixable(): bool {
        foreach (self::find_problems() as $item) {
            if (self::count_fixable($item['problems'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Put back what needs no decision, for every client that is not revoked.
     *
     * @return void
     * @throws moodle_exception origin_step_clients_failed, with the clients and what is still missing
     */
    public static function repair(): void {
        $items = array_filter(self::find_problems(), static fn(array $item) => self::count_fixable($item['problems']) > 0);
        if (!$items) {
            return;
        }
        $service = site_setup::get_service();
        $role = site_setup::get_role();
        $system = context_system::instance();
        foreach ($items as $item) {
            $client = $item['client'];
            $problems = $item['problems'];
            // A service off is fixed once for all the clients: the same record.
            if (!empty($problems['service']['fixable']) && $service && !$service->enabled) {
                self::enable_service($service);
            }
            $user = \core\user::get_user((int)$client->get('userid'));
            if (!$user || $user->deleted) {
                continue;
            }
            if (!empty($problems['profile']['fixable'])) {
                self::complete_profile($user, $client);
            }
            if (!empty($problems['role']['fixable']) && $role) {
                role_assign((int)$role->id, (int)$user->id, $system->id);
            }
            if (!empty($problems['authorised']['fixable']) && $service) {
                self::authorise($service, (int)$user->id);
            }
        }

        $left = array_filter(self::find_problems(), static fn(array $item) => self::count_fixable($item['problems']) > 0);
        if ($left) {
            $texts = array_map(static fn(array $item) => self::describe($item['client'], $item['problems']), $left);
            throw new moodle_exception('origin_step_clients_failed', share::COMPONENT, '', implode(' ', $texts));
        }
    }

    /**
     * What is left for a decision of the administrator, in a sentence for the result of "Review and repair".
     *
     * @return string Empty when nothing is left
     */
    public static function describe_pending(): string {
        $texts = [];
        foreach (self::find_problems() as $item) {
            $texts[] = self::describe($item['client'], $item['problems']);
        }
        return $texts ? get_string('origin_step_clients_pending', share::COMPONENT, implode(' ', $texts)) : '';
    }

    /**
     * One client and the links that fail, in a sentence: «Campus Norte»: its token expired on 3 March 2027….
     *
     * @param client $client The client
     * @param array[] $problems What get_problems() returns for it
     * @return string Plain text, to escape where it is shown as HTML
     */
    public static function describe(client $client, array $problems): string {
        $messages = [];
        foreach ($problems as $problem) {
            $messages[] = get_string('origin_access_' . $problem['string'], share::COMPONENT, $problem['a']);
        }
        return get_string('origin_access_client', share::COMPONENT, (object)[
            'client' => $client->get_plain_name(),
            'problems' => implode('; ', $messages),
        ]);
    }

    /**
     * How many of the links that fail "Review and repair" puts back.
     *
     * @param array[] $problems What get_problems() returns
     * @return int
     */
    public static function count_fixable(array $problems): int {
        return count(array_filter($problems, static fn(array $problem) => !empty($problem['fixable'])));
    }

    /**
     * The links that fail for some clients, with what they share read once.
     *
     * @param client[] $clients Clients
     * @return array[] Keyed by client id, only those with some link that fails: client and problems
     */
    private static function evaluate(array $clients): array {
        global $DB;
        if (!$clients) {
            return [];
        }
        $service = site_setup::get_service();
        $role = site_setup::get_role();
        $system = context_system::instance();
        $userids = array_values(array_unique(array_map(static fn(client $c) => (int)$c->get('userid'), $clients)));
        $users = $DB->get_records_list('user', 'id', $userids);
        $tokenids = array_values(array_filter(array_map(static fn(client $c) => (int)$c->get('tokenid'), $clients)));
        $tokens = $tokenids ? $DB->get_records_list(
            'external_tokens',
            'id',
            $tokenids,
            '',
            'id, userid, externalserviceid, validuntil, iprestriction'
        ) : [];
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'acu');
        $withrole = !$role ? [] : array_flip(array_map('intval', $DB->get_fieldset_select(
            'role_assignments',
            'userid',
            "roleid = :roleid AND contextid = :contextid AND userid {$insql}",
            $params + ['roleid' => $role->id, 'contextid' => $system->id]
        )));
        $authorised = [];
        if ($service && $service->restrictedusers) {
            $records = $DB->get_records_select(
                'external_services_users',
                "externalserviceid = :serviceid AND userid {$insql}",
                $params + ['serviceid' => $service->id],
                '',
                'id, userid, validuntil'
            );
            foreach ($records as $record) {
                $authorised[(int)$record->userid] = $record;
            }
        }
        $shared = (object)[
            'service' => $service,
            'role' => $role,
            'system' => $system,
            'now' => di::get(clock::class)->time(),
        ];

        $result = [];
        foreach ($clients as $client) {
            $userid = (int)$client->get('userid');
            $problems = self::check(
                $client,
                $users[$userid] ?? null,
                $tokens[(int)$client->get('tokenid')] ?? null,
                isset($withrole[$userid]),
                $authorised[$userid] ?? null,
                $shared
            );
            if ($problems) {
                $result[(int)$client->get('id')] = ['client' => $client, 'problems' => $problems];
            }
        }
        return $result;
    }

    /**
     * The links that fail for one client.
     *
     * @param client $client The client
     * @param stdClass|null $user Its service user, if it exists
     * @param stdClass|null $token Its token, if it exists
     * @param bool $hasrole Whether the user has the role of the client sites in the system
     * @param stdClass|null $authorisation The user among the authorised users of the service, if it only admits some
     * @param stdClass $shared service and role (records or null), system (context) and now (Unix time)
     * @return array[] See get_problems()
     */
    private static function check(
        client $client,
        ?stdClass $user,
        ?stdClass $token,
        bool $hasrole,
        ?stdClass $authorisation,
        stdClass $shared
    ): array {
        $problems = [];
        $problem = static fn(string $string, bool $fixable = false, $a = null): array =>
            ['string' => $string, 'a' => $a, 'fixable' => $fixable];
        $service = $shared->service;

        if (!$user || $user->deleted || !$user->confirmed) {
            $problems['user'] = $problem('user');
        } else {
            if ($user->suspended) {
                $problems['suspended'] = $problem('suspended');
            }
            if ($user->auth === 'nologin' || !client_manager::is_auth_allowed((string)$user->auth)) {
                $problems['auth'] = $problem('auth', false, $user->auth);
            }
            if (user_not_fully_set_up($user, true)) {
                $problems['profile'] = $problem('profile', self::can_complete_profile($user, $client));
            }
            if (!$hasrole) {
                // The step "role" of "Review and repair" creates the role before.
                $rolename = $shared->role ? role_get_name($shared->role, $shared->system) :
                    get_string('origin_role_name', share::COMPONENT);
                $problems['role'] = $problem('role', true, $rolename);
            } else {
                $missing = self::get_missing_capabilities($user, $service, $shared->system);
                if ($missing) {
                    $problems['capabilities'] = $problem('capabilities', false, implode(', ', $missing));
                }
            }
        }

        if (!$token) {
            $problems['token'] = $problem('token_missing');
        } else if (
            ($service && (int)$token->externalserviceid !== (int)$service->id)
            || (int)$token->userid !== (int)$client->get('userid')
        ) {
            $problems['token'] = $problem('token_other');
        } else if ($token->validuntil && (int)$token->validuntil < $shared->now) {
            $date = userdate((int)$token->validuntil, get_string('strftimedate', 'langconfig'));
            $problems['token'] = $problem('token_expired', false, $date);
        } else if (trim((string)$token->iprestriction) !== trim((string)$client->get('iprestriction'))) {
            $none = get_string('none');
            $problems['ip'] = $problem('ip', false, (object)[
                'token' => trim((string)$token->iprestriction) ?: $none,
                'client' => trim((string)$client->get('iprestriction')) ?: $none,
            ]);
        }

        if (!$service || !$service->enabled) {
            // Without the service, "Review and repair" says so in its step "service": the plugin must be upgraded.
            $problems['service'] = $problem('service', (bool)$service);
        }
        // Also with the service off, so that "Review and repair" leaves both right at once.
        if ($service && $service->restrictedusers && $user && !$user->deleted) {
            if (!$authorisation) {
                $problems['authorised'] = $problem('authorised', true);
            } else if ($authorisation->validuntil && (int)$authorisation->validuntil < $shared->now) {
                $problems['authorised'] = $problem('authorised');
            }
        }

        return $problems;
    }

    /**
     * Whether "Review and repair" can complete the profile: only of a user created by Tresipunt Market, and only its
     * name, surname or email. Required profile fields and an email over the bounce threshold need a decision.
     *
     * @param stdClass $user The service user
     * @param client $client Its client
     * @return bool
     */
    private static function can_complete_profile(stdClass $user, client $client): bool {
        if (!$client->get('usercreated')) {
            return false;
        }
        return trim((string)$user->firstname) === '' || trim((string)$user->lastname) === '' || trim((string)$user->email) === '';
    }

    /**
     * Permissions the service user lacks in the system: those of the role of the client sites and the one the
     * service requires, if any.
     *
     * @param stdClass $user The service user
     * @param stdClass|null $service The web service, if it exists
     * @param context_system $system System context
     * @return string[] Capabilities
     */
    private static function get_missing_capabilities(stdClass $user, ?stdClass $service, context_system $system): array {
        $capabilities = site_setup::ROLE_CAPABILITIES;
        if ($service && !empty($service->requiredcapability)) {
            $capabilities[] = (string)$service->requiredcapability;
        }
        return array_values(array_filter(
            array_unique($capabilities),
            static fn(string $capability) => !has_capability($capability, $system, $user)
        ));
    }

    /**
     * Complete the profile of a service user created by Tresipunt Market: its name and surname if they are empty,
     * an email that reaches nobody if it has none, and emailstop.
     *
     * @param stdClass $user The service user
     * @param client $client Its client
     * @return void
     */
    private static function complete_profile(stdClass $user, client $client): void {
        global $CFG;
        $update = (object)['id' => (int)$user->id, 'emailstop' => 1];
        if (trim((string)$user->firstname) === '') {
            $update->firstname = client_manager::SERVICE_FIRSTNAME;
        }
        if (trim((string)$user->lastname) === '') {
            $update->lastname = core_text::substr((string)$client->get('name'), 0, 100);
        }
        if (trim((string)$user->email) === '') {
            $update->email = client_manager::get_service_email((string)$user->username, (int)$user->id);
        }
        if (method_exists(\core\user::class, 'update_user')) {
            \core\user::update_user($update, false);
            return;
        }
        require_once($CFG->dirroot . '/user/lib.php');
        user_update_user($update, false);
    }

    /**
     * Turn on the web service, as site_setup does in its step "service" (which also opens it to every user).
     *
     * @param stdClass $service The web service
     * @return void
     */
    private static function enable_service(stdClass $service): void {
        global $CFG;
        require_once($CFG->dirroot . '/webservice/lib.php');
        $service->enabled = 1;
        (new \webservice())->update_external_service($service);
        \core\event\webservice_service_updated::create(['objectid' => $service->id])->trigger();
    }

    /**
     * Authorise the service user in a web service that only admits some users, without expiry.
     *
     * @param stdClass $service The web service
     * @param int $userid The service user
     * @return void
     */
    private static function authorise(stdClass $service, int $userid): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/webservice/lib.php');
        if ($DB->record_exists('external_services_users', ['externalserviceid' => $service->id, 'userid' => $userid])) {
            return;
        }
        (new \webservice())->add_ws_authorised_user((object)[
            'externalserviceid' => (int)$service->id,
            'userid' => $userid,
            'iprestriction' => null,
            'validuntil' => 0,
        ]);
    }
}
