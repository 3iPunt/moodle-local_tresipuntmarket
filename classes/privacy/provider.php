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
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider.
 *
 * The plugin keeps who imported each course (usage), who caused each error of the error log and who last changed
 * each catalogue. Everything is site data, so it is reported in the system context. On deletion:
 * - the error log rows of the user are deleted: they are only useful for diagnosis;
 * - the usage rows and the catalogues keep existing (they are site statistics and configuration), without the user.
 *
 * The connectors read external catalogues without sending user data, and the activities are standard mod_lti
 * activities, whose privacy is declared by mod_lti.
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
     * Delete the error log rows of some users and remove them from the usage rows and the catalogues.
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
            || $DB->record_exists(self::TABLE_CATALOG, ['usermodified' => $userid]);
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
