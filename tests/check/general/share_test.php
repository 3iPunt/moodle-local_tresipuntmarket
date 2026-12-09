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

namespace local_tresipuntmarket\check\general;

use context_system;
use core\check\result;

/**
 * Tests of the Health check of "Share my courses": the permissions of the token users and frame embedding.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\check\general\share
 */
final class share_test extends \advanced_testcase {
    /** @var string Component. */
    private const COMPONENT = 'local_tresipuntmarket';

    /** @var int Role with local/tresipuntmarket:consume, without webservice/rest:use. */
    private int $consumeonly;

    /** @var int Role with local/tresipuntmarket:consume and webservice/rest:use. */
    private int $consumerest;

    /**
     * An origin site with nothing missing but the users of the client sites: web services with REST, LTI publishing,
     * frame embedding and a shared category with one published course.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        // On an HTTPS site the mobile web service is on by default, and it allows webservice/rest:use to the
        // authenticated user role (setting enablemobilewebservice): without it, only the roles of the test give it.
        unassign_capability(share::REST_CAPABILITY, $CFG->defaultuserroleid);
        set_config('enablewebservices', 1);
        set_config('webserviceprotocols', 'rest');
        set_config('allowframembedding', 1);
        \core\plugininfo\enrol::enable_plugin('lti', 1);
        \core\plugininfo\auth::enable_plugin('lti', 1);

        $generator = $this->getDataGenerator();
        $category = $generator->create_category(['name' => 'Shared']);
        $course = $generator->create_course(['category' => $category->id]);
        $generator->create_lti_tool((object)['courseid' => $course->id, 'ltiversion' => 'LTI-1p3']);
        set_config('share_enabled', 1, self::COMPONENT);
        set_config('share_category', $category->id, self::COMPONENT);

        $system = context_system::instance();
        $this->consumeonly = $generator->create_role(['shortname' => 'tmarketconsume']);
        assign_capability(share::CAPABILITY, CAP_ALLOW, $this->consumeonly, $system->id);
        $this->consumerest = $generator->create_role(['shortname' => 'tmarketclient']);
        assign_capability(share::CAPABILITY, CAP_ALLOW, $this->consumerest, $system->id);
        assign_capability(share::REST_CAPABILITY, CAP_ALLOW, $this->consumerest, $system->id);
    }

    /**
     * A user of a client site, with a role in the system context.
     *
     * @param int $roleid Role
     * @return void
     */
    private function create_client(int $roleid): void {
        $user = $this->getDataGenerator()->create_user();
        role_assign($roleid, $user->id, context_system::instance()->id);
    }

    /**
     * With local/tresipuntmarket:consume and without webservice/rest:use, every token is refused: an error that sends
     * to the definition of the roles.
     *
     * @return void
     */
    public function test_consume_without_rest_use_is_an_error(): void {
        $this->create_client($this->consumeonly);

        $check = new share();
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
        $this->assertSame(get_string('check_share_problem', self::COMPONENT), $check->get_problem_title());
        $this->assertStringContainsString(
            get_string('check_share_restuse', self::COMPONENT, share::CAPABILITY),
            $check->get_help()
        );
        $this->assertStringContainsString('/admin/roles/manage.php', $check->get_action_link()->url->out(false));
        $this->assertEquals((object)['total' => 1, 'withrest' => 0], share::count_consumers());
    }

    /**
     * With both permissions there is nothing to fix.
     *
     * @return void
     */
    public function test_consume_with_rest_use(): void {
        $this->create_client($this->consumerest);

        $check = new share();
        $this->assertSame(result::OK, $check->get_result()->get_status());
        $this->assertNull($check->get_action_link());
        $this->assertStringNotContainsString(
            get_string('check_share_restuse', self::COMPONENT, share::CAPABILITY),
            $check->get_help()
        );
        $this->assertEquals((object)['total' => 1, 'withrest' => 1], share::count_consumers());
    }

    /**
     * With the mobile web service on, the authenticated user role allows webservice/rest:use to everybody: nothing
     * to fix, although the role of the client site only allows local/tresipuntmarket:consume.
     *
     * @return void
     */
    public function test_rest_use_from_the_authenticated_user_role(): void {
        global $CFG;
        $this->create_client($this->consumeonly);
        assign_capability(share::REST_CAPABILITY, CAP_ALLOW, $CFG->defaultuserroleid, context_system::instance()->id, true);

        $this->assertEquals((object)['total' => 1, 'withrest' => 1], share::count_consumers());
        $this->assertSame(result::OK, (new share())->get_result()->get_status());
    }

    /**
     * When only some users lack webservice/rest:use, a warning says how many.
     *
     * @return void
     */
    public function test_some_without_rest_use_is_a_warning(): void {
        $this->create_client($this->consumerest);
        $this->create_client($this->consumerest);
        $this->create_client($this->consumeonly);

        $check = new share();
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
        $this->assertStringContainsString(
            get_string('check_share_restuse_some', self::COMPONENT, (object)[
                'capability' => share::CAPABILITY,
                'count' => 1,
                'total' => 3,
            ]),
            $check->get_help()
        );
        $this->assertStringNotContainsString(
            get_string('check_share_restuse', self::COMPONENT, share::CAPABILITY),
            $check->get_help()
        );
    }

    /**
     * Counting the users of the client sites makes the same queries with two users as with twenty-two: none per user.
     *
     * @return void
     */
    public function test_queries_do_not_grow_with_the_users(): void {
        global $DB;
        $this->create_client($this->consumerest);
        $this->create_client($this->consumeonly);
        $reads = static function () use ($DB): int {
            // A first run fills the caches of the current state, so both runs compare the same work.
            (new share())->get_result();
            $before = $DB->perf_get_reads();
            (new share())->get_result();
            return $DB->perf_get_reads() - $before;
        };
        $few = $reads();

        for ($i = 0; $i < 10; $i++) {
            $this->create_client($this->consumerest);
            $this->create_client($this->consumeonly);
        }

        $this->assertSame($few, $reads());
        $this->assertEquals((object)['total' => 22, 'withrest' => 11], share::count_consumers());
    }

    /**
     * Without frame embedding, a warning that sends to the HTTP security settings; with it, nothing.
     *
     * @return void
     */
    public function test_frame_embedding(): void {
        $this->create_client($this->consumerest);
        $message = get_string('check_share_framembedding', self::COMPONENT);

        set_config('allowframembedding', 0);
        $check = new share();
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
        $this->assertSame(get_string('check_share_problem_incomplete', self::COMPONENT), $check->get_problem_title());
        $this->assertStringContainsString($message, $check->get_help());
        $this->assertStringContainsString('section=httpsecurity', $check->get_action_link()->url->out(false));

        set_config('allowframembedding', 1);
        $check = new share();
        $this->assertSame(result::OK, $check->get_result()->get_status());
        $this->assertStringNotContainsString($message, $check->get_help());
    }
}
