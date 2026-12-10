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

namespace local_tresipuntmarket\check;

use context_system;
use core\check\result;
use local_tresipuntmarket\check\general\share as share_check;
use local_tresipuntmarket\check\origin\access;
use local_tresipuntmarket\check\origin\clients;
use local_tresipuntmarket\check\origin\frames;
use local_tresipuntmarket\check\origin\offer;
use local_tresipuntmarket\check\origin\origin_check;
use local_tresipuntmarket\check\origin\role;
use local_tresipuntmarket\check\origin\site;
use local_tresipuntmarket\check\origin\tasks;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\local\origin\site_setup;

/**
 * Tests of the checks of the catalogue provider (Provider › Health), each one fine and with its problems, and of the
 * lists of check\manager.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\check\origin\origin_check
 * @covers      \local_tresipuntmarket\check\origin\site
 * @covers      \local_tresipuntmarket\check\origin\role
 * @covers      \local_tresipuntmarket\check\origin\frames
 * @covers      \local_tresipuntmarket\check\origin\offer
 * @covers      \local_tresipuntmarket\check\origin\clients
 * @covers      \local_tresipuntmarket\check\origin\access
 * @covers      \local_tresipuntmarket\check\origin\tasks
 * @covers      \local_tresipuntmarket\check\manager
 */
final class origin_checks_test extends \advanced_testcase {
    /** @var string Component. */
    private const COMPONENT = 'local_tresipuntmarket';

    /** @var \core_course_category Shared category. */
    private \core_course_category $category;

    /**
     * A site with everything the client sites need on, as an administrator: web services with REST, LTI publishing
     * and frame embedding; "Share my courses" on, with a category and no course offered yet.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        // On an HTTPS site the mobile web service gives webservice/rest:use to every authenticated user.
        unassign_capability(share_check::REST_CAPABILITY, $CFG->defaultuserroleid);
        set_config('enablewebservices', 1);
        set_config('webserviceprotocols', 'rest');
        set_config('allowframembedding', 1);
        \core\plugininfo\enrol::enable_plugin('lti', 1);
        \core\plugininfo\auth::enable_plugin('lti', 1);
        $this->category = $this->getDataGenerator()->create_category(['name' => 'Shared']);
        set_config(share::SETTING_ENABLED, 1, share::COMPONENT);
        set_config(share::SETTING_CATEGORY, $this->category->id, share::COMPONENT);
    }

    /**
     * The generator of the plugin.
     *
     * @return \local_tresipuntmarket_generator
     */
    private function market(): \local_tresipuntmarket_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
    }

    /**
     * The role of the client sites, as "Prepare this site" creates it.
     *
     * @return int Role id
     */
    private function create_client_role(): int {
        $roleid = create_role('Client site', site_setup::ROLE_SHORTNAME, '');
        set_role_contextlevels($roleid, [CONTEXT_SYSTEM]);
        foreach (site_setup::ROLE_CAPABILITIES as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, context_system::instance()->id);
        }
        return $roleid;
    }

    /**
     * The site: fine with every part on; with REST off, an error that sends to "Prepare this site" and, by hand, to the
     * page of the protocols; without moodle/site:config, the same without links.
     *
     * @return void
     */
    public function test_site(): void {
        $check = new site();
        $this->assertSame(result::OK, $check->get_result()->get_status());
        $this->assertSame(get_string('check_origin_site_ok', self::COMPONENT), (string)$check->get_result()->get_summary());
        $this->assertSame(site::PARTS, array_column($check->get_parts(), 'id'));
        $this->assertNull($check->get_action_link());

        set_config('webserviceprotocols', '');
        $check = new site();
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
        $rest = get_string('check_origin_site_part_rest', self::COMPONENT);
        $this->assertStringContainsString($rest, (string)$check->get_result()->get_summary());
        $parts = array_column($check->get_parts(), 'ok', 'id');
        $this->assertFalse($parts['rest']);
        $this->assertTrue($parts['webservices']);
        $link = $check->get_action_link();
        $this->assertStringContainsString('/local/tresipuntmarket/panel/origin_setup.php', $link->url->out(false));
        $this->assertSame(get_string('check_origin_fix_prepare', self::COMPONENT), $link->text);
        $this->assertStringContainsString('section=webserviceprotocols', $check->get_secondary_link()->url->out(false));
        $this->assertSame(get_string('check_origin_site_problem', self::COMPONENT), $check->get_problem_title());

        $this->setUser($this->getDataGenerator()->create_user());
        $check = new site();
        $this->assertNull($check->get_action_link());
        $this->assertNull($check->get_secondary_link());
        $this->assertStringContainsString(
            get_string('check_origin_noconfig', self::COMPONENT),
            (string)$check->get_result()->get_summary()
        );
    }

    /**
     * The role: an error until it exists with its two permissions; an error for users with :consume and without
     * webservice/rest:use. A client whose user does not have the role is said by the check "access", not here.
     *
     * @return void
     */
    public function test_role(): void {
        $check = new role();
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
        $this->assertStringContainsString(site_setup::ROLE_CAPABILITIES[1], (string)$check->get_result()->get_summary());

        $roleid = $this->create_client_role();
        $check = new role();
        $this->assertSame(result::OK, $check->get_result()->get_status(), (string)$check->get_result()->get_summary());

        // A user of a token created by hand, with a role that only allows :consume.
        $consumeonly = $this->getDataGenerator()->create_role(['shortname' => 'tmarketconsume']);
        assign_capability(share::CAPABILITY, CAP_ALLOW, $consumeonly, context_system::instance()->id);
        $user = $this->getDataGenerator()->create_user();
        role_assign($consumeonly, $user->id, context_system::instance()->id);
        $check = new role();
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
        $this->assertStringContainsString(
            get_string('check_origin_role_restuse', self::COMPONENT, share::CAPABILITY),
            (string)$check->get_result()->get_summary()
        );
        $this->assertStringContainsString('/admin/roles/manage.php', $check->get_action_link()->url->out(false));

        // With the role of the clients too, nothing is missing.
        role_assign($roleid, $user->id, context_system::instance()->id);
        $this->assertSame(result::OK, (new role())->get_result()->get_status());

        // A client whose service user has no role: the check "access" says it, once.
        $this->market()->create_client();
        $this->assertSame(result::OK, (new role())->get_result()->get_status());
        $this->assertSame(result::ERROR, (new access())->get_result()->get_status());
    }

    /**
     * The access of each client: fine with a client created by the provider; one error per client with every link
     * that fails, and the page that fixes the first one; a warning for a suspended client; revoked ones do not count.
     *
     * @return void
     */
    public function test_access(): void {
        global $DB;
        $check = new access();
        $this->assertSame(result::OK, $check->get_result()->get_status());
        $this->assertSame(get_string('check_origin_access_none', self::COMPONENT), (string)$check->get_result()->get_summary());

        $this->create_client_role();
        client_manager::create((object)['name' => 'Campus Norte']);
        $created = client::get_record(['name' => 'Campus Norte']);
        $check = new access();
        $this->assertSame(result::OK, $check->get_result()->get_status(), (string)$check->get_result()->get_summary());
        $this->assertSame(
            get_string('check_origin_access_ok_one', self::COMPONENT, 1),
            (string)$check->get_result()->get_summary()
        );

        // Created before the fix of its email: an incomplete profile, which "Review and repair" puts back.
        $DB->set_field('user', 'email', '', ['id' => $created->get('userid')]);
        $check = new access();
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
        $summary = (string)$check->get_result()->get_summary();
        $this->assertStringContainsString('«Campus Norte»', $summary);
        $this->assertStringContainsString(get_string('origin_access_profile', self::COMPONENT), $summary);
        $this->assertStringContainsString('/panel/origin_setup.php', $check->get_action_link()->url->out(false));
        $this->assertSame(get_string('check_origin_fix_prepare', self::COMPONENT), (string)$check->get_action_link()->text);

        // Without moodle/site:config, the same without a link.
        $manager = $this->getDataGenerator()->create_user();
        $this->setUser($manager);
        $check = new access();
        $this->assertNull($check->get_action_link());
        $this->assertStringContainsString(
            get_string('check_origin_noconfig', self::COMPONENT),
            (string)$check->get_result()->get_summary()
        );
        $this->setAdminUser();

        // A user chosen by hand without the role: the role is put back; its token expired, which needs "Renew".
        $other = $this->market()->create_client(['name' => 'Campus Sur', 'timeexpires' => time() - DAYSECS]);
        $check = new access();
        $problems = array_column($check->get_problems(), 'message');
        $this->assertCount(2, $problems);
        $sur = array_values(array_filter($problems, static fn($m) => strpos($m, '«Campus Sur»') !== false))[0];
        $this->assertStringContainsString(
            get_string('origin_access_role', self::COMPONENT, site_setup::get_role()->name),
            $sur
        );
        $this->assertStringContainsString(get_string('origin_access_token_expired', self::COMPONENT, userdate(
            (int)$other->get('timeexpires'),
            get_string('strftimedate', 'langconfig')
        )), $sur);

        // A suspended client is a warning; a revoked one does not count.
        $created->set('status', client::STATUS_REVOKED);
        $created->update();
        $other->set('status', client::STATUS_SUSPENDED);
        $other->update();
        $check = new access();
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
        $this->assertCount(1, $check->get_problems());

        // Only the token left: the link goes to the record of the client, to renew it.
        role_assign(site_setup::get_role()->id, $other->get('userid'), context_system::instance()->id);
        $check = new access();
        $this->assertSame(
            (new \moodle_url('/local/tresipuntmarket/panel/origin_client.php', ['id' => $other->get('id')]))->out(false),
            $check->get_action_link()->url->out(false)
        );
        $this->assertSame(get_string('check_origin_access_fix_renew', self::COMPONENT), (string)$check->get_action_link()->text);

        // A suspended user: the link goes to the user.
        $DB->set_field('user', 'suspended', 1, ['id' => $other->get('userid')]);
        $check = new access();
        $this->assertStringContainsString('/user/editadvanced.php', $check->get_action_link()->url->out(false));
    }

    /**
     * Frame embedding: fine when allowed; information without active clients; a warning with them.
     *
     * @return void
     */
    public function test_frames(): void {
        $this->assertSame(result::OK, (new frames())->get_result()->get_status());

        set_config('allowframembedding', 0);
        $check = new frames();
        $this->assertSame(result::INFO, $check->get_result()->get_status());
        $this->assertNull($check->get_action_link());

        $this->market()->create_client(['registration' => 'draft']);
        $this->assertSame(result::INFO, (new frames())->get_result()->get_status());

        $this->market()->create_client();
        $check = new frames();
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
        $this->assertSame(
            get_string('check_origin_frames_warning_one', self::COMPONENT, 1),
            (string)$check->get_result()->get_summary()
        );
        $this->assertStringContainsString('section=httpsecurity', $check->get_action_link()->url->out(false));
    }

    /**
     * The offer: an error without a category; a warning with nothing offered; a warning with courses not ready, that
     * sends to them.
     *
     * @return void
     */
    public function test_offer(): void {
        $check = new offer();
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
        $this->assertSame(
            get_string('check_origin_offer_none', self::COMPONENT, 'Shared'),
            (string)$check->get_result()->get_summary()
        );

        $this->market()->create_published_course(['category' => $this->category->id]);
        $check = new offer();
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
        $this->assertStringContainsString('filter=notready', $check->get_action_link()->url->out(false));
        $this->assertStringContainsString('«Shared»', (string)$check->get_result()->get_summary());

        set_config(share::SETTING_ENABLED, 0, share::COMPONENT);
        $check = new offer();
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
        $this->assertSame(
            get_string('check_origin_offer_nocategory', self::COMPONENT),
            (string)$check->get_result()->get_summary()
        );
    }

    /**
     * The clients: information without any; fine with an active one; a warning for each kind of problem; tokens of no
     * client as information.
     *
     * @return void
     */
    public function test_clients(): void {
        global $DB;
        $check = new clients();
        $this->assertSame(result::INFO, $check->get_result()->get_status());
        $this->assertSame(get_string('check_origin_clients_none', self::COMPONENT), (string)$check->get_result()->get_summary());

        // One client in the singular, two in the plural.
        $this->market()->create_client();
        $check = new clients();
        $this->assertSame(result::OK, $check->get_result()->get_status(), (string)$check->get_result()->get_summary());
        $this->assertSame(
            get_string('check_origin_clients_ok_one', self::COMPONENT, 1),
            (string)$check->get_result()->get_summary()
        );
        $second = $this->market()->create_client();
        $this->assertSame(
            get_string('check_origin_clients_ok', self::COMPONENT, 2),
            (string)(new clients())->get_result()->get_summary()
        );
        $second->set('status', client::STATUS_REVOKED);
        $second->update();

        $DB->insert_record('external_tokens', (object)[
            'token' => random_string(32),
            'tokentype' => EXTERNAL_TOKEN_PERMANENT,
            'userid' => $this->getDataGenerator()->create_user()->id,
            'externalserviceid' => site_setup::get_service()->id,
            'contextid' => context_system::instance()->id,
            'creatorid' => get_admin()->id,
            'timecreated' => time(),
        ]);
        $check = new clients();
        $this->assertSame(result::INFO, $check->get_result()->get_status());
        $this->assertStringContainsString(
            get_string('check_origin_clients_unlinked', self::COMPONENT, 1),
            (string)$check->get_result()->get_summary()
        );

        $cases = [
            'check_origin_clients_expired' => ['timeexpires' => time() - DAYSECS],
            'check_origin_clients_pending' => ['registration' => 'draft'],
            'check_origin_clients_noscope' => ['scope' => client::SCOPE_SELECTION],
        ];
        foreach ($cases as $stringid => $record) {
            $client = $this->market()->create_client($record);
            $check = new clients();
            $this->assertSame(result::WARNING, $check->get_result()->get_status(), $stringid);
            $this->assertStringContainsString(
                get_string($stringid . '_one', self::COMPONENT, 1),
                (string)$check->get_result()->get_summary()
            );
            $this->assertStringContainsString('/panel/origin_clients.php', $check->get_action_link()->url->out(false));
            $client->set('status', client::STATUS_REVOKED);
            $client->update();
        }

        $this->market()->create_client(['timeexpires' => time() + 5 * DAYSECS]);
        $check = new clients();
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
        $this->assertStringContainsString(
            get_string('check_origin_clients_expiring_one', self::COMPONENT, (object)['count' => 1, 'days' => 30]),
            (string)$check->get_result()->get_summary()
        );
    }

    /**
     * The tasks of enrol_lti: fine when on and the cron runs; a warning with one disabled; the cron only when asked.
     *
     * @return void
     */
    public function test_tasks(): void {
        set_config('lastcronstart', time(), 'tool_task');
        set_config('lastcroninterval', 30, 'tool_task');
        $check = new tasks();
        $this->assertSame(result::OK, $check->get_result()->get_status(), (string)$check->get_result()->get_summary());

        $task = \core\task\manager::get_scheduled_task(tasks::TASKS['grades']);
        $task->set_disabled(true);
        \core\task\manager::configure_scheduled_task($task);
        $check = new tasks();
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
        $this->assertStringContainsString('/admin/tool/task/scheduledtasks.php', $check->get_action_link()->url->out(false));
        $task->set_disabled(false);
        \core\task\manager::configure_scheduled_task($task);

        unset_config('lastcronstart', 'tool_task');
        $this->assertSame(result::ERROR, (new tasks())->get_result()->get_status());
        $this->assertSame(result::OK, (new tasks(false))->get_result()->get_status());
    }

    /**
     * The lists of the manager: the checks of the provider in the order of their groups; in the status report only
     * while "Share my courses" is on; and the general checks without the old one of "Share my courses".
     *
     * @return void
     */
    public function test_manager(): void {
        $checks = manager::get_origin_checks();
        $this->assertSame(origin_check::GROUPS, array_map(static fn(origin_check $c) => $c->get_group(), $checks));
        foreach ($checks as $check) {
            $this->assertSame('origin_' . $check->get_group(), $check->get_id());
            $this->assertSame(get_string('check_origin_' . $check->get_group(), self::COMPONENT), $check->get_name());
        }

        $isorigin = static fn($check) => $check instanceof origin_check;
        $this->assertCount(7, array_filter(manager::get_status_checks(), $isorigin));
        set_config(share::SETTING_ENABLED, 0, share::COMPONENT);
        $this->assertEmpty(array_filter(manager::get_status_checks(), $isorigin));

        $isshare = static fn($check) => $check instanceof share_check;
        $this->assertEmpty(array_filter(manager::get_general_checks(), $isshare));
    }
}
