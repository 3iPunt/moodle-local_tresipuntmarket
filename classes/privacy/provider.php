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

/**
 * Privacy API provider for local_tresipuntmarket.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tresipuntmarket\privacy;

use context;
use context_system;
use core\clock;
use core\di;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\lti_registration;
use local_tresipuntmarket\local\origin\share;

/**
 * Privacy provider.
 *
 * The plugin keeps who imported each course (usage), who caused each error of the error log, who last changed each
 * catalogue and, as a catalogue provider, the client sites: the service user of each one (a person if an existing
 * user was chosen), its contact (free text) and who last changed it. Everything is site data, so it is reported in
 * the system context. On deletion:
 * - the error log rows of the user are deleted: they are only useful for diagnosis;
 * - the usage rows and the catalogues keep existing (they are site statistics and configuration), without the user;
 * - a client whose service user is deleted is revoked: without a user there is no access. Its row stays, without the
 *   user and the contact, and so do its scope rules, which have no personal data;
 * - the clients changed by the user keep existing, without the user.
 *
 * The connectors read external catalogues without sending user data, and the activities are standard mod_lti
 * activities, whose privacy is declared by mod_lti. As a provider, the plugin sends the client sites the offered
 * courses and the identity of the site, never data of a user; the learners that arrive by LTI are enrol_lti's.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string Usage table. */
    private const TABLE_IMPORT = 'local_tresipuntmarket_import';

    /** @var string Error log table. */
    private const TABLE_ERRORLOG = 'local_tresipuntmarket_errorlog';

    /** @var string Catalogue table. */
    private const TABLE_CATALOG = 'local_tresipuntmarket_catalog';

    /** @var string Client site table (catalogue provider). */
    private const TABLE_CLIENT = 'local_tresipuntmarket_client';

    /**
     * Personal data stored by the plugin.
     *
     * @param collection $collection Collection to add to
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(self::TABLE_IMPORT, [
            'catalogid' => 'privacy:metadata:import:catalogid',
            'contentid' => 'privacy:metadata:import:contentid',
            'courseid' => 'privacy:metadata:import:courseid',
            'userid' => 'privacy:metadata:import:userid',
            'timecreated' => 'privacy:metadata:import:timecreated',
        ], 'privacy:metadata:import');

        $collection->add_database_table(self::TABLE_ERRORLOG, [
            'catalogid' => 'privacy:metadata:errorlog:catalogid',
            'type' => 'privacy:metadata:errorlog:type',
            'message' => 'privacy:metadata:errorlog:message',
            'details' => 'privacy:metadata:errorlog:details',
            'userid' => 'privacy:metadata:errorlog:userid',
            'timecreated' => 'privacy:metadata:errorlog:timecreated',
        ], 'privacy:metadata:errorlog');

        $collection->add_database_table(self::TABLE_CATALOG, [
            'name' => 'privacy:metadata:catalog:name',
            'usermodified' => 'privacy:metadata:catalog:usermodified',
            'timemodified' => 'privacy:metadata:catalog:timemodified',
        ], 'privacy:metadata:catalog');

        $collection->add_database_table(self::TABLE_CLIENT, [
            'name' => 'privacy:metadata:client:name',
            'url' => 'privacy:metadata:client:url',
            'contact' => 'privacy:metadata:client:contact',
            'userid' => 'privacy:metadata:client:userid',
            'status' => 'privacy:metadata:client:status',
            'timeexpires' => 'privacy:metadata:client:timeexpires',
            'usermodified' => 'privacy:metadata:client:usermodified',
            'timecreated' => 'privacy:metadata:client:timecreated',
            'timemodified' => 'privacy:metadata:client:timemodified',
        ], 'privacy:metadata:client');

        return $collection;
    }

    /**
     * Contexts with data of a user: the system context if any table has a row of theirs.
     *
     * @param int $userid User id
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::user_has_data($userid)) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist Users to fill
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        if (!$userlist->get_context() instanceof context_system) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::TABLE_IMPORT . '} WHERE userid > 0', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::TABLE_ERRORLOG . '} WHERE userid > 0', []);
        $userlist->add_from_sql(
            'usermodified',
            'SELECT usermodified FROM {' . self::TABLE_CATALOG . '} WHERE usermodified > 0',
            []
        );
        $userlist->add_from_sql('userid', 'SELECT userid FROM {' . self::TABLE_CLIENT . '} WHERE userid > 0', []);
        $userlist->add_from_sql(
            'usermodified',
            'SELECT usermodified FROM {' . self::TABLE_CLIENT . '} WHERE usermodified > 0',
            []
        );
    }

    /**
     * Export the data of a user.
     *
     * @param approved_contextlist $contextlist Approved contexts
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        if (!self::includes_system_context($contextlist)) {
            return;
        }
        $userid = (int)$contextlist->get_user()->id;
        $context = context_system::instance();
        $root = get_string('pluginname', 'local_tresipuntmarket');

        $imports = $DB->get_records(self::TABLE_IMPORT, ['userid' => $userid], 'timecreated, id');
        if ($imports) {
            $data = array_values(array_map(static fn($row): array => [
                'catalogid' => (int)$row->catalogid,
                'contentid' => $row->contentid,
                'courseid' => (int)$row->courseid,
                'timecreated' => transform::datetime($row->timecreated),
            ], $imports));
            writer::with_context($context)->export_data(
                [$root, get_string('privacy:path:imports', 'local_tresipuntmarket')],
                (object)['imports' => $data]
            );
        }

        $errors = $DB->get_records(self::TABLE_ERRORLOG, ['userid' => $userid], 'timecreated, id');
        if ($errors) {
            $data = array_values(array_map(static fn($row): array => [
                'catalogid' => $row->catalogid === null ? null : (int)$row->catalogid,
                'type' => $row->type,
                'message' => $row->message,
                'details' => $row->details === null ? null : json_decode((string)$row->details, true),
                'timecreated' => transform::datetime($row->timecreated),
            ], $errors));
            writer::with_context($context)->export_data(
                [$root, get_string('privacy:path:errors', 'local_tresipuntmarket')],
                (object)['errors' => $data]
            );
        }

        $catalogs = $DB->get_records(self::TABLE_CATALOG, ['usermodified' => $userid], 'id', 'id, name, timemodified');
        if ($catalogs) {
            $data = array_values(array_map(static fn($row): array => [
                'name' => format_string($row->name, true, ['context' => $context]),
                'timemodified' => transform::datetime($row->timemodified),
            ], $catalogs));
            writer::with_context($context)->export_data(
                [$root, get_string('privacy:path:catalogs', 'local_tresipuntmarket')],
                (object)['catalogs' => $data]
            );
        }

        self::export_clients($userid, $root);
    }

    /**
     * Export the client sites of a user: those whose service user they are (with the contact, the state and the
     * expiry of the access) and those they changed last (only the name and when). Never the token nor its last
     * characters.
     *
     * @param int $userid User id
     * @param string $root Name of the plugin, first part of the path
     * @return void
     */
    private static function export_clients(int $userid, string $root): void {
        global $DB;

        $records = $DB->get_records_select(
            self::TABLE_CLIENT,
            'userid = :userid OR usermodified = :usermodified',
            ['userid' => $userid, 'usermodified' => $userid],
            'id'
        );
        if (!$records) {
            return;
        }
        $data = [];
        foreach ($records as $record) {
            $client = new client(0, $record);
            $isserviceuser = (int)$record->userid === $userid;
            $row = [
                'name' => $client->get_formatted_name(),
                'serviceuser' => transform::yesno($isserviceuser),
                'lastchangedby' => transform::yesno((int)$record->usermodified === $userid),
            ];
            if ($isserviceuser) {
                $expires = (int)$record->timeexpires;
                $row += [
                    'url' => $record->url,
                    'contact' => $record->contact,
                    'state' => get_string('origin_state_' . $client->get_state(), share::COMPONENT),
                    'expires' => $expires
                        ? transform::datetime($expires)
                        : get_string('origin_expiry_never', share::COMPONENT),
                    'timecreated' => transform::datetime($record->timecreated),
                ];
            }
            $row['timemodified'] = transform::datetime($record->timemodified);
            $data[] = $row;
        }
        writer::with_context(context_system::instance())->export_data(
            [$root, get_string('privacy:path:clients', 'local_tresipuntmarket')],
            (object)['clients' => $data]
        );
    }

    /**
     * Delete the data of every user in a context.
     *
     * @param context $context Context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;

        if (!$context instanceof context_system) {
            return;
        }
        $DB->delete_records_select(self::TABLE_ERRORLOG, 'userid > 0');
        $DB->set_field_select(self::TABLE_IMPORT, 'userid', 0, 'userid > 0');
        $DB->set_field_select(self::TABLE_CATALOG, 'usermodified', 0, 'usermodified > 0');
        self::revoke_clients('userid > 0', []);
        $DB->set_field_select(self::TABLE_CLIENT, 'contact', null, 'contact IS NOT NULL');
        $DB->set_field_select(self::TABLE_CLIENT, 'usermodified', 0, 'usermodified > 0');
    }

    /**
     * Delete the data of a user.
     *
     * @param approved_contextlist $contextlist Approved contexts
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (!self::includes_system_context($contextlist)) {
            return;
        }
        self::delete_users([(int)$contextlist->get_user()->id]);
    }

    /**
     * Delete the data of several users in a context.
     *
     * @param approved_userlist $userlist Approved users
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if (!$userlist->get_context() instanceof context_system) {
            return;
        }
        self::delete_users(array_map('intval', $userlist->get_userids()));
    }

    /**
     * Delete the error log rows of some users and remove them from the usage rows, the catalogues and the clients.
     *
     * @param int[] $userids User ids
     * @return void
     */
    private static function delete_users(array $userids): void {
        global $DB;

        if (!$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->delete_records_select(self::TABLE_ERRORLOG, "userid {$insql}", $params);
        $DB->set_field_select(self::TABLE_IMPORT, 'userid', 0, "userid {$insql}", $params);
        $DB->set_field_select(self::TABLE_CATALOG, 'usermodified', 0, "usermodified {$insql}", $params);
        self::revoke_clients("userid {$insql}", $params);
        $DB->set_field_select(self::TABLE_CLIENT, 'usermodified', 0, "usermodified {$insql}", $params);
    }

    /**
     * Revoke the clients whose service user loses their data, and leave them without the user and the contact.
     *
     * Without a user there is no access, so it is what client_manager::revoke() does, without its event (the deletion
     * is recorded by the privacy request):
     * - the tokens of the service "Tresipunt Market" of the user are deleted, the client's and any other one. With the
     *   user out of the row, client_filter would take one that survived for a token without a client, which sees the
     *   whole offer;
     * - a draft LTI registration is deleted, so its URL stops working. A complete one is kept: deleting it would
     *   unenrol its learners, and lti_gate stops the launches of a revoked client;
     * - the user loses the role of the client sites, unless it is the user of another client that is not revoked.
     *
     * @param string $select WHERE of the clients to revoke
     * @param array $params Its parameters
     * @return void
     */
    private static function revoke_clients(string $select, array $params): void {
        global $CFG, $DB;

        $clients = $DB->get_records_select(self::TABLE_CLIENT, $select, $params, 'id');
        if (!$clients) {
            return;
        }
        require_once($CFG->dirroot . '/webservice/lib.php');
        $webservice = new \webservice();

        $tokenids = [];
        foreach ($clients as $record) {
            $tokenids[] = (int)$record->tokenid;
            $tokenids[] = (int)$record->prevtokenid;
        }
        $service = $DB->get_record('external_services', ['shortname' => share::SERVICE_SHORTNAME], 'id');
        if ($service) {
            $userids = array_unique(array_map(static fn($record): int => (int)$record->userid, $clients));
            [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $tokenids = array_merge($tokenids, $DB->get_fieldset_select(
                'external_tokens',
                'id',
                "externalserviceid = :serviceid AND userid {$insql}",
                ['serviceid' => $service->id] + $inparams
            ));
        }
        $transaction = $DB->start_delegated_transaction();
        foreach (array_unique(array_filter(array_map('intval', $tokenids))) as $tokenid) {
            $webservice->delete_user_ws_token($tokenid);
        }

        $now = di::get(clock::class)->time();
        foreach ($clients as $record) {
            $registrationid = (int)$record->ltiregistrationid;
            if ($registrationid && lti_registration::delete_draft($registrationid)) {
                $record->ltiregistrationid = null;
            }
            $DB->update_record(self::TABLE_CLIENT, (object)[
                'id' => $record->id,
                'userid' => 0,
                'contact' => null,
                'status' => client::STATUS_REVOKED,
                'tokenid' => null,
                'prevtokenid' => null,
                'prevtokenuntil' => 0,
                'ltiregistrationid' => $record->ltiregistrationid,
                'timemodified' => $now,
            ]);
        }
        foreach (array_unique(array_map(static fn($record): int => (int)$record->userid, $clients)) as $userid) {
            client_manager::unassign_role_if_unused($userid);
        }
        $transaction->allow_commit();
    }

    /**
     * Whether a user has any row in the plugin tables.
     *
     * @param int $userid User id
     * @return bool
     */
    private static function user_has_data(int $userid): bool {
        global $DB;

        return $DB->record_exists(self::TABLE_IMPORT, ['userid' => $userid])
            || $DB->record_exists(self::TABLE_ERRORLOG, ['userid' => $userid])
            || $DB->record_exists(self::TABLE_CATALOG, ['usermodified' => $userid])
            || $DB->record_exists(self::TABLE_CLIENT, ['userid' => $userid])
            || $DB->record_exists(self::TABLE_CLIENT, ['usermodified' => $userid]);
    }

    /**
     * Whether the approved contexts include the system context.
     *
     * @param approved_contextlist $contextlist Approved contexts
     * @return bool
     */
    private static function includes_system_context(approved_contextlist $contextlist): bool {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_system) {
                return true;
            }
        }
        return false;
    }
}
