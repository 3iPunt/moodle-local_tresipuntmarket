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
use local_tresipuntmarket\external\origin_get_status;
use moodle_exception;

/**
 * Tests of the access of each client, link by link, and of what "Review and repair" puts back.
 *
 * Every token here is the one the core generates in the test site.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\client_access
 * @covers      \local_tresipuntmarket\local\origin\site_setup
 */
final class client_access_test extends \advanced_testcase {
    /**
     * A prepared provider, as the administrator.
     *
     * @return void
     */
    private function prepare(): void {
        global $CFG;
        require_once($CFG->dirroot . '/webservice/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        site_setup::run(new setup_options(0, 'Shared courses'));
    }

    /**
     * A client created by the provider, with a new service user or the one given.
     *
     * @param string $name Name of the client
     * @param int $userid An existing user; 0 for a new one
     * @return array [client, token]
     */
    private function create_client(string $name, int $userid = 0): array {
        $data = ['name' => $name];
        if ($userid) {
            $data += ['usermode' => client_manager::USERMODE_EXISTING, 'userid' => $userid];
        }
        $kit = client_manager::create((object)$data);
        return [client::get_record(['name' => $name]), $kit->get_token()];
    }

    /**
     * The links that fail for a client.
     *
     * @param client $client The client
     * @return string[]
     */
    private static function links(client $client): array {
        return array_keys(client_access::get_problems($client));
    }

    /**
     * Call the catalogue with a token, as a client site does: the core checks the token, and require_login() of the
     * function the user.
     *
     * @param string $token Token
     * @return array The status of the catalogue
     */
    private function call_with_token(string $token): array {
        (new \webservice())->authenticate_user($token);
        return origin_get_status::execute();
    }

    /**
     * Each link of the chain fails on its own, with its string, and only what needs no decision is fixable.
     *
     * @return void
     */
    public function test_every_link(): void {
        global $DB;
        $this->prepare();
        [$client] = $this->create_client('Campus Norte');
        $userid = (int)$client->get('userid');
        $system = context_system::instance();
        $this->assertSame([], client_access::get_problems($client));
        $this->assertSame([], client_access::find_problems());
        $this->assertFalse(client_access::has_fixable());

        // The user: deleted or not confirmed, suspended, without an authentication that works. None is fixable.
        $cases = [
            'user' => ['confirmed', 0],
            'suspended' => ['suspended', 1],
            'auth' => ['auth', 'nologin'],
        ];
        foreach ($cases as $link => [$field, $value]) {
            $old = $DB->get_field('user', $field, ['id' => $userid]);
            $DB->set_field('user', $field, $value, ['id' => $userid]);
            $this->assertSame([$link], self::links($client), $link);
            $this->assertFalse(client_access::get_problems($client)[$link]['fixable'], $link);
            $DB->set_field('user', $field, $old, ['id' => $userid]);
        }

        // The profile, of a user created by the provider: fixable.
        $email = $DB->get_field('user', 'email', ['id' => $userid]);
        $DB->set_field('user', 'email', '', ['id' => $userid]);
        $problems = client_access::get_problems($client);
        $this->assertSame(['profile'], array_keys($problems));
        $this->assertSame('profile', $problems['profile']['string']);
        $this->assertTrue($problems['profile']['fixable']);
        $this->assertTrue(client_access::has_fixable());
        $DB->set_field('user', 'email', $email, ['id' => $userid]);

        // The role, fixable; the permissions, prohibited by another role, are not.
        $roleid = (int)site_setup::get_role()->id;
        role_unassign($roleid, $userid, $system->id);
        $problems = client_access::get_problems($client);
        $this->assertSame(['role'], array_keys($problems));
        $this->assertTrue($problems['role']['fixable']);
        role_assign($roleid, $userid, $system->id);
        $prohibit = $this->getDataGenerator()->create_role();
        assign_capability(share::CAPABILITY, CAP_PROHIBIT, $prohibit, $system->id);
        role_assign($prohibit, $userid, $system->id);
        $problems = client_access::get_problems($client);
        $this->assertSame(['capabilities'], array_keys($problems));
        $this->assertSame(share::CAPABILITY, $problems['capabilities']['a']);
        $this->assertFalse($problems['capabilities']['fixable']);
        role_unassign($prohibit, $userid, $system->id);

        // The token: expired, with another IP restriction, of another user. None is fixable: "Renew" is.
        $tokenid = (int)$client->get('tokenid');
        $token = $DB->get_record('external_tokens', ['id' => $tokenid]);
        $cases = [
            'token_expired' => ['validuntil', time() - DAYSECS, 'token'],
            'ip' => ['iprestriction', '10.0.0.1', 'ip'],
            'token_other' => ['userid', (int)get_admin()->id, 'token'],
        ];
        foreach ($cases as $string => [$field, $value, $link]) {
            $DB->set_field('external_tokens', $field, $value, ['id' => $tokenid]);
            $problems = client_access::get_problems($client);
            $this->assertSame([$link], array_keys($problems), $string);
            $this->assertSame($string, $problems[$link]['string']);
            $this->assertFalse($problems[$link]['fixable']);
            $DB->set_field('external_tokens', $field, $token->$field, ['id' => $tokenid]);
        }
        // The restriction of the token, and the one of the client (none).
        $DB->set_field('external_tokens', 'iprestriction', '10.0.0.1', ['id' => $tokenid]);
        $this->assertEquals(
            (object)['token' => '10.0.0.1', 'client' => get_string('none')],
            client_access::get_problems($client)['ip']['a']
        );
        $DB->set_field('external_tokens', 'iprestriction', null, ['id' => $tokenid]);

        // The service: off, fixable; only for some users, the user authorised (fixable) and not expired (not fixable).
        $serviceid = (int)site_setup::get_service()->id;
        $DB->set_field('external_services', 'enabled', 0, ['id' => $serviceid]);
        $this->assertSame(['service'], self::links($client));
        $DB->set_field('external_services', 'enabled', 1, ['id' => $serviceid]);
        $DB->set_field('external_services', 'restrictedusers', 1, ['id' => $serviceid]);
        $this->assertTrue(client_access::get_problems($client)['authorised']['fixable']);
        $authid = $DB->insert_record('external_services_users', (object)[
            'externalserviceid' => $serviceid,
            'userid' => $userid,
            'validuntil' => time() - DAYSECS,
            'timecreated' => time(),
        ]);
        $this->assertFalse(client_access::get_problems($client)['authorised']['fixable']);
        $DB->set_field('external_services_users', 'validuntil', 0, ['id' => $authid]);
        $this->assertSame([], client_access::get_problems($client));
        $DB->set_field('external_services', 'restrictedusers', 0, ['id' => $serviceid]);

        // The token deleted; a revoked client is not looked at.
        $DB->delete_records('external_tokens', ['id' => $tokenid]);
        $problems = client_access::get_problems($client);
        $this->assertSame('token_missing', $problems['token']['string']);
        $this->assertStringContainsString('«Campus Norte»', client_access::describe($client, $problems));
        $client->set('status', client::STATUS_REVOKED);
        $client->update();
        $this->assertSame([], client_access::get_problems($client));
        $this->assertSame([], client_access::find_problems());
    }

    /**
     * The client of a service user created without email (before this fix, as in the site «catalogo»): the core
     * refuses every call with usernotfullysetup. "Review and repair" gives it an email that reaches nobody and
     * emailstop, and its token works; a user chosen by hand only gets its role back, and its profile is told, untouched.
     *
     * @return void
     */
    public function test_repair_puts_back_what_needs_no_decision(): void {
        global $DB;
        $this->prepare();
        [$created, $token] = $this->create_client('Workplace 51');
        $createdid = (int)$created->get('userid');
        $DB->update_record('user', (object)['id' => $createdid, 'email' => '', 'emailstop' => 0]);
        $hand = $this->getDataGenerator()->create_user(['email' => 'campus.sur@example.com']);
        [$chosen] = $this->create_client('Campus Sur', (int)$hand->id);
        $DB->set_field('user', 'email', '', ['id' => $hand->id]);
        role_unassign((int)site_setup::get_role()->id, (int)$hand->id, context_system::instance()->id);

        try {
            $this->call_with_token($token);
            $this->fail('The token of a user without email was accepted.');
        } catch (moodle_exception $e) {
            $this->assertSame('usernotfullysetup', $e->errorcode);
        }
        $this->setAdminUser();
        $this->assertFalse(site_setup::is_prepared());
        $this->assertSame(['clients'], array_map(static fn(setup_step $s) => $s->get_id(), site_setup::get_broken()));

        $result = site_setup::run(new setup_options());

        $step = array_values(array_filter($result->get_steps(), static fn(setup_step $s) => $s->get_id() === 'clients'))[0];
        $this->assertSame(setup_step::STATUS_DONE, $step->get_status());
        // What is left needs a decision: the profile of the user chosen by hand.
        $this->assertStringContainsString('«Campus Sur»', $step->get_error());
        $this->assertStringContainsString(get_string('origin_access_profile', share::COMPONENT), $step->get_error());
        $this->assertStringNotContainsString('«Workplace 51»', $step->get_error());
        $this->assertTrue(site_setup::is_prepared());

        $user = $DB->get_record('user', ['id' => $createdid]);
        $this->assertSame(client_manager::get_service_email($user->username, $createdid), $user->email);
        $this->assertStringEndsWith('.invalid', $user->email);
        $this->assertSame(1, (int)$user->emailstop);
        $this->assertFalse(user_not_fully_set_up($user, true));
        $this->assertSame([], client_access::get_problems($created));
        $this->assertTrue($this->call_with_token($token)['sharing']);
        $this->setAdminUser();

        // The user chosen by hand keeps its profile as it was, and gets its role back.
        $this->assertSame('', $DB->get_field('user', 'email', ['id' => $hand->id]));
        $this->assertSame(['profile'], self::links($chosen));
        $this->assertFalse(client_access::has_fixable());

        // Once more: nothing to do, and it says the same.
        $again = site_setup::run(new setup_options());
        $step = array_values(array_filter($again->get_steps(), static fn(setup_step $s) => $s->get_id() === 'clients'))[0];
        $this->assertSame(setup_step::STATUS_ALREADY, $step->get_status());
        $this->assertStringContainsString('«Campus Sur»', $step->get_error());
    }

    /**
     * An expired token needs "Renew": the site is still prepared, and "Review and repair" only tells it.
     *
     * @return void
     */
    public function test_decisions_do_not_unprepare_the_site(): void {
        global $DB;
        $this->prepare();
        [$client] = $this->create_client('Campus Norte');
        $DB->set_field('external_tokens', 'validuntil', time() - DAYSECS, ['id' => $client->get('tokenid')]);

        $this->assertSame(['token'], self::links($client));
        $this->assertFalse(client_access::has_fixable());
        $this->assertTrue(site_setup::is_prepared());
        $this->assertStringContainsString('«Campus Norte»', client_access::describe_pending());
        client_access::repair();
        $this->assertSame(['token'], self::links($client));
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $client->get('tokenid')]));
    }

    /**
     * The web service off and only for some users: "Review and repair" of the clients turns it on and authorises the
     * user at once, without opening it to everyone (that is the step "service"). What it cannot put back, it says.
     *
     * @return void
     */
    public function test_repair_service_and_failure(): void {
        global $DB;
        $this->prepare();
        [$client] = $this->create_client('Campus Norte');
        $service = site_setup::get_service();
        $DB->update_record('external_services', (object)['id' => $service->id, 'enabled' => 0, 'restrictedusers' => 1]);
        $this->assertSame(['service', 'authorised'], self::links($client));

        client_access::repair();

        $service = site_setup::get_service();
        $this->assertSame(1, (int)$service->enabled);
        $this->assertSame(1, (int)$service->restrictedusers);
        $this->assertTrue($DB->record_exists('external_services_users', [
            'externalserviceid' => $service->id,
            'userid' => $client->get('userid'),
        ]));
        $this->assertSame([], self::links($client));

        // Without the role, it cannot be given back: the error says which client and what.
        delete_role((int)site_setup::get_role()->id);
        try {
            client_access::repair();
            $this->fail('The role was given back without the role.');
        } catch (moodle_exception $e) {
            $this->assertSame('origin_step_clients_failed', $e->errorcode);
            $this->assertStringContainsString('«Campus Norte»', $e->getMessage());
        }
    }
}
