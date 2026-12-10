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

use context_course;
use context_system;
use local_tresipuntmarket\event\client_created;
use local_tresipuntmarket\event\client_reactivated;
use local_tresipuntmarket\event\client_revoked;
use local_tresipuntmarket\event\client_scope_updated;
use local_tresipuntmarket\event\client_suspended;
use local_tresipuntmarket\event\client_token_renewed;
use local_tresipuntmarket\event\client_updated;
use moodle_exception;

/**
 * Tests of the client sites of the provider: creating them, their tokens, their state and the lists.
 *
 * Every token here is the one the core generates in the test site, or a fictitious one of the generator.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\client_manager
 * @covers      \local_tresipuntmarket\local\origin\client_kit
 * @covers      \local_tresipuntmarket\local\origin\client
 */
final class client_manager_test extends \advanced_testcase {
    /** @var int A fixed time: 1 June 2026, 10:00 UTC. */
    private const NOW = 1780308000;

    /**
     * A prepared provider, as the administrator, with the clock frozen at NOW.
     *
     * @return \frozen_clock
     */
    private function prepare(): \frozen_clock {
        $this->resetAfterTest();
        $this->setAdminUser();
        site_setup::run(new setup_options(0, 'Shared courses'));
        return $this->mock_clock_with_frozen(self::NOW);
    }

    /**
     * The generator of the plugin.
     *
     * @return \local_tresipuntmarket_generator
     */
    private function generator(): \local_tresipuntmarket_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
    }

    /**
     * The only client of the site.
     *
     * @return client
     */
    private static function only_client(): client {
        $clients = client::get_records();
        self::assertCount(1, $clients);
        return reset($clients);
    }

    /**
     * Assert that a call fails with a string of the plugin.
     *
     * @param string $identifier String of the error
     * @param callable $call The call
     * @return void
     */
    private function assert_fails_with(string $identifier, callable $call): void {
        try {
            $call();
            $this->fail('Expected the error ' . $identifier);
        } catch (moodle_exception $e) {
            $this->assertSame($identifier, $e->errorcode);
        }
    }

    /**
     * Creating a client with a new user: the user, the role, the token (kept only as its id and hint), the draft
     * registration, and the token nowhere else.
     *
     * @return void
     */
    public function test_create_with_new_user(): void {
        global $CFG, $DB, $SESSION;
        $this->prepare();
        $sink = $this->redirectEvents();

        $kit = client_manager::create((object)[
            'name' => 'Campus Norte',
            'url' => 'https://norte.example.org',
            'contact' => 'it@example.org',
            'iprestriction' => '192.168.1.0/24, 10.0.0.1',
        ]);

        $token = $kit->get_token();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $token);
        $client = self::only_client();
        $this->assertSame('Campus Norte', $client->get('name'));
        $this->assertSame('https://norte.example.org', $client->get('url'));
        $this->assertSame(substr($token, -4), $client->get('tokenhint'));
        $this->assertSame(client::EXPIRY_DEFAULT, (int)$client->get('expirymonths'));
        $record = $DB->get_record('external_tokens', ['id' => $client->get('tokenid')], '*', MUST_EXIST);
        $this->assertSame($token, $record->token);
        $this->assertSame(client_manager::get_valid_until(12, self::NOW), (int)$record->validuntil);
        $this->assertSame((int)$record->validuntil, (int)$client->get('timeexpires'));
        $this->assertSame('192.168.1.0/24,10.0.0.1', $record->iprestriction);
        $this->assertSame((int)site_setup::get_service()->id, (int)$record->externalserviceid);

        $user = $DB->get_record('user', ['id' => $client->get('userid')], '*', MUST_EXIST);
        $this->assertSame('manual', $user->auth);
        $this->assertSame('tmarket_campusnorte', $user->username);
        $this->assertSame('Tresipunt Market · Campus Norte', fullname($user));
        $this->assertTrue((bool)$client->get('usercreated'));
        // A complete profile, or the core refuses the token (usernotfullysetup): an email that reaches nobody.
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST);
        $this->assertSame('tmarket-campusnorte@' . $host . '.invalid', $user->email);
        $this->assertTrue(validate_email($user->email));
        $this->assertSame(1, (int)$user->emailstop);
        $this->assertFalse(user_not_fully_set_up($user, true));
        $this->assertTrue(user_has_role_assignment($user->id, site_setup::get_role()->id, context_system::instance()->id));

        $this->assertSame(client::STATE_PENDING, $client->get_state());
        $this->assertFalse($client->is_registration_complete());
        $url = $client->get_registration_url();
        $this->assertStringContainsString('/enrol/lti/register.php?token=', $url->out(false));
        $this->assertSame($url->out(false), $kit->get_registrationurl()->out(false));
        $this->assertSame('Campus Norte', $kit->get_clientname());

        // The token only lives in the kit: not in the session, the tables of Market or the events.
        $this->assertFalse(isset($SESSION->webservicenewlycreatedtoken));
        foreach ([client::TABLE, client_filter::TABLE] as $table) {
            $this->assertStringNotContainsString($token, json_encode($DB->get_records($table)));
        }
        $events = $sink->get_events();
        $created = array_values(array_filter($events, static fn($e) => $e instanceof client_created));
        $this->assertCount(1, $created);
        $this->assertSame(['name' => 'Campus Norte'], $created[0]->other);
        foreach ($events as $event) {
            $this->assertStringNotContainsString($token, json_encode($event->get_data()));
        }
        $sink->close();

        $text = $kit->get_copy_all_text();
        $this->assertStringContainsString($token, $text);
        $this->assertStringContainsString($url->out(false), $text);
        $this->assertStringContainsString('Campus Norte', $text);
    }

    /**
     * An existing user is accepted once, and never an administrator, the guest or a suspended or deleted user.
     *
     * @return void
     */
    public function test_create_with_existing_user(): void {
        $this->prepare();
        $user = $this->getDataGenerator()->create_user();
        $base = ['name' => 'Campus Sur', 'usermode' => client_manager::USERMODE_EXISTING, 'expirymonths' => 0];

        client_manager::create((object)($base + ['userid' => $user->id]));

        $client = self::only_client();
        $this->assertSame((int)$user->id, (int)$client->get('userid'));
        $this->assertFalse((bool)$client->get('usercreated'));
        $this->assertSame(0, (int)$client->get('timeexpires'));
        $this->assert_fails_with('origin_client_userinuse', fn() => client_manager::create((object)($base + [
            'userid' => $user->id,
        ])));

        $suspended = $this->getDataGenerator()->create_user(['suspended' => 1]);
        $deleted = $this->getDataGenerator()->create_user();
        delete_user($deleted);
        foreach ([get_admin()->id, guest_user()->id, $suspended->id, $deleted->id, 0] as $userid) {
            $this->assert_fails_with('origin_client_usernotallowed', fn() => client_manager::create((object)($base + [
                'userid' => $userid,
            ])));
        }
        $this->assertCount(1, client::get_records());
    }

    /**
     * The service user created by the wizard has no password that can be used: nobody logs in as it nor gets a token
     * with login/token.php, and the token of its kit works: the core accepts it (webservice::authenticate_user()) and so
     * does require_login() of a function, which refuses a profile without email (usernotfullysetup).
     *
     * @return void
     */
    public function test_service_user_without_password(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/webservice/lib.php');
        $this->prepare();
        $kit = client_manager::create((object)['name' => 'Campus Norte']);
        $client = self::only_client();
        $user = $DB->get_record('user', ['id' => $client->get('userid')], '*', MUST_EXIST);

        $this->assertSame('manual', $user->auth);
        $this->assertSame(AUTH_PASSWORD_NOT_CACHED, $user->password);
        foreach (['', AUTH_PASSWORD_NOT_CACHED, 'not cached', 'Campus Norte', $kit->get_token()] as $guess) {
            $this->assertFalse(validate_internal_user_password($user, $guess), $guess);
            $this->assertFalse(get_auth_plugin('manual')->user_login($user->username, $guess), $guess);
        }

        $auth = (new \webservice())->authenticate_user($kit->get_token());
        $this->assertSame((int)$user->id, (int)$auth['user']->id);
        $this->assertSame((int)$client->get('tokenid'), (int)$auth['token']->id);
        $this->assertSame((int)$user->id, (int)$USER->id);
        $this->assertFalse(user_not_fully_set_up($auth['user'], true));
        $status = \local_tresipuntmarket\external\origin_get_status::execute();
        $this->assertTrue($status['sharing']);
        $this->assertSame([], client_access::get_problems($client));
    }

    /**
     * The email of the service users: <username>@<host>.invalid, valid for the core, unique among the users of the
     * site without counting the user itself, and on a fallback domain when the host does not make a valid one.
     *
     * @return void
     */
    public function test_service_email(): void {
        global $CFG;
        $this->resetAfterTest();
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST);

        $email = client_manager::get_service_email('tmarket_campus.norte');
        $this->assertSame('tmarket-campus-norte@' . $host . '.invalid', $email);
        $this->assertTrue(validate_email($email));

        // Taken by another user, whatever the case: a number makes it unique; the user itself does not count.
        $other = $this->getDataGenerator()->create_user(['email' => strtoupper($email)]);
        $taken = client_manager::get_service_email('tmarket_campus.norte');
        $this->assertSame('tmarket-campus-norte-2@' . $host . '.invalid', $taken);
        $this->assertSame($email, client_manager::get_service_email('tmarket_campus.norte', (int)$other->id));

        // A host that does not make a valid domain: the fallback one.
        $CFG->wwwroot = 'https://' . str_repeat('a', 70) . '.example.org';
        $email = client_manager::get_service_email('tmarket_x');
        $this->assertSame('tmarket-x@' . client_manager::EMAIL_FALLBACK_DOMAIN, $email);
        $this->assertTrue(validate_email($email));
    }

    /**
     * Who can be the service user of a client: never the user doing it, a user with the authentication nologin or a
     * disabled one (where the core refuses its web services, 5.3); and choosing an existing user asks for
     * moodle/site:config.
     *
     * @return void
     */
    public function test_existing_user_rules(): void {
        global $USER;
        $this->prepare();
        $generator = $this->getDataGenerator();
        $base = ['name' => 'Campus', 'usermode' => client_manager::USERMODE_EXISTING];

        $manager = $generator->create_user();
        $roleid = $generator->create_role();
        $system = context_system::instance();
        assign_capability('local/tresipuntmarket:manageprovider', CAP_ALLOW, $roleid, $system->id);
        role_assign($roleid, $manager->id, $system->id);
        $this->setUser($manager);
        $candidate = $generator->create_user();
        try {
            client_manager::create((object)($base + ['userid' => $candidate->id]));
            $this->fail('An existing user was chosen without moodle/site:config.');
        } catch (\required_capability_exception $e) {
            $this->assertSame(get_capability_string('moodle/site:config'), $e->a);
        }
        // A new user does not ask for it.
        client_manager::create((object)['name' => 'Campus nuevo']);
        $this->assertCount(1, client::get_records());
        // Never the user doing it.
        $this->assert_fails_with('origin_client_usernotallowed', fn() => client_manager::require_allowed_user((int)$USER->id));
        $this->assertSame((int)$candidate->id, (int)client_manager::require_allowed_user((int)$candidate->id)->id);

        $this->setAdminUser();
        $nologin = $generator->create_user(['auth' => 'nologin']);
        $this->assert_fails_with('origin_client_usernotallowed', fn() => client_manager::require_allowed_user((int)$nologin->id));

        $email = $generator->create_user(['auth' => 'email']);
        \core\plugininfo\auth::enable_plugin('email', 0);
        if (class_exists(\core_auth\validate_user::class)) {
            $this->assert_fails_with('origin_client_usernotallowed', fn() => client_manager::require_allowed_user((int)$email->id));
        } else {
            $this->assertSame((int)$email->id, (int)client_manager::require_allowed_user((int)$email->id)->id);
        }

        $unconfirmed = (int)$generator->create_user(['confirmed' => 0])->id;
        $this->assert_fails_with('origin_client_usernotallowed', fn() => client_manager::require_allowed_user($unconfirmed));
    }

    /**
     * An existing user with an incomplete profile is refused, so the client is not created broken: without email, or
     * without a required profile field. With such a field, a new service user is refused too, and nothing is created.
     *
     * @return void
     */
    public function test_existing_user_incomplete_profile(): void {
        global $DB;
        // On PostgreSQL the test runs inside a transaction of its own, so the rollback of create() would only mark it
        // and the service user would stay until the end: reset the slow way, so create() rolls back for real.
        $this->preventResetByRollback();
        $this->prepare();
        $generator = $this->getDataGenerator();
        $base = ['name' => 'Campus', 'usermode' => client_manager::USERMODE_EXISTING];

        $noemail = $generator->create_user();
        $DB->set_field('user', 'email', '', ['id' => $noemail->id]);
        $this->assert_fails_with('origin_client_userincomplete', fn() => client_manager::create((object)($base + [
            'userid' => $noemail->id,
        ])));
        $this->assertSame(0, client::count_records());

        $complete = $generator->create_user();
        $this->assertSame((int)$complete->id, (int)client_manager::require_allowed_user((int)$complete->id)->id);
        $generator->create_custom_profile_field([
            'shortname' => 'dni',
            'name' => 'DNI',
            'datatype' => 'text',
            'required' => 1,
        ]);
        $this->assert_fails_with('origin_client_userincomplete', fn() => client_manager::require_allowed_user((int)$complete->id));
        $users = $DB->count_records('user');
        $this->assert_fails_with('origin_client_newuserincomplete', fn() => client_manager::create((object)['name' => 'Nuevo']));
        $this->assertSame(0, client::count_records());
        $this->assertSame($users, $DB->count_records('user'));
    }

    /**
     * Renewing asks again whether the service user is allowed: never a token for a user suspended, deleted or made
     * an administrator since; the user of the client itself is not "the user of another client".
     *
     * @return void
     */
    public function test_renew_requires_allowed_user(): void {
        global $DB;
        $this->prepare();
        $client = $this->generator()->create_client(['name' => 'Campus']);
        $tokenid = (int)$client->get('tokenid');

        client_manager::renew($client, 0);
        $this->assertNotSame($tokenid, (int)$client->get('tokenid'));

        $DB->set_field('user', 'suspended', 1, ['id' => $client->get('userid')]);
        $tokenid = (int)$client->get('tokenid');
        $this->assert_fails_with('origin_client_usernotallowed', fn() => client_manager::renew($client, 0));
        $this->assertSame($tokenid, (int)$client->get('tokenid'));
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $tokenid]));
    }

    /**
     * Renewing keeps the IP restriction of the client, also once the core has deleted its expired token.
     *
     * @return void
     */
    public function test_renew_keeps_ip_restriction(): void {
        global $DB;
        $clock = $this->prepare();
        client_manager::create((object)['name' => 'Campus', 'expirymonths' => 3, 'iprestriction' => '10.0.0.0/8']);
        $client = self::only_client();
        $this->assertSame('10.0.0.0/8', $client->get('iprestriction'));

        // The core deletes an expired token as soon as someone uses it (webservice::authenticate_user()).
        $clock->set_to((int)$client->get('timeexpires') + DAYSECS);
        $DB->delete_records('external_tokens', ['id' => $client->get('tokenid')]);

        client_manager::renew($client, 7);

        $this->assertSame('10.0.0.0/8', $DB->get_field('external_tokens', 'iprestriction', ['id' => $client->get('tokenid')]));
        $this->assertSame('10.0.0.0/8', client_manager::get((int)$client->get('id'))->get('iprestriction'));
    }

    /**
     * Revoking takes the role of the client sites from the service user, unless it is the user of another client
     * that is not revoked.
     *
     * @return void
     */
    public function test_revoke_unassigns_role(): void {
        $this->prepare();
        $roleid = (int)site_setup::get_role()->id;
        $system = context_system::instance();
        client_manager::create((object)['name' => 'Campus']);
        $client = self::only_client();
        $userid = (int)$client->get('userid');
        // Another client with the same user, written straight in the database (the manager does not allow it).
        $second = $this->generator()->create_client([
            'name' => 'Campus 2',
            'userid' => $userid,
            'status' => client::STATUS_SUSPENDED,
        ]);
        $this->assertTrue(user_has_role_assignment($userid, $roleid, $system->id));

        client_manager::revoke($client);
        $this->assertTrue(user_has_role_assignment($userid, $roleid, $system->id));

        client_manager::revoke($second);
        $this->assertFalse(user_has_role_assignment($userid, $roleid, $system->id));
    }

    /**
     * Without the role (site not prepared) or with a wrong IP, nothing is created.
     *
     * @return void
     */
    public function test_create_errors(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assert_fails_with('origin_client_norole', fn() => client_manager::create((object)['name' => 'A']));

        site_setup::run(new setup_options(0, 'Shared courses'));
        $this->assert_fails_with('origin_client_invalidip', fn() => client_manager::create((object)[
            'name' => 'A',
            'iprestriction' => 'my server',
        ]));
        $this->assertSame([], client::get_records());
    }

    /**
     * Renewing with no grace: the previous token stops at once.
     *
     * @return void
     */
    public function test_renew_without_grace(): void {
        global $DB;
        $this->prepare();
        $first = client_manager::create((object)['name' => 'Campus']);
        $client = self::only_client();
        $oldid = (int)$client->get('tokenid');
        $sink = $this->redirectEvents();

        $kit = client_manager::renew($client, 0);

        $this->assertNotSame($first->get_token(), $kit->get_token());
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $oldid]));
        $client = client_manager::get((int)$client->get('id'));
        $this->assertSame(substr($kit->get_token(), -4), $client->get('tokenhint'));
        $this->assertNull($client->get('prevtokenid'));
        $this->assertSame(0, (int)$client->get('prevtokenuntil'));
        $renewed = array_values(array_filter($sink->get_events(), static fn($e) => $e instanceof client_token_renewed));
        $this->assertSame(['name' => 'Campus', 'gracedays' => 0], $renewed[0]->other);
        $sink->close();
    }

    /**
     * Renewing with 7 days: the previous token works 7 more days; a second renewal deletes the one in its grace.
     *
     * @return void
     */
    public function test_renew_with_grace(): void {
        global $DB;
        $clock = $this->prepare();
        client_manager::create((object)['name' => 'Campus', 'expirymonths' => 6]);
        $client = self::only_client();
        $firstid = (int)$client->get('tokenid');

        $clock->bump(DAYSECS);
        client_manager::renew($client, client_manager::RENEW_GRACE_DEFAULT);

        $now = self::NOW + DAYSECS;
        $this->assertSame($firstid, (int)$client->get('prevtokenid'));
        $this->assertSame($now + 7 * DAYSECS, (int)$client->get('prevtokenuntil'));
        $this->assertSame($now + 7 * DAYSECS, (int)$DB->get_field('external_tokens', 'validuntil', ['id' => $firstid]));
        $this->assertSame(client_manager::get_valid_until(6, $now), (int)$client->get('timeexpires'));
        $secondid = (int)$client->get('tokenid');

        client_manager::renew($client, 1);

        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $firstid]));
        $this->assertSame($secondid, (int)$client->get('prevtokenid'));
        $this->assertSame($now + DAYSECS, (int)$client->get('prevtokenuntil'));
    }

    /**
     * The grace never makes the previous token last beyond its own expiry, nor brings back an expired one.
     *
     * @return void
     */
    public function test_renew_grace_within_expiry(): void {
        global $DB;
        $clock = $this->prepare();
        client_manager::create((object)['name' => 'Campus', 'expirymonths' => 3]);
        $client = self::only_client();
        $expires = (int)$client->get('timeexpires');
        $firstid = (int)$client->get('tokenid');

        $clock->set_to($expires - 2 * DAYSECS);
        client_manager::renew($client, 30);
        $this->assertSame($expires, (int)$client->get('prevtokenuntil'));
        $this->assertSame($expires, (int)$DB->get_field('external_tokens', 'validuntil', ['id' => $firstid]));

        $secondid = (int)$client->get('tokenid');
        $clock->set_to((int)$client->get('timeexpires') + DAYSECS);
        $this->assertSame(client::STATE_EXPIRED, $client->get_state());
        client_manager::renew($client, 7);
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $secondid]));
        $this->assertNull($client->get('prevtokenid'));
        $this->assertNotSame(client::STATE_EXPIRED, $client->get_state());
    }

    /**
     * Suspend and reactivate only change the state; a revoked client cannot change any more.
     *
     * @return void
     */
    public function test_suspend_reactivate_and_revoked(): void {
        $this->prepare();
        $client = $this->generator()->create_client(['name' => 'Campus']);
        $this->assertSame(client::STATE_ACTIVE, $client->get_state());
        $sink = $this->redirectEvents();

        client_manager::suspend($client);
        client_manager::suspend($client);
        $this->assertSame(client::STATE_SUSPENDED, $client->get_state());
        client_manager::reactivate($client);
        $this->assertSame(client::STATE_ACTIVE, $client->get_state());

        $events = $sink->get_events();
        $this->assertCount(1, array_filter($events, static fn($e) => $e instanceof client_suspended));
        $this->assertCount(1, array_filter($events, static fn($e) => $e instanceof client_reactivated));
        $sink->close();

        client_manager::revoke($client);
        foreach (['suspend', 'reactivate'] as $method) {
            $this->assert_fails_with('origin_client_revoked', fn() => client_manager::$method($client));
        }
        $this->assert_fails_with('origin_client_revoked', fn() => client_manager::renew($client, 0));
        $this->assert_fails_with('origin_client_revoked', fn() => client_manager::regenerate_registration($client));
    }

    /**
     * Revoking deletes the tokens, but keeps a complete registration and its deployments: nobody is unenrolled.
     *
     * @return void
     */
    public function test_revoke_keeps_complete_registration(): void {
        global $DB;
        $this->prepare();
        $client = $this->generator()->create_client(['name' => 'Campus']);
        $registrationid = (int)$client->get('ltiregistrationid');
        $tokenid = (int)$client->get('tokenid');
        $deploymentid = (int)$DB->get_field('enrol_lti_deployment', 'id', ['platformid' => $registrationid], MUST_EXIST);
        $course = $this->generator()->create_published_course(['category' => share::get_category()->id]);
        $learner = $this->getDataGenerator()->create_user();
        $instance = $DB->get_record('enrol', ['id' => $course->enrolid], '*', MUST_EXIST);
        $studentroles = get_archetype_roles('student');
        enrol_get_plugin('lti')->enrol_user($instance, $learner->id, (int)reset($studentroles)->id);
        $DB->insert_record('enrol_lti_users', (object)[
            'userid' => $learner->id,
            'toolid' => $course->toolid,
            'ltideploymentid' => $deploymentid,
            'timecreated' => self::NOW,
            'lastaccess' => self::NOW,
        ]);
        $sink = $this->redirectEvents();

        client_manager::revoke($client);

        $this->assertSame(client::STATE_REVOKED, $client->get_state());
        $this->assertNull($client->get('tokenid'));
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $tokenid]));
        $this->assertSame($registrationid, (int)$client->get('ltiregistrationid'));
        $this->assertTrue($DB->record_exists('enrol_lti_app_registration', ['id' => $registrationid]));
        $this->assertTrue($DB->record_exists('enrol_lti_deployment', ['id' => $deploymentid]));
        $this->assertTrue(is_enrolled(context_course::instance($course->id), $learner->id));
        $this->assertCount(1, array_filter($sink->get_events(), static fn($e) => $e instanceof client_revoked));
        $sink->close();
    }

    /**
     * Revoking a client whose registration is a draft deletes the draft, so its URL stops working.
     *
     * @return void
     */
    public function test_revoke_deletes_draft_registration(): void {
        global $DB;
        $this->prepare();
        client_manager::create((object)['name' => 'Campus']);
        $client = self::only_client();
        $registrationid = (int)$client->get('ltiregistrationid');

        client_manager::revoke($client);

        $this->assertFalse($DB->record_exists('enrol_lti_app_registration', ['id' => $registrationid]));
        $this->assertNull($client->get('ltiregistrationid'));
        $this->assertNull($client->get_registration_url());
        $this->assertSame(client::STATE_REVOKED, $client->get_state());
    }

    /**
     * A pending registration can be generated again; a complete one cannot.
     *
     * @return void
     */
    public function test_regenerate_registration(): void {
        global $DB;
        $this->prepare();
        client_manager::create((object)['name' => 'Campus']);
        $client = self::only_client();
        $old = $client->get_registration_url()->out(false);
        $oldid = (int)$client->get('ltiregistrationid');

        $new = client_manager::regenerate_registration($client);

        $this->assertNotSame($old, $new->out(false));
        $this->assertFalse($DB->record_exists('enrol_lti_app_registration', ['id' => $oldid]));
        $this->assertSame($new->out(false), $client->get_registration_url()->out(false));

        $complete = $this->generator()->create_client();
        $this->assert_fails_with('origin_client_notpending', fn() => client_manager::regenerate_registration($complete));
    }

    /**
     * Updating a client: its data, and the IP restriction of its token; nothing changed, no event.
     *
     * @return void
     */
    public function test_update(): void {
        global $DB;
        $this->prepare();
        client_manager::create((object)['name' => 'Campus']);
        $client = self::only_client();
        $sink = $this->redirectEvents();

        client_manager::update($client, (object)[
            'name' => 'Campus Norte',
            'url' => 'https://norte.example.org',
            'contact' => 'Ana',
            'iprestriction' => '10.0.0.1',
        ]);
        client_manager::update($client, (object)['name' => 'Campus Norte']);

        $this->assertSame('Campus Norte', $client->get('name'));
        $this->assertSame('Ana', $client->get('contact'));
        $this->assertSame('10.0.0.1', $DB->get_field('external_tokens', 'iprestriction', ['id' => $client->get('tokenid')]));
        $this->assertSame('10.0.0.1', $client->get('iprestriction'));
        $updated = array_values(array_filter($sink->get_events(), static fn($e) => $e instanceof client_updated));
        $this->assertCount(1, $updated);
        $this->assertSame(['name', 'url', 'contact', 'iprestriction'], $updated[0]->other['changed']);
        $sink->close();

        client_manager::update($client, (object)['iprestriction' => '']);
        $this->assertNull($DB->get_field('external_tokens', 'iprestriction', ['id' => $client->get('tokenid')]));
        $this->assertNull($client->get('iprestriction'));
    }

    /**
     * The scope of a client: its rules, and an exclusion only inside an included category.
     *
     * @return void
     */
    public function test_set_scope(): void {
        $this->prepare();
        $generator = $this->getDataGenerator();
        $shared = share::get_category();
        $a = $generator->create_category(['parent' => $shared->id]);
        $a1 = $generator->create_category(['parent' => $a->id]);
        $b = $generator->create_category(['parent' => $shared->id]);
        $course = $generator->create_course(['category' => $a1->id]);
        $outside = $generator->create_course(['category' => $b->id]);
        $client = $this->generator()->create_client();
        $sink = $this->redirectEvents();

        client_manager::set_scope($client, client::SCOPE_SELECTION, [
            ['itemtype' => client_filter::ITEM_CATEGORY, 'itemid' => $a->id, 'included' => client_filter::INCLUDED],
            ['itemtype' => client_filter::ITEM_CATEGORY, 'itemid' => $a1->id, 'included' => client_filter::EXCLUDED],
            ['itemtype' => client_filter::ITEM_COURSE, 'itemid' => $outside->id, 'included' => client_filter::INCLUDED],
        ]);

        $this->assertSame(client::SCOPE_SELECTION, $client->get('scope'));
        $this->assertCount(3, client_manager::get_scope_rules($client));
        $event = array_values(array_filter($sink->get_events(), static fn($e) => $e instanceof client_scope_updated))[0];
        $this->assertSame(['name' => $client->get('name'), 'scope' => client::SCOPE_SELECTION, 'rules' => 3], $event->other);
        $sink->close();

        // Excluding a category or a course that no included category holds.
        $include = static fn($type, $id) => ['itemtype' => $type, 'itemid' => $id, 'included' => client_filter::INCLUDED];
        $exclude = static fn($type, $id) => ['itemtype' => $type, 'itemid' => $id, 'included' => client_filter::EXCLUDED];
        $rules = [
            [$exclude('category', $a->id)],
            [$include('category', $b->id), $exclude('category', $a1->id)],
            [$include('category', $b->id), $exclude('course', $course->id)],
        ];
        foreach ($rules as $set) {
            $this->assert_fails_with('origin_scope_invalidexclude', fn() => client_manager::set_scope(
                $client,
                client::SCOPE_SELECTION,
                $set
            ));
        }
        $this->assertCount(3, client_manager::get_scope_rules($client));

        client_manager::set_scope($client, client::SCOPE_ALL, []);
        $this->assertSame(client::SCOPE_ALL, $client->get('scope'));
        $this->assertSame([], client_manager::get_scope_rules($client));
    }

    /**
     * Lists and counts: by state, search, expiring, inactive and tokens without client.
     *
     * @return void
     */
    public function test_lists_and_counts(): void {
        global $DB;
        $this->prepare();
        $generator = $this->generator();
        $active = $generator->create_client([
            'name' => 'Campus Norte',
            'url' => 'https://norte.example.org',
            'lastaccess' => self::NOW - HOURSECS,
        ]);
        $expiring = $generator->create_client(['name' => 'Campus Sur', 'timeexpires' => self::NOW + 10 * DAYSECS]);
        $pending = $generator->create_client(['name' => 'Campus Este', 'registration' => 'draft']);
        $suspended = $generator->create_client(['name' => 'Campus Oeste', 'status' => client::STATUS_SUSPENDED]);
        $generator->create_client(['name' => 'Campus Revocado', 'status' => client::STATUS_REVOKED, 'token' => false]);
        $generator->create_client(['name' => 'Campus Viejo', 'timeexpires' => self::NOW - DAYSECS]);
        // Old enough to be inactive, and never used.
        $DB->set_field(client::TABLE, 'timecreated', self::NOW - 100 * DAYSECS, ['id' => $expiring->get('id')]);
        $DB->set_field(client::TABLE, 'timecreated', self::NOW - 100 * DAYSECS, ['id' => $active->get('id')]);

        $this->assertSame([
            client::STATE_REVOKED => 1,
            client::STATE_SUSPENDED => 1,
            client::STATE_EXPIRED => 1,
            client::STATE_PENDING => 1,
            client::STATE_ACTIVE => 2,
        ], client_manager::count_by_state());

        $list = client_manager::get_list([], 0, 4);
        $this->assertSame(6, $list['total']);
        $this->assertCount(4, $list['clients']);
        $this->assertSame('Campus Este', $list['clients'][0]->client->get('name'));

        $list = client_manager::get_list(['state' => client::STATE_ACTIVE], 0, 20);
        $this->assertSame(2, $list['total']);
        $byname = [];
        foreach ($list['clients'] as $item) {
            $byname[$item->client->get('name')] = $item;
        }
        $this->assertSame(self::NOW - HOURSECS, $byname['Campus Norte']->lastaccess);
        $this->assertSame(0, $byname['Campus Sur']->lastaccess);
        $this->assertSame(client::STATE_ACTIVE, $byname['Campus Sur']->state);

        $list = client_manager::get_list(['search' => 'NORTE.example'], 0, 20);
        $this->assertSame([(int)$active->get('id')], array_map(static fn($i) => (int)$i->client->get('id'), $list['clients']));
        $this->assertSame(1, client_manager::get_list(['state' => client::STATE_PENDING], 0, 20)['total']);
        $this->assertSame(
            (int)$pending->get('id'),
            (int)client_manager::get_list(['state' => client::STATE_PENDING], 0, 20)['clients'][0]->client->get('id')
        );
        $this->assertSame(
            (int)$suspended->get('id'),
            (int)client_manager::get_list(['state' => client::STATE_SUSPENDED], 0, 20)['clients'][0]->client->get('id')
        );

        $this->assertSame([(int)$expiring->get('id')], array_map(
            static fn(client $c) => (int)$c->get('id'),
            client_manager::get_expiring(30)
        ));
        $this->assertSame([], client_manager::get_expiring(5));
        $this->assertSame([(int)$expiring->get('id')], array_map(
            static fn(client $c) => (int)$c->get('id'),
            client_manager::get_inactive(90)
        ));

        // Tokens of clients, current or in their grace, are linked; one made by hand is not.
        $this->assertSame(0, client_manager::count_unlinked_tokens());
        $DB->insert_record('external_tokens', (object)[
            'token' => md5('phpunit-hand-made-token'),
            'tokentype' => EXTERNAL_TOKEN_PERMANENT,
            'userid' => $this->getDataGenerator()->create_user()->id,
            'externalserviceid' => site_setup::get_service()->id,
            'contextid' => context_system::instance()->id,
            'creatorid' => get_admin()->id,
            'timecreated' => self::NOW,
        ]);
        $this->assertSame(1, client_manager::count_unlinked_tokens());
        $this->assertSame((int)$active->get('id'), (int)client_manager::get_by_userid((int)$active->get('userid'))->get('id'));
        $this->assertNull(client_manager::get_by_userid(0));
    }

    /**
     * Activity of a client: learners from enrol_lti_users, launches from the course views of the standard log.
     *
     * @return void
     */
    public function test_get_activity(): void {
        global $DB;
        $this->prepare();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        $client = $this->generator()->create_client(['lastaccess' => self::NOW - DAYSECS]);
        $other = $this->generator()->create_client();
        $deploymentid = (int)$DB->get_field('enrol_lti_deployment', 'id', ['platformid' => $client->get('ltiregistrationid')]);
        $course = $this->generator()->create_published_course([
            'category' => share::get_category()->id,
            'fullname' => 'Leadership',
        ]);
        $notopened = $this->getDataGenerator()->create_course();
        $recent = $this->getDataGenerator()->create_user();
        $old = $this->getDataGenerator()->create_user();
        foreach ([$recent->id => self::NOW - DAYSECS, $old->id => self::NOW - 60 * DAYSECS] as $userid => $lastaccess) {
            $DB->insert_record('enrol_lti_users', (object)[
                'userid' => $userid,
                'toolid' => $course->toolid,
                'ltideploymentid' => $deploymentid,
                'timecreated' => self::NOW - 90 * DAYSECS,
                'lastaccess' => $lastaccess,
            ]);
        }
        // Views: two in the last 30 days, one 40 days ago, and others that do not count.
        $this->log_view($recent->id, $course->id, self::NOW - DAYSECS);
        $this->log_view($recent->id, $course->id, self::NOW - 2 * DAYSECS);
        $this->log_view($old->id, $course->id, self::NOW - 40 * DAYSECS);
        $this->log_view($recent->id, $course->id, self::NOW - 70 * DAYSECS);
        $this->log_view($recent->id, $notopened->id, self::NOW - DAYSECS);
        $this->log_view($recent->id, $course->id, self::NOW - DAYSECS, 1);

        $activity = client_manager::get_activity($client);

        $this->assertSame(self::NOW - DAYSECS, $activity['lastaccess']);
        $this->assertSame(2, $activity['learners']);
        $this->assertSame(1, $activity['learnersrecent']);
        $this->assertSame(2, $activity['launches']);
        $this->assertCount(client_manager::ACTIVITY_WEEKS, $activity['weeks']);
        $this->assertSame([0, 0, 1, 0, 0, 0, 0, 2], array_column($activity['weeks'], 'launches'));
        $this->assertSame(self::NOW - client_manager::ACTIVITY_WEEKS * WEEKSECS, $activity['weeks'][0]['start']);
        $this->assertSame([['courseid' => (int)$course->id, 'name' => 'Leadership', 'launches' => 2]], $activity['courses']);

        $this->assertSame([(int)$client->get('id') => 2], client_manager::count_launches([$client, $other]));
        $this->assertSame(2, client_manager::count_learners([$client, $other]));

        // Without the standard log there are no launches, but there are learners.
        set_config('enabled_stores', '', 'tool_log');
        $activity = client_manager::get_activity($client);
        $this->assertNull($activity['launches']);
        $this->assertNull($activity['weeks']);
        $this->assertSame(2, $activity['learners']);
        $this->assertNull(client_manager::count_launches([$client]));
    }

    /**
     * The kit of a client whose registration is complete has no registration URL.
     *
     * @return void
     */
    public function test_kit_of_registered_client(): void {
        global $PAGE;
        $this->prepare();
        $client = $this->generator()->create_client(['name' => 'Campus']);

        $kit = client_manager::renew($client, 0);

        $this->assertNull($kit->get_registrationurl());
        $text = $kit->get_copy_all_text();
        $this->assertStringContainsString($kit->get_token(), $text);
        $this->assertStringNotContainsString('register.php', $text);
        $data = $kit->export_for_template($PAGE->get_renderer('core'));
        $this->assertFalse($data['hasregistration']);
        $this->assertSame($kit->get_token(), $data['token']);
    }

    /**
     * Who gets the warning of the expiry: the administrators and the users listed who manage the provider.
     *
     * @return void
     */
    public function test_get_expiry_recipients(): void {
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/tresipuntmarket:manageprovider', CAP_ALLOW, $roleid, context_system::instance()->id);
        role_assign($roleid, $manager->id, context_system::instance()->id);
        $other = $this->getDataGenerator()->create_user();

        $this->assertSame([(int)get_admin()->id], array_keys(client_manager::get_expiry_recipients()));

        set_config(client_manager::SETTING_EXPIRYNOTIFY, "admins, {$manager->id}, {$other->id}", share::COMPONENT);
        $ids = array_keys(client_manager::get_expiry_recipients());
        sort($ids);
        $this->assertSame([(int)get_admin()->id, (int)$manager->id], $ids);

        set_config(client_manager::SETTING_EXPIRYNOTIFY, (string)$manager->id, share::COMPONENT);
        $this->assertSame([(int)$manager->id], array_keys(client_manager::get_expiry_recipients()));
    }

    /**
     * The settings of the access, with their defaults.
     *
     * @return void
     */
    public function test_settings(): void {
        $this->resetAfterTest();
        $this->assertSame(client::EXPIRY_DEFAULT, client_manager::get_default_expiry());
        $this->assertSame(client_manager::EXPIRYWARN_DEFAULT, client_manager::get_expiry_warn_days());
        $this->assertSame(client_manager::INACTIVEDAYS_DEFAULT, client_manager::get_inactive_days());

        set_config(client_manager::SETTING_EXPIRY, 0, share::COMPONENT);
        set_config(client_manager::SETTING_EXPIRYWARN, 0, share::COMPONENT);
        $this->assertSame(0, client_manager::get_default_expiry());
        $this->assertSame(0, client_manager::get_expiry_warn_days());
        set_config(client_manager::SETTING_EXPIRY, 5, share::COMPONENT);
        $this->assertSame(client::EXPIRY_DEFAULT, client_manager::get_default_expiry());

        $this->assertSame(0, client_manager::get_valid_until(0, self::NOW));
        $this->assertSame(strtotime('2027-06-01 10:00:00 UTC'), client_manager::get_valid_until(12, self::NOW));
    }

    /**
     * Write a course view in the standard log, as \core\event\course_viewed does.
     *
     * @param int $userid User
     * @param int $courseid Course
     * @param int $time Unix time
     * @param int $anonymous 1 for an anonymous view
     * @return void
     */
    private function log_view(int $userid, int $courseid, int $time, int $anonymous = 0): void {
        global $DB;
        $context = context_course::instance($courseid);
        $DB->insert_record('logstore_standard_log', (object)[
            'eventname' => '\core\event\course_viewed',
            'component' => 'core',
            'action' => 'viewed',
            'target' => 'course',
            'crud' => 'r',
            'edulevel' => 2,
            'contextid' => $context->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $courseid,
            'userid' => $userid,
            'courseid' => $courseid,
            'anonymous' => $anonymous,
            'other' => 'N;',
            'timecreated' => $time,
            'origin' => 'web',
        ]);
    }
}
