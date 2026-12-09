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

namespace local_tresipuntmarket\privacy;

use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_filter;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\local\origin\site_setup;

/**
 * Tests of the privacy provider: usage rows, error log, catalogues and client sites of the catalogue provider.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\privacy\provider
 */
final class provider_test extends provider_testcase {
    /** @var string Usage table. */
    private const TABLE_IMPORT = 'local_tresipuntmarket_import';

    /**
     * Data of two users: an import and an error each, and a catalogue changed by the first one.
     *
     * @return array [user one, user two, catalogue id]
     */
    private function create_data(): array {
        global $DB;

        $one = $this->getDataGenerator()->create_user();
        $two = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        $this->setUser($one);
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();
        $catalogid = (int)$catalog->get('id');

        foreach ([$one, $two] as $user) {
            $DB->insert_record(self::TABLE_IMPORT, (object)[
                'catalogid' => $catalogid,
                'contentid' => 'content-' . $user->id,
                'courseid' => $course->id,
                'cmid' => 0,
                'userid' => $user->id,
                'timecreated' => time(),
            ]);
            $this->setUser($user);
            error_logger::log($catalogid, error_logger::TYPE_API, 'Failed for ' . $user->id, ['http' => 500]);
        }
        $this->setUser();

        return [$one, $two, $catalogid];
    }

    /**
     * Two client sites, created by a third user (the changer):
     * - «Campus Norte», of the service user, with a contact, a draft LTI registration, a scope rule, a previous token
     *   in grace, a token of the service created by hand and a token of the mobile service;
     * - «Campus Sur», of another user, with a complete registration.
     *
     * @return array [service user, changer, other user, client of the service user, other client, token ids]
     */
    private function create_clients(): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $serviceuser = $generator->create_user();
        $changer = $generator->create_user();
        $otheruser = $generator->create_user();
        $plugin = $generator->get_plugin_generator('local_tresipuntmarket');

        $this->setUser($changer);
        $client = $plugin->create_client([
            'name' => 'Campus Norte',
            'url' => 'https://campus-norte.example.org',
            'contact' => 'Ana Ejemplo, ana@example.org',
            'userid' => $serviceuser->id,
            'registration' => 'draft',
            'token' => 'exampletokencurrent0000zq9x',
            'timeexpires' => time() + 90 * DAYSECS,
            'scope' => client::SCOPE_SELECTION,
            'rules' => [['itemtype' => 'category', 'itemid' => 1, 'included' => 1]],
        ]);
        $other = $plugin->create_client([
            'name' => 'Campus Sur',
            'contact' => 'sur@example.org',
            'userid' => $otheruser->id,
            'platformid' => 'https://campus-sur.example.org',
        ]);
        $this->setUser();

        $serviceid = (int)$DB->get_field('external_services', 'id', ['shortname' => share::SERVICE_SHORTNAME], MUST_EXIST);
        $mobileid = (int)$DB->get_field('external_services', 'id', ['shortname' => 'moodle_mobile_app'], MUST_EXIST);
        $tokens = [
            'current' => (int)$client->get('tokenid'),
            'previous' => $this->insert_token($serviceid, (int)$serviceuser->id, 'exampletokenprevious000qw8v'),
            'manual' => $this->insert_token($serviceid, (int)$serviceuser->id, 'privacytokenmanual00000er7u'),
            'mobile' => $this->insert_token($mobileid, (int)$serviceuser->id, 'privacytokenmobile00000ty6t'),
            'other' => (int)$other->get('tokenid'),
        ];
        $DB->update_record(client::TABLE, (object)[
            'id' => $client->get('id'),
            'prevtokenid' => $tokens['previous'],
            'prevtokenuntil' => time() + 7 * DAYSECS,
        ]);

        return [$serviceuser, $changer, $otheruser, new client((int)$client->get('id')), $other, $tokens];
    }

    /**
     * A token of a web service.
     *
     * @param int $serviceid External service
     * @param int $userid Its user
     * @param string $token Its value
     * @return int Id of the token
     */
    private function insert_token(int $serviceid, int $userid, string $token): int {
        global $DB;

        return (int)$DB->insert_record('external_tokens', (object)[
            'token' => $token,
            'tokentype' => EXTERNAL_TOKEN_PERMANENT,
            'userid' => $userid,
            'externalserviceid' => $serviceid,
            'contextid' => context_system::instance()->id,
            'creatorid' => get_admin()->id,
            'validuntil' => 0,
            'timecreated' => time(),
            'name' => 'Privacy test',
        ]);
    }

    /**
     * The four tables with personal data are declared; the scope rules of the clients have none.
     *
     * @return void
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('local_tresipuntmarket'))->get_collection();
        $tables = array_map(static fn($item) => $item->get_name(), $items);
        $this->assertEqualsCanonicalizing(
            [
                'local_tresipuntmarket_import',
                'local_tresipuntmarket_errorlog',
                'local_tresipuntmarket_catalog',
                'local_tresipuntmarket_client',
            ],
            $tables
        );

        $client = array_values(array_filter($items, static fn($item) => $item->get_name() === client::TABLE))[0];
        $fields = array_keys($client->get_privacy_fields());
        foreach (['userid', 'contact', 'usermodified'] as $field) {
            $this->assertContains($field, $fields);
        }
        $this->assertNotContains('tokenid', $fields);
        $this->assertNotContains('tokenhint', $fields);
    }

    /**
     * The service user and whoever changed a client have data in the system context.
     *
     * @return void
     */
    public function test_clients_contexts_and_users(): void {
        $this->resetAfterTest();
        [$serviceuser, $changer, $otheruser] = $this->create_clients();
        $system = context_system::instance();

        foreach ([$serviceuser, $changer, $otheruser] as $user) {
            $contextids = provider::get_contexts_for_userid((int)$user->id)->get_contextids();
            $this->assertSame([(int)$system->id], array_map('intval', $contextids));
        }

        $userlist = new userlist($system, 'local_tresipuntmarket');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
            [(int)$serviceuser->id, (int)$changer->id, (int)$otheruser->id],
            array_map('intval', $userlist->get_userids())
        );
    }

    /**
     * The service user gets their client with its contact, state and expiry; the changer gets the name of the clients
     * they changed. Neither gets the token nor its last characters.
     *
     * @return void
     */
    public function test_export_clients(): void {
        $this->resetAfterTest();
        [$serviceuser, $changer] = $this->create_clients();
        $system = context_system::instance();
        $root = get_string('pluginname', 'local_tresipuntmarket');
        $path = [$root, get_string('privacy:path:clients', 'local_tresipuntmarket')];

        provider::export_user_data(new approved_contextlist($serviceuser, 'local_tresipuntmarket', [$system->id]));
        $data = writer::with_context($system)->get_data($path);
        $this->assertCount(1, $data->clients);
        $row = $data->clients[0];
        $this->assertSame('Campus Norte', $row['name']);
        $this->assertSame('Ana Ejemplo, ana@example.org', $row['contact']);
        $this->assertSame('https://campus-norte.example.org', $row['url']);
        $this->assertSame(get_string('origin_state_pending', 'local_tresipuntmarket'), $row['state']);
        $this->assertSame(get_string('yes'), $row['serviceuser']);
        $this->assertSame(get_string('no'), $row['lastchangedby']);
        $encoded = json_encode($data);
        foreach (['exampletokencurrent0000zq9x', 'zq9x', 'exampletokenprevious000qw8v'] as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }

        writer::reset();
        provider::export_user_data(new approved_contextlist($changer, 'local_tresipuntmarket', [$system->id]));
        $data = writer::with_context($system)->get_data($path);
        $this->assertCount(2, $data->clients);
        foreach ($data->clients as $row) {
            $this->assertSame(get_string('yes'), $row['lastchangedby']);
            $this->assertArrayNotHasKey('contact', $row);
            $this->assertArrayNotHasKey('url', $row);
        }
    }

    /**
     * Deleting the service user revokes their client: no user, contact nor token of the service is left, its draft
     * registration is gone, the user loses the role of the client sites and its rules stay. The token of another
     * service and the other client (and the role of its user) are not touched.
     *
     * @return void
     */
    public function test_delete_client_user(): void {
        global $DB;
        $this->resetAfterTest();
        [$serviceuser, , $otheruser, $client, $other, $tokens] = $this->create_clients();
        $draftid = (int)$client->get('ltiregistrationid');
        $system = context_system::instance();
        $roleid = create_role('Client sites', site_setup::ROLE_SHORTNAME, '');
        role_assign($roleid, $serviceuser->id, $system->id);
        role_assign($roleid, $otheruser->id, $system->id);

        provider::delete_data_for_user(new approved_contextlist($serviceuser, 'local_tresipuntmarket', [$system->id]));

        $record = $DB->get_record(client::TABLE, ['id' => $client->get('id')]);
        $this->assertSame(0, (int)$record->userid);
        $this->assertNull($record->contact);
        $this->assertSame(client::STATUS_REVOKED, (int)$record->status);
        $this->assertNull($record->tokenid);
        $this->assertNull($record->prevtokenid);
        $this->assertNull($record->ltiregistrationid);
        $this->assertFalse($DB->record_exists('enrol_lti_app_registration', ['id' => $draftid]));
        $this->assertSame(1, $DB->count_records(client_filter::TABLE, ['clientid' => $client->get('id')]));
        foreach (['current', 'previous', 'manual'] as $name) {
            $this->assertFalse($DB->record_exists('external_tokens', ['id' => $tokens[$name]]), $name);
        }
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $tokens['mobile']]));
        $this->assertSame([], provider::get_contexts_for_userid((int)$serviceuser->id)->get_contextids());
        $this->assertFalse(user_has_role_assignment($serviceuser->id, $roleid, $system->id));
        $this->assertTrue(user_has_role_assignment($otheruser->id, $roleid, $system->id));

        // The other client keeps its user, contact, token and complete registration.
        $kept = $DB->get_record(client::TABLE, ['id' => $other->get('id')]);
        $this->assertSame(client::STATUS_ACTIVE, (int)$kept->status);
        $this->assertSame('sur@example.org', $kept->contact);
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $tokens['other']]));
        $this->assertTrue($DB->record_exists('enrol_lti_app_registration', ['id' => $other->get('ltiregistrationid')]));
    }

    /**
     * Deleting the changer only takes them out of the clients; deleting the whole context revokes every client with a
     * user, without deleting its complete registration.
     *
     * @return void
     */
    public function test_delete_clients_for_users_and_context(): void {
        global $DB;
        $this->resetAfterTest();
        [, $changer, , $client, $other, $tokens] = $this->create_clients();
        $system = context_system::instance();

        provider::delete_data_for_users(new approved_userlist($system, 'local_tresipuntmarket', [$changer->id]));
        $this->assertSame(0, $DB->count_records(client::TABLE, ['usermodified' => $changer->id]));
        $this->assertSame(2, $DB->count_records(client::TABLE, ['status' => client::STATUS_ACTIVE]));
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $tokens['current']]));

        provider::delete_data_for_all_users_in_context($system);
        $this->assertSame(2, $DB->count_records(client::TABLE, ['status' => client::STATUS_REVOKED, 'userid' => 0]));
        $this->assertSame(0, $DB->count_records_select(client::TABLE, 'contact IS NOT NULL'));
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $tokens['other']]));
        $registrationid = (int)$DB->get_field(client::TABLE, 'ltiregistrationid', ['id' => $other->get('id')]);
        $this->assertTrue($DB->record_exists('enrol_lti_app_registration', ['id' => $registrationid]));
        $this->assertNull($DB->get_field(client::TABLE, 'ltiregistrationid', ['id' => $client->get('id')]));
    }

    /**
     * The data lives in the system context, and only users with rows are listed.
     *
     * @return void
     */
    public function test_contexts_and_users(): void {
        $this->resetAfterTest();
        [$one, $two] = $this->create_data();
        $other = $this->getDataGenerator()->create_user();
        $system = context_system::instance();

        $contextids = provider::get_contexts_for_userid($one->id)->get_contextids();
        $this->assertSame([(int)$system->id], array_map('intval', $contextids));
        $this->assertSame([], provider::get_contexts_for_userid($other->id)->get_contextids());

        $userlist = new userlist($system, 'local_tresipuntmarket');
        provider::get_users_in_context($userlist);
        $userids = array_map('intval', $userlist->get_userids());
        $this->assertEqualsCanonicalizing([(int)$one->id, (int)$two->id], $userids);
    }

    /**
     * The export has the imports, the errors (with their details) and the catalogues of the user.
     *
     * @return void
     */
    public function test_export_user_data(): void {
        $this->resetAfterTest();
        [$one] = $this->create_data();
        $system = context_system::instance();

        provider::export_user_data(new approved_contextlist($one, 'local_tresipuntmarket', [$system->id]));

        $writer = writer::with_context($system);
        $this->assertTrue($writer->has_any_data());
        $root = get_string('pluginname', 'local_tresipuntmarket');

        $imports = $writer->get_data([$root, get_string('privacy:path:imports', 'local_tresipuntmarket')]);
        $this->assertCount(1, $imports->imports);
        $this->assertSame('content-' . $one->id, $imports->imports[0]['contentid']);

        $errors = $writer->get_data([$root, get_string('privacy:path:errors', 'local_tresipuntmarket')]);
        $this->assertCount(1, $errors->errors);
        $this->assertSame('Failed for ' . $one->id, $errors->errors[0]['message']);
        $this->assertSame(500, $errors->errors[0]['details']['http']);

        $catalogs = $writer->get_data([$root, get_string('privacy:path:catalogs', 'local_tresipuntmarket')]);
        $this->assertCount(1, $catalogs->catalogs);
    }

    /**
     * Deleting a user removes their errors and anonymises their imports and catalogues; the others are kept.
     *
     * @return void
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $this->resetAfterTest();
        [$one, $two, $catalogid] = $this->create_data();
        $system = context_system::instance();

        provider::delete_data_for_user(new approved_contextlist($one, 'local_tresipuntmarket', [$system->id]));

        $this->assertSame(0, $DB->count_records(error_logger::TABLE, ['userid' => $one->id]));
        $this->assertSame(1, $DB->count_records(error_logger::TABLE, ['userid' => $two->id]));
        $this->assertSame(0, $DB->count_records(self::TABLE_IMPORT, ['userid' => $one->id]));
        $anonymised = ['contentid' => 'content-' . $one->id, 'userid' => 0];
        $this->assertSame(1, $DB->count_records(self::TABLE_IMPORT, $anonymised));
        $this->assertSame(1, $DB->count_records(self::TABLE_IMPORT, ['userid' => $two->id]));
        $usermodified = $DB->get_field('local_tresipuntmarket_catalog', 'usermodified', ['id' => $catalogid]);
        $this->assertSame(0, (int)$usermodified);
    }

    /**
     * Deleting a list of users, and every user of the context.
     *
     * @return void
     */
    public function test_delete_data_for_users_and_context(): void {
        global $DB;
        $this->resetAfterTest();
        [$one, $two] = $this->create_data();
        $system = context_system::instance();

        provider::delete_data_for_users(new approved_userlist($system, 'local_tresipuntmarket', [$two->id]));
        $this->assertSame(0, $DB->count_records(error_logger::TABLE, ['userid' => $two->id]));
        $this->assertSame(1, $DB->count_records(error_logger::TABLE, ['userid' => $one->id]));

        provider::delete_data_for_all_users_in_context($system);
        $this->assertSame(0, $DB->count_records(error_logger::TABLE));
        $this->assertSame(2, $DB->count_records(self::TABLE_IMPORT, ['userid' => 0]));

        // Other contexts are not the plugin's: nothing changes.
        $DB->set_field(self::TABLE_IMPORT, 'userid', $one->id);
        provider::delete_data_for_all_users_in_context(\context_user::instance($one->id));
        $this->assertSame(2, $DB->count_records(self::TABLE_IMPORT, ['userid' => $one->id]));
    }
}
