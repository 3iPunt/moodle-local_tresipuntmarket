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

use core\hook\after_config;
use local_tresipuntmarket\hook_callbacks;
use moodle_exception;

/**
 * Tests of the gate that stops the LTI launches of the client sites that are not active, and those of the courses a
 * client does not see.
 *
 * The id_tokens here are built by the test, with a fictitious signature: the gate reads them without checking it.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\lti_gate
 * @covers      \local_tresipuntmarket\local\origin\lti_registration
 * @covers      \local_tresipuntmarket\hook_callbacks
 */
final class lti_gate_test extends \advanced_testcase {
    /** @var string Platform of the client site. */
    private const ISS = 'https://client.example.com';

    /** @var string Its client_id. */
    private const CLIENTID = 'abc123';

    /** @var string|null $SCRIPT before the test. */
    private ?string $script = null;

    /** @var array $_REQUEST before the test. */
    private array $request = [];

    /** @var array $_POST before the test. */
    private array $post = [];

    /**
     * Keep $SCRIPT and the request, which the tests of the hook change.
     *
     * @return void
     */
    protected function setUp(): void {
        global $SCRIPT;
        parent::setUp();
        $this->script = $SCRIPT;
        $this->request = $_REQUEST;
        $this->post = $_POST;
    }

    /**
     * Put back $SCRIPT and the request.
     *
     * @return void
     */
    protected function tearDown(): void {
        global $SCRIPT;
        $SCRIPT = $this->script;
        $_REQUEST = $this->request;
        $_POST = $this->post;
        parent::tearDown();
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
     * A client with a complete registration of ISS and CLIENTID.
     *
     * @param array $record Fields of the client
     * @return client
     */
    private function create_client(array $record = []): client {
        $this->resetAfterTest();
        return $this->generator()->create_client($record + [
            'platformid' => self::ISS,
            'clientid' => self::CLIENTID,
        ]);
    }

    /**
     * An id_token of a launch, with a fictitious signature.
     *
     * @param array $claims Claims of its body
     * @return string
     */
    private static function id_token(array $claims): string {
        $encode = static fn(array $part): string => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');
        return $encode(['alg' => 'RS256', 'kid' => 'test']) . '.' . $encode($claims) . '.c2lnbmF0dXJl';
    }

    /**
     * The claims of a launch of a published course.
     *
     * @param string|null $uuid Uuid of the published course, null for none (deep linking)
     * @param string|array $aud Audience: the client_id, or a list that starts with it
     * @return array
     */
    private static function claims(?string $uuid, $aud = self::CLIENTID): array {
        $claims = ['iss' => self::ISS, 'aud' => $aud, 'nonce' => 'nonce-test'];
        if ($uuid !== null) {
            $claims[lti_gate::CLAIM_CUSTOM] = ['id' => $uuid];
        }
        return $claims;
    }

    /**
     * The reason in each state, by client_id or by the id of the registration, and only on login.php.
     *
     * @return void
     */
    public function test_get_block_reason(): void {
        $client = $this->create_client();
        $uniqueid = $client->get_registration()->uniqueid;
        $byclientid = ['iss' => self::ISS, 'client_id' => self::CLIENTID];
        $byid = ['iss' => self::ISS, 'id' => $uniqueid];

        $this->assertNull(lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, $byclientid));

        client_manager::suspend($client);
        $this->assertSame(client::STATE_SUSPENDED, lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, $byclientid));
        $this->assertSame(client::STATE_SUSPENDED, lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, $byid));
        $this->assertNull(lti_gate::get_block_reason('/enrol/lti/launch.php', $byclientid));
        $this->assertNull(lti_gate::get_block_reason('/course/view.php', $byclientid));

        client_manager::reactivate($client);
        $client->set('timeexpires', time() - 1);
        $client->update();
        $this->assertSame(client::STATE_EXPIRED, lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, $byclientid));

        $this->setAdminUser();
        client_manager::revoke($client);
        $this->assertSame(client::STATE_REVOKED, lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, $byclientid));
    }

    /**
     * login.php takes the id when client_id is empty(), "0" included: the gate does the same, so client_id=0 does not
     * get past it.
     *
     * @return void
     */
    public function test_login_with_client_id_zero(): void {
        $client = $this->create_client(['status' => client::STATUS_SUSPENDED]);
        $uniqueid = $client->get_registration()->uniqueid;

        foreach (['0', ''] as $clientid) {
            $this->assertSame(
                client::STATE_SUSPENDED,
                lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, [
                    'iss' => self::ISS,
                    'client_id' => $clientid,
                    'id' => $uniqueid,
                ]),
                'client_id=' . $clientid
            );
        }
        // Anything but text makes enrol_lti fail by itself.
        $this->assertNull(lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, ['iss' => [self::ISS], 'id' => $uniqueid]));
    }

    /**
     * The issuer is read as enrol_lti reads it, without cleaning it as a URL: an issuer that PARAM_URL empties (a host
     * with "_") still finds its registration.
     *
     * @return void
     */
    public function test_login_with_issuer_as_sent(): void {
        $iss = 'https://client_one.example.com';
        $this->assertSame('', clean_param($iss, PARAM_URL));
        $this->create_client(['platformid' => $iss, 'status' => client::STATUS_SUSPENDED]);

        $this->assertSame(
            client::STATE_SUSPENDED,
            lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, ['iss' => $iss, 'client_id' => self::CLIENTID])
        );
    }

    /**
     * A registration no client owns, an unknown one or missing parameters: the launch goes on.
     *
     * @return void
     */
    public function test_without_client(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->get_plugin_generator('enrol_lti')->create_application_registration([
            'name' => 'Another platform',
            'platformid' => self::ISS,
            'clientid' => self::CLIENTID,
            'authrequesturl' => self::ISS . '/mod/lti/auth.php',
            'jwksurl' => self::ISS . '/mod/lti/certs.php',
            'accesstokenurl' => self::ISS . '/mod/lti/token.php',
        ]);

        $this->assertNull(lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, ['iss' => self::ISS, 'client_id' => self::CLIENTID]));
        $this->assertNull(lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, ['iss' => self::ISS, 'client_id' => 'unknown']));
        $this->assertNull(lti_gate::get_block_reason(lti_gate::LOGIN_SCRIPT, []));
        $this->assertNull(lti_gate::get_block_reason(lti_gate::LAUNCH_SCRIPT, [
            'id_token' => self::id_token(self::claims(null)),
        ]));
    }

    /**
     * The launches: the state of the client by the iss and aud of the id_token, and its scope by the course launched,
     * also in a deep link and in a launch cached in the session.
     *
     * @return void
     */
    public function test_launch_state_and_scope(): void {
        global $SESSION;
        $this->resetAfterTest();
        $this->setAdminUser();
        site_setup::run(new setup_options(0, 'Shared courses'));
        $shared = share::get_category();
        $inside = $this->generator()->create_published_course(['category' => $shared->id]);
        $outside = $this->generator()->create_published_course(['category' => $shared->id]);
        $client = $this->create_client([
            'scope' => client::SCOPE_SELECTION,
            'rules' => [['itemtype' => client_filter::ITEM_COURSE, 'itemid' => $inside->id, 'included' => client_filter::INCLUDED]],
        ]);
        $launch = fn(string $uuid, $aud = self::CLIENTID) => ['id_token' => self::id_token(self::claims($uuid, $aud))];

        $out = lti_gate::REASON_OUTOFSCOPE;
        $this->assertNull(lti_gate::get_block_reason(lti_gate::LAUNCH_SCRIPT, $launch($inside->uuid)));
        $this->assertSame($out, lti_gate::get_block_reason(lti_gate::LAUNCH_SCRIPT, $launch($outside->uuid)));
        $this->assertSame(
            lti_gate::REASON_OUTOFSCOPE,
            lti_gate::get_block_reason(lti_gate::LAUNCH_SCRIPT, $launch($outside->uuid, [self::CLIENTID, 'other']))
        );
        $this->assertSame($out, lti_gate::get_block_reason(lti_gate::DEEPLINK_SCRIPT, $launch($outside->uuid)));
        // A deep link without a course says nothing about the scope.
        $deeplink = ['id_token' => self::id_token(self::claims(null))];
        $this->assertNull(lti_gate::get_block_reason(lti_gate::DEEPLINK_SCRIPT, $deeplink));
        // Not a JWT: enrol_lti refuses it by itself.
        $this->assertNull(lti_gate::get_block_reason(lti_gate::LAUNCH_SCRIPT, ['id_token' => 'not-a-jwt']));

        // A launch cached in the session, alone or with a posted one that is fine.
        $SESSION->enrol_lti_launch = ['lti1p3_launch_test' => serialize(self::claims($outside->uuid))];
        $this->assertSame(
            lti_gate::REASON_OUTOFSCOPE,
            lti_gate::get_block_reason(lti_gate::LAUNCH_SCRIPT, ['launchid' => 'lti1p3_launch_test'])
        );
        $this->assertSame(
            lti_gate::REASON_OUTOFSCOPE,
            lti_gate::get_block_reason(lti_gate::LAUNCH_SCRIPT, $launch($inside->uuid) + ['launchid' => 'lti1p3_launch_test'])
        );
        $this->assertNull(lti_gate::get_block_reason(lti_gate::LAUNCH_SCRIPT, ['launchid' => 'unknown']));

        // The whole offer: any course opens.
        client_manager::set_scope($client, client::SCOPE_ALL, []);
        $this->assertNull(lti_gate::get_block_reason(lti_gate::LAUNCH_SCRIPT, $launch($outside->uuid)));

        // A suspended client opens nothing.
        client_manager::suspend($client);
        $this->assertSame(client::STATE_SUSPENDED, lti_gate::get_block_reason(lti_gate::LAUNCH_SCRIPT, $launch($inside->uuid)));
    }

    /**
     * The scripts are recognised by their path normalised and by the file that runs.
     *
     * @return void
     */
    public function test_match_script(): void {
        global $CFG;
        $this->assertSame(lti_gate::LOGIN_SCRIPT, lti_gate::match_script('/enrol/lti/login.php'));
        $this->assertSame(lti_gate::LOGIN_SCRIPT, lti_gate::match_script('/enrol//lti/./login.php'));
        $this->assertSame(lti_gate::LOGIN_SCRIPT, lti_gate::match_script('/ENROL/LTI/Login.php'));
        $this->assertSame(lti_gate::LAUNCH_SCRIPT, lti_gate::match_script('/enrol/x/../lti/launch.php'));
        $this->assertSame(lti_gate::DEEPLINK_SCRIPT, lti_gate::match_script('\\enrol\\lti\\launch_deeplink.php'));
        $this->assertNull(lti_gate::match_script('/enrol/lti/login.php.bak'));
        $this->assertNull(lti_gate::match_script('/login/index.php'));
        $this->assertNull(lti_gate::match_script(''));

        $this->assertSame(lti_gate::DEEPLINK_SCRIPT, lti_gate::match_script('', $CFG->dirroot . '/enrol/lti/launch_deeplink.php'));
        $this->assertSame(lti_gate::LOGIN_SCRIPT, lti_gate::match_script('/other', $CFG->dirroot . '/enrol/lti/../lti/login.php'));
        $this->assertNull(lti_gate::match_script('', $CFG->dirroot . '/login/index.php'));
        $this->assertNull(lti_gate::match_script('', $CFG->dirroot . '/enrol/lti/missing/login.php'));
    }

    /**
     * The hook stops the login (from the raw request) and the launch (from the posted id_token) of a suspended client
     * with origin_launchblocked, and does nothing anywhere else.
     *
     * @return void
     */
    public function test_hook(): void {
        global $SCRIPT;
        $client = $this->create_client(['status' => client::STATUS_SUSPENDED]);
        $_REQUEST = ['iss' => self::ISS, 'client_id' => '0', 'id' => $client->get_registration()->uniqueid];
        $_POST = ['id_token' => self::id_token(self::claims(null))];

        $SCRIPT = '/course/view.php';
        hook_callbacks::after_config(new after_config());

        foreach ([lti_gate::LOGIN_SCRIPT, '/enrol//lti/launch.php'] as $script) {
            $SCRIPT = $script;
            try {
                hook_callbacks::after_config(new after_config());
                $this->fail('Expected origin_launchblocked on ' . $script);
            } catch (moodle_exception $e) {
                $this->assertSame('origin_launchblocked', $e->errorcode);
                $this->assertStringContainsString(get_string('origin_launchblocked_suspended', share::COMPONENT), $e->getMessage());
            }
        }

        $this->setAdminUser();
        client_manager::reactivate($client);
        hook_callbacks::after_config(new after_config());
        $this->assertSame(client::STATE_ACTIVE, $client->get_state());
    }

    /**
     * Before the upgrade that installs the provider (an older version of the plugin), the gate lets everything go,
     * as it did before the provider existed.
     *
     * @return void
     */
    public function test_hook_before_upgrade(): void {
        global $SCRIPT;
        $client = $this->create_client(['status' => client::STATUS_SUSPENDED]);
        $_REQUEST = ['iss' => self::ISS, 'client_id' => self::CLIENTID];
        $SCRIPT = lti_gate::LOGIN_SCRIPT;
        set_config('version', share::ORIGIN_VERSION - 1, share::COMPONENT);

        $this->assertFalse(share::is_origin_installed());
        hook_callbacks::after_config(new after_config());
        $this->assertSame(client::STATE_SUSPENDED, $client->get_state());
    }
}
