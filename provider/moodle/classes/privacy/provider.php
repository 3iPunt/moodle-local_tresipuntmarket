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

namespace tresipuntmarket_moodle\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;

/**
 * Privacy provider of tresipuntmarket_moodle.
 *
 * The connector stores no personal data: the connection of each catalogue (URL and token of the remote site) is
 * kept by local_tresipuntmarket. It declares the remote site it calls, which receives the words of the searches but
 * no data of any user. The launches are mod_lti activities, whose privacy mod_lti declares.
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    // It stores nothing and only sends the searches out: the request providers have nothing to export or delete, but
    // they are what tells the privacy registry that the component is compliant.
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Data sent outside this site.
     *
     * @param collection $collection Collection to add to
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link('moodle_remote', [
            'query' => 'privacy:metadata:moodle_remote:query',
        ], 'privacy:metadata:moodle_remote');
        return $collection;
    }

    /**
     * Contexts with data of a user: none, nothing is stored.
     *
     * @param int $userid User id
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        return new contextlist();
    }

    /**
     * Users with data in a context: none, nothing is stored.
     *
     * @param userlist $userlist List to fill
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
    }

    /**
     * Export the data of a user: nothing is stored.
     *
     * @param approved_contextlist $contextlist Approved contexts
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
    }

    /**
     * Delete the data of every user in a context: nothing is stored.
     *
     * @param \context $context Context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
    }

    /**
     * Delete the data of a user: nothing is stored.
     *
     * @param approved_contextlist $contextlist Approved contexts
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
    }

    /**
     * Delete the data of some users in a context: nothing is stored.
     *
     * @param approved_userlist $userlist Approved users
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
    }
}
