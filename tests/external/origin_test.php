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

namespace local_tresipuntmarket\external;

use core_external\external_api;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_filter;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\local\origin\site_setup;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Tests of the origin services ("Share my courses"): permission, setting, shared category and published courses, and,
 * with the catalogue provider, the scope and the state of the client of the token, and the identity of the provider.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\external\origin_search_courses
 * @covers      \local_tresipuntmarket\external\origin_get_courses
 * @covers      \local_tresipuntmarket\external\origin_get_status
 * @covers      \local_tresipuntmarket\local\origin\published_courses
 * @covers      \local_tresipuntmarket\local\origin\share
 * @covers      \local_tresipuntmarket\local\origin\client_filter
 */
final class origin_test extends \advanced_testcase {
    /** @var stdClass[] Courses of the fixture, by key. */
    private array $courses = [];

    /** @var string[] UUID of the LTI tool of each published course, by key. */
    private array $uuids = [];

    /** @var stdClass[] Categories of the fixture: shared, sub (inside shared) and other. */
    private array $categories = [];

    /**
     * An origin site: LTI enabled, "Share my courses" on and a client user with local/tresipuntmarket:consume.
     *
     * Courses: "leadership" (shared category) and "english" (its subcategory) are shared. Left out: "outside"
     * (another category), "hidden", "unpublished", "activity" (only an activity published), "legacy" (LTI 1.1) and
     * "disabled" (LTI enrolment disabled).
     *
     * @return stdClass The client user, logged in
     */
    private function create_origin(): stdClass {
        $this->resetAfterTest();
        \core\plugininfo\enrol::enable_plugin('lti', 1);
        \core\plugininfo\auth::enable_plugin('lti', 1);

        $generator = $this->getDataGenerator();
        $this->categories['shared'] = $generator->create_category(['name' => 'Shared']);
        $this->categories['sub'] = $generator->create_category([
            'name' => 'Languages',
            'parent' => $this->categories['shared']->id,
        ]);
        $this->categories['other'] = $generator->create_category(['name' => 'Other']);

        $fieldcategory = $generator->create_custom_field_category(['name' => 'Catalogue']);
        $generator->create_custom_field([
            'categoryid' => $fieldcategory->get('id'),
            'shortname' => 'tmarket_duration',
            'name' => 'Duration',
            'type' => 'text',
        ]);

        $shared = $this->categories['shared']->id;
        $this->publish('leadership', [
            'category' => $shared,
            'fullname' => 'Leadership basics',
            'lang' => 'es',
            'summary' => '<p>Lead <script>alert(1)</script>teams</p>',
            'summaryformat' => FORMAT_HTML,
            'customfields' => [['shortname' => 'tmarket_duration', 'value' => '90']],
        ]);
        $this->publish('english', ['category' => $this->categories['sub']->id, 'fullname' => 'English for work']);
        $this->publish('outside', ['category' => $this->categories['other']->id, 'fullname' => 'Outside course']);
        $this->publish('hidden', ['category' => $shared, 'fullname' => 'Hidden course', 'visible' => 0]);
        $this->courses['unpublished'] = $generator->create_course(['category' => $shared, 'fullname' => 'Unpublished']);
        $this->publish('legacy', ['category' => $shared, 'fullname' => 'Legacy course'], ['ltiversion' => 'LTI-1p0/LTI-2p0']);
        $disabled = ['status' => ENROL_INSTANCE_DISABLED];
        $this->publish('disabled', ['category' => $shared, 'fullname' => 'Disabled course'], $disabled);
        $course = $generator->create_course(['category' => $shared, 'fullname' => 'Activity course']);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $this->courses['activity'] = $course;
        $this->uuids['activity'] = $generator->create_lti_tool((object)[
            'courseid' => $course->id,
            'cmid' => $page->cmid,
            'ltiversion' => 'LTI-1p3',
        ])->uuid;

        set_config(share::SETTING_ENABLED, 1, share::COMPONENT);
        set_config(share::SETTING_CATEGORY, $shared, share::COMPONENT);

        $user = $generator->create_user();
        $roleid = $generator->create_role(['shortname' => 'tmarketclient']);
        assign_capability(share::CAPABILITY, CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $user->id, \context_system::instance()->id);
        $this->setUser($user);
        return $user;
    }

    /**
     * Create a course published as an LTI tool at course level.
     *
     * @param string $key Key of the course in the fixture
     * @param array $course Course fields
     * @param array $tool Tool fields (ltiversion, status)
     * @return void
     */
    private function publish(string $key, array $course, array $tool = []): void {
        $generator = $this->getDataGenerator();
        $this->courses[$key] = $generator->create_course($course);
        $this->uuids[$key] = (string)$generator->create_lti_tool((object)($tool + [
            'courseid' => $this->courses[$key]->id,
            'ltiversion' => 'LTI-1p3',
        ]))->uuid;
    }

    /**
     * Call the search service as a client site does, with its returns cleaned.
     *
     * @param array $params Parameters
     * @return array
     */
    private function search(array $params = []): array {
        $params += ['query' => '', 'lang' => '', 'categoryid' => 0, 'page' => 0, 'perpage' => 20];
        $result = origin_search_courses::execute(...$params);
        return external_api::clean_returnvalue(origin_search_courses::execute_returns(), $result);
    }

    /**
     * UUIDs of the courses of an answer.
     *
     * @param array $courses Courses
     * @return string[]
     */
    private static function uuids_of(array $courses): array {
        return array_column($courses, 'uuid');
    }

    /**
     * Only the visible courses of the shared category and its subcategories, published as LTI 1.3 at course level.
     *
     * @return void
     */
    public function test_search_lists_only_shared_courses(): void {
        $this->create_origin();

        $result = $this->search();

        $this->assertSame(2, $result['total']);
        $expected = [$this->uuids['leadership'], $this->uuids['english']];
        $this->assertEqualsCanonicalizing($expected, self::uuids_of($result['courses']));

        $byuuid = array_column($result['courses'], null, 'uuid');
        $leadership = $byuuid[$this->uuids['leadership']];
        $this->assertSame('Leadership basics', $leadership['name']);
        $this->assertSame((int)$this->courses['leadership']->id, $leadership['courseid']);
        $this->assertSame('es', $leadership['lang']);
        $this->assertSame('Shared', $leadership['categoryname']);
        $this->assertSame(90 * MINSECS, $leadership['duration']);
        $this->assertStringContainsString('teams', $leadership['summary']);
        $this->assertStringNotContainsString('<script', $leadership['summary']);
        $this->assertSame('Languages', $byuuid[$this->uuids['english']]['categoryname']);
        $this->assertSame(0, $byuuid[$this->uuids['english']]['duration']);

        $categories = array_column($result['categories'], 'name', 'id');
        $this->assertEqualsCanonicalizing(
            [(int)$this->categories['shared']->id => 'Shared', (int)$this->categories['sub']->id => 'Languages'],
            $categories
        );
    }

    /**
     * Language, category, words and pages.
     *
     * @return void
     */
    public function test_search_filters_and_pages(): void {
        $this->create_origin();

        $this->assertSame([$this->uuids['leadership']], self::uuids_of($this->search(['lang' => 'es'])['courses']));
        $bycategory = $this->search(['categoryid' => $this->categories['sub']->id]);
        $this->assertSame([$this->uuids['english']], self::uuids_of($bycategory['courses']));
        $this->assertSame([$this->uuids['english']], self::uuids_of($this->search(['query' => 'english WORK'])['courses']));
        $this->assertSame([], $this->search(['categoryid' => $this->categories['other']->id])['courses']);

        $first = $this->search(['perpage' => 1, 'page' => 0]);
        $second = $this->search(['perpage' => 1, 'page' => 1]);
        $this->assertSame(2, $first['total']);
        $this->assertCount(1, $first['courses']);
        $this->assertCount(1, $second['courses']);
        $this->assertNotSame($first['courses'][0]['uuid'], $second['courses'][0]['uuid']);
    }

    /**
     * Duration: only the courses longer than the minimum and up to the maximum, never one without a duration, also
     * page by page. The durations of the answer count the courses found whatever the duration chosen, 0 for those
     * without one, within the words, the language and the category.
     *
     * @return void
     */
    public function test_search_by_duration(): void {
        $this->create_origin();
        $this->publish('short', [
            'category' => $this->categories['shared']->id,
            'fullname' => 'Short course',
            'customfields' => [['shortname' => 'tmarket_duration', 'value' => '30']],
        ]);
        $counts = [
            ['seconds' => 0, 'count' => 1],
            ['seconds' => 30 * MINSECS, 'count' => 1],
            ['seconds' => 90 * MINSECS, 'count' => 1],
        ];

        // Without a duration the page and the total come from SQL; with one, from the matches compared here.
        $all = $this->search();
        $this->assertSame(3, $all['total']);
        $this->assertSame($counts, $all['durations']);
        $pages = array_merge(...array_map(
            fn(int $page): array => self::uuids_of($this->search(['perpage' => 2, 'page' => $page])['courses']),
            [0, 1]
        ));
        $this->assertEqualsCanonicalizing(self::uuids_of($all['courses']), $pages);
        $this->assertSame($counts, $this->search(['perpage' => 1, 'page' => 2])['durations']);

        $long = $this->search(['durationmin' => 30 * MINSECS]);
        $this->assertSame([$this->uuids['leadership']], self::uuids_of($long['courses']));
        $this->assertSame(1, $long['total']);
        $this->assertSame($counts, $long['durations'], 'The durations do not depend on the duration chosen.');

        $short = $this->search(['durationmax' => 30 * MINSECS]);
        $this->assertSame([$this->uuids['short']], self::uuids_of($short['courses']));
        $this->assertSame([], $this->search(['durationmin' => 30 * MINSECS, 'durationmax' => 60 * MINSECS])['courses']);

        $first = $this->search(['durationmin' => 1, 'perpage' => 1]);
        $second = $this->search(['durationmin' => 1, 'perpage' => 1, 'page' => 1]);
        $this->assertSame([2, 2], [$first['total'], $second['total']]);
        $this->assertEqualsCanonicalizing(
            [$this->uuids['leadership'], $this->uuids['short']],
            array_merge(self::uuids_of($first['courses']), self::uuids_of($second['courses']))
        );

        $this->assertSame([['seconds' => 90 * MINSECS, 'count' => 1]], $this->search(['lang' => 'es'])['durations']);
        $this->assertSame([['seconds' => 0, 'count' => 1]], $this->search(['query' => 'english'])['durations']);
    }

    /**
     * By UUID, in the order asked, without the courses that are not shared.
     *
     * @return void
     */
    public function test_get_courses_by_uuid(): void {
        $this->create_origin();

        $uuids = [$this->uuids['english'], $this->uuids['outside'], 'unknown', $this->uuids['hidden'],
            $this->uuids['activity'], $this->uuids['leadership']];
        $result = external_api::clean_returnvalue(origin_get_courses::execute_returns(), origin_get_courses::execute($uuids));

        $this->assertSame([$this->uuids['english'], $this->uuids['leadership']], self::uuids_of($result['courses']));
    }

    /**
     * A tool whose enrolment has not started or has ended is not offered: its learners could not get in.
     *
     * @return void
     */
    public function test_enrolment_dates(): void {
        $this->create_origin();
        $shared = $this->categories['shared']->id;
        $this->publish('future', ['category' => $shared, 'fullname' => 'Future course'], ['enrolstartdate' => time() + DAYSECS]);
        $this->publish('ended', ['category' => $shared, 'fullname' => 'Ended course'], ['enrolenddate' => time() - DAYSECS]);
        $this->publish('open', ['category' => $shared, 'fullname' => 'Open course'], [
            'enrolstartdate' => time() - DAYSECS,
            'enrolenddate' => time() + DAYSECS,
        ]);

        $uuids = self::uuids_of($this->search()['courses']);
        $this->assertContains($this->uuids['open'], $uuids);
        $this->assertNotContains($this->uuids['future'], $uuids);
        $this->assertNotContains($this->uuids['ended'], $uuids);
        $this->assertSame([], origin_get_courses::execute([$this->uuids['future'], $this->uuids['ended']])['courses']);
    }

    /**
     * A course moved out of the shared category is no longer offered, also by UUID.
     *
     * @return void
     */
    public function test_course_moved_out_is_not_shared(): void {
        $this->create_origin();
        move_courses([$this->courses['english']->id], $this->categories['other']->id);

        $this->assertSame([$this->uuids['leadership']], self::uuids_of($this->search()['courses']));
        $this->assertSame([], origin_get_courses::execute([$this->uuids['english']])['courses']);
    }

    /**
     * Status: sharing, the courses shared and the version of the plugin.
     *
     * @return void
     */
    public function test_status(): void {
        $this->create_origin();

        $status = external_api::clean_returnvalue(origin_get_status::execute_returns(), origin_get_status::execute());

        $this->assertTrue($status['sharing']);
        $this->assertTrue($status['categoryset']);
        $this->assertTrue($status['enrolltienabled']);
        $this->assertTrue($status['authltienabled']);
        $this->assertSame(2, $status['courses']);
        $this->assertSame((int)get_config('local_tresipuntmarket', 'version'), $status['version']);
        $this->assertStringEndsWith('/enrol/lti/launch.php', $status['launchurl']);
    }

    /**
     * Without local/tresipuntmarket:consume no origin service answers.
     *
     * @return void
     */
    public function test_require_consume_permission(): void {
        $this->create_origin();
        $this->setUser($this->getDataGenerator()->create_user());

        $calls = [
            fn() => origin_search_courses::execute(),
            fn() => origin_get_courses::execute([$this->uuids['leadership']]),
            fn() => origin_get_status::execute(),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('A user without local/tresipuntmarket:consume read the shared courses.');
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }
    }

    /**
     * With "Share my courses" off the search and the lookup refuse, and the status says so without counting.
     *
     * @return void
     */
    public function test_share_disabled(): void {
        $this->create_origin();
        set_config(share::SETTING_ENABLED, 0, share::COMPONENT);

        $this->assert_refused('origin_notsharing', fn() => origin_search_courses::execute());
        $this->assert_refused('origin_notsharing', fn() => origin_get_courses::execute([$this->uuids['leadership']]));

        $status = origin_get_status::execute();
        $this->assertFalse($status['sharing']);
        $this->assertSame(0, $status['courses']);
    }

    /**
     * Without a shared category (or with one that no longer exists) nothing is shared.
     *
     * @return void
     */
    public function test_share_without_category(): void {
        $this->create_origin();
        set_config(share::SETTING_CATEGORY, 0, share::COMPONENT);
        $this->assert_refused('origin_nocategory', fn() => origin_search_courses::execute());

        set_config(share::SETTING_CATEGORY, $this->categories['other']->id + 1000, share::COMPONENT);
        $this->assert_refused('origin_nocategory', fn() => origin_search_courses::execute());

        $status = origin_get_status::execute();
        $this->assertTrue($status['sharing']);
        $this->assertFalse($status['categoryset']);
        $this->assertSame(0, $status['courses']);
    }

    /**
     * Without the LTI authentication the courses could not open from the client site.
     *
     * @return void
     */
    public function test_lti_disabled(): void {
        $this->create_origin();
        \core\plugininfo\auth::enable_plugin('lti', 0);

        $this->assert_refused('origin_ltidisabled', fn() => origin_search_courses::execute());
        $status = origin_get_status::execute();
        $this->assertFalse($status['authltienabled']);
        $this->assertSame(0, $status['courses']);
    }

    /**
     * A client of the provider whose service user is the user of the fixture.
     *
     * @param stdClass $user Service user (create_origin())
     * @param array $record Other fields (generator create_client())
     * @return client
     */
    private function create_client(stdClass $user, array $record = []): client {
        /** @var \local_tresipuntmarket_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        return $generator->create_client($record + ['userid' => $user->id]);
    }

    /**
     * Status, with its returns cleaned as the web service does.
     *
     * @return array
     */
    private function get_status(): array {
        return external_api::clean_returnvalue(origin_get_status::execute_returns(), origin_get_status::execute());
    }

    /**
     * A token of a user of no client (created by hand) sees the whole offer, and the status has no "client".
     *
     * @return void
     */
    public function test_token_without_client_sees_everything(): void {
        $this->create_origin();
        // Another client, of another user, does not change what this token sees.
        $other = $this->getDataGenerator()->create_user();
        $this->create_client($other, ['scope' => client::SCOPE_SELECTION]);

        $this->assertSame(2, $this->search()['total']);
        $this->assertCount(1, origin_get_courses::execute([$this->uuids['english']])['courses']);
        $status = $this->get_status();
        $this->assertSame(2, $status['courses']);
        $this->assertArrayNotHasKey('client', $status);
    }

    /**
     * An active client with a selection sees only its scope: in the search, by UUID (the others are left out) and in
     * the courses of the status, which also says its access.
     *
     * @return void
     */
    public function test_client_sees_its_scope(): void {
        $user = $this->create_origin();
        $expires = time() + 20 * DAYSECS;
        $this->create_client($user, [
            'scope' => client::SCOPE_SELECTION,
            'timeexpires' => $expires,
            'rules' => [[
                'itemtype' => client_filter::ITEM_CATEGORY,
                'itemid' => $this->categories['sub']->id,
                'included' => client_filter::INCLUDED,
            ]],
        ]);

        $result = $this->search();
        $this->assertSame(1, $result['total']);
        $this->assertSame([$this->uuids['english']], self::uuids_of($result['courses']));
        $this->assertSame([], origin_get_courses::execute([$this->uuids['leadership']])['courses']);
        $this->assertCount(1, origin_get_courses::execute([$this->uuids['english'], $this->uuids['leadership']])['courses']);

        $status = $this->get_status();
        $this->assertSame(1, $status['courses']);
        $this->assertSame(['state' => client::STATE_ACTIVE, 'tokenvaliduntil' => $expires,
            'scope' => client::SCOPE_SELECTION], $status['client']);
    }

    /**
     * Data for test_inactive_client().
     *
     * @return array[] Fields of the client and the state it is in
     */
    public static function inactive_clients_provider(): array {
        return [
            'suspended' => [['status' => client::STATUS_SUSPENDED], client::STATE_SUSPENDED],
            'revoked' => [['status' => client::STATUS_REVOKED], client::STATE_REVOKED],
            'expired' => [['timeexpires' => 1000], client::STATE_EXPIRED],
            'pending LTI registration' => [['registration' => 'draft'], client::STATE_PENDING],
        ];
    }

    /**
     * A client that is not active reads nothing (origin_clientinactive, with its state), and the status still answers
     * with its state and no course, so the client site can say why.
     *
     * @dataProvider inactive_clients_provider
     * @param array $record Fields of the client
     * @param string $state State it is in
     * @return void
     */
    public function test_inactive_client(array $record, string $state): void {
        $user = $this->create_origin();
        $this->create_client($user, $record);

        $this->assert_refused('origin_clientinactive', fn() => origin_search_courses::execute());
        $this->assert_refused('origin_clientinactive', fn() => origin_get_courses::execute([$this->uuids['leadership']]));

        $status = $this->get_status();
        $this->assertSame($state, $status['client']['state']);
        $this->assertSame(0, $status['courses']);
        $this->assertTrue($status['sharing']);
    }

    /**
     * During the grace of "Renew", a call with the previous token says the expiry of that token; with the new one, the
     * expiry of the new one.
     *
     * @return void
     */
    public function test_token_valid_until_in_the_grace_of_renew(): void {
        global $DB;
        $user = $this->create_origin();
        $expires = time() + 365 * DAYSECS;
        $client = $this->create_client($user, ['timeexpires' => $expires]);
        $grace = time() + 7 * DAYSECS;
        $previous = random_string(32);
        $previd = $DB->insert_record('external_tokens', (object)[
            'token' => $previous,
            'tokentype' => EXTERNAL_TOKEN_PERMANENT,
            'userid' => $user->id,
            'externalserviceid' => site_setup::get_service()->id,
            'contextid' => \context_system::instance()->id,
            'creatorid' => get_admin()->id,
            'validuntil' => $grace,
            'timecreated' => time(),
        ]);
        $client->set('prevtokenid', $previd);
        $client->set('prevtokenuntil', $grace);
        $client->update();
        $current = $DB->get_field('external_tokens', 'token', ['id' => $client->get('tokenid')]);

        try {
            $_POST['wstoken'] = $previous;
            $this->assertSame($grace, $this->get_status()['client']['tokenvaliduntil']);
            $_POST['wstoken'] = $current;
            $this->assertSame($expires, $this->get_status()['client']['tokenvaliduntil']);
        } finally {
            unset($_POST['wstoken']);
        }
        $this->assertSame($expires, $this->get_status()['client']['tokenvaliduntil']);
    }

    /**
     * The identity of the provider goes in the status; without a name, the name of the site.
     *
     * @return void
     */
    public function test_identity(): void {
        global $SITE;
        $this->create_origin();

        $sitename = format_string($SITE->fullname);
        $this->assertSame(['name' => $sitename, 'description' => '', 'color' => ''], $this->get_status()['identity']);

        set_config(site_setup::SETTING_NAME, 'Campus catalogue', share::COMPONENT);
        set_config(site_setup::SETTING_DESCRIPTION, 'Courses for teams', share::COMPONENT);
        set_config(site_setup::SETTING_COLOR, '#1A5276', share::COMPONENT);
        $expected = ['name' => 'Campus catalogue', 'description' => 'Courses for teams', 'color' => '#1a5276'];
        $this->assertSame($expected, $this->get_status()['identity']);
    }

    /**
     * A client site older than the catalogue provider validates the status with its own returns, without "client" nor
     * "identity": the new fields are optional and an answer without them is still valid.
     *
     * @return void
     */
    public function test_status_without_the_new_fields(): void {
        $user = $this->create_origin();
        $this->create_client($user);

        $status = origin_get_status::execute();
        $this->assertArrayHasKey('client', $status);
        $this->assertArrayHasKey('identity', $status);
        unset($status['client'], $status['identity']);
        $clean = external_api::clean_returnvalue(origin_get_status::execute_returns(), $status);
        $this->assertArrayNotHasKey('client', $clean);
        $this->assertArrayNotHasKey('identity', $clean);
        $this->assertSame(2, $clean['courses']);
    }

    /**
     * The call fails with the given error code of local_tresipuntmarket.
     *
     * @param string $errorcode Error code
     * @param callable $call Call
     * @return void
     */
    private function assert_refused(string $errorcode, callable $call): void {
        try {
            $call();
            $this->fail("Expected {$errorcode}.");
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
            $this->assertSame('local_tresipuntmarket', $e->module);
        }
    }
}
