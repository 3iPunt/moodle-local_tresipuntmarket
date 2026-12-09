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
use stdClass;

/**
 * Tests of the AJAX services of the catalogue provider: the search of the offer for "What it can see" and the impact
 * of changing the shared category.
 *
 * The offer: S (shared) with cS; A inside S, with cA; B inside S, with cB; N (another category) with nP (published)
 * and nH (hidden, published).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\external\origin_scope_courses
 * @covers      \local_tresipuntmarket\external\origin_category_impact
 */
final class origin_manage_test extends \advanced_testcase {
    /** @var stdClass[] Categories, by key. */
    private array $categories = [];

    /** @var stdClass[] Courses, by key. */
    private array $courses = [];

    /**
     * The offer of the class comment, as an administrator.
     *
     * @return void
     */
    private function create_offer(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        \core\plugininfo\enrol::enable_plugin('lti', 1);
        \core\plugininfo\auth::enable_plugin('lti', 1);

        $generator = $this->getDataGenerator();
        /** @var \local_tresipuntmarket_generator $market */
        $market = $generator->get_plugin_generator('local_tresipuntmarket');
        $this->categories['S'] = $generator->create_category(['name' => 'S']);
        $this->categories['A'] = $generator->create_category(['name' => 'A', 'parent' => $this->categories['S']->id]);
        $this->categories['B'] = $generator->create_category(['name' => 'B', 'parent' => $this->categories['S']->id]);
        $this->categories['N'] = $generator->create_category(['name' => 'N']);
        $courses = ['cS' => ['S', 1], 'cA' => ['A', 1], 'cB' => ['B', 1], 'nP' => ['N', 1], 'nH' => ['N', 0]];
        foreach ($courses as $key => [$category, $visible]) {
            $this->courses[$key] = $market->create_published_course([
                'category' => $this->categories[$category]->id,
                'shortname' => $key,
                'fullname' => 'Course ' . $key,
                'summary' => 'Summary',
                'visible' => $visible,
            ]);
        }
        set_config(share::SETTING_ENABLED, 1, share::COMPONENT);
        set_config(share::SETTING_CATEGORY, $this->categories['S']->id, share::COMPONENT);
    }

    /**
     * A client of the provider.
     *
     * @param array $record Fields (generator create_client())
     * @return client
     */
    private function create_client(array $record = []): client {
        /** @var \local_tresipuntmarket_generator $market */
        $market = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        return $market->create_client($record);
    }

    /**
     * The search of the offer: the words, the limit and the path of the category; nothing without a category.
     *
     * @return void
     */
    public function test_scope_courses(): void {
        $this->create_offer();

        $all = external_api::clean_returnvalue(origin_scope_courses::execute_returns(), origin_scope_courses::execute());
        $this->assertSame(3, $all['total']);
        $this->assertEqualsCanonicalizing(
            [(int)$this->courses['cS']->id, (int)$this->courses['cA']->id, (int)$this->courses['cB']->id],
            array_column($all['courses'], 'courseid')
        );

        $found = external_api::clean_returnvalue(
            origin_scope_courses::execute_returns(),
            origin_scope_courses::execute('course cB', 5)
        );
        $this->assertSame(1, $found['total']);
        $this->assertSame([
            'courseid' => (int)$this->courses['cB']->id,
            'name' => 'Course cB',
            'shortname' => 'cB',
            'categoryid' => (int)$this->categories['B']->id,
            'categoryname' => 'B',
        ], $found['courses'][0]);

        $limited = origin_scope_courses::execute('', 1);
        $this->assertSame(3, $limited['total']);
        $this->assertCount(1, $limited['courses']);

        // The whole offer, whatever the scope of the clients.
        $this->create_client(['scope' => client::SCOPE_SELECTION]);
        $this->assertSame(3, origin_scope_courses::execute()['total']);

        set_config(share::SETTING_CATEGORY, 0, share::COMPONENT);
        $this->assertSame(['total' => 0, 'courses' => []], origin_scope_courses::execute());
    }

    /**
     * Sharing A instead of S: cS and cB stop being offered; the active clients that see one of them count, not the
     * one whose selection is only A nor the suspended one; A has one course, offered.
     *
     * @return void
     */
    public function test_category_impact(): void {
        $this->create_offer();
        $this->create_client(['scope' => client::SCOPE_ALL]);
        $this->create_client(['scope' => client::SCOPE_SELECTION, 'rules' => [[
            'itemtype' => client_filter::ITEM_CATEGORY,
            'itemid' => $this->categories['A']->id,
            'included' => client_filter::INCLUDED,
        ]]]);
        $this->create_client(['scope' => client::SCOPE_SELECTION, 'rules' => [[
            'itemtype' => client_filter::ITEM_COURSE,
            'itemid' => $this->courses['cB']->id,
            'included' => client_filter::INCLUDED,
        ]]]);
        $this->create_client(['status' => client::STATUS_SUSPENDED]);
        $this->create_client(['registration' => 'draft']);

        $impact = external_api::clean_returnvalue(
            origin_category_impact::execute_returns(),
            origin_category_impact::execute((int)$this->categories['A']->id)
        );
        $this->assertSame(['offered' => 2, 'clients' => 2, 'courses' => 1, 'published' => 1], $impact);

        // Another tree: everything stops, every active client is touched; N has a hidden course, not offered.
        $impact = origin_category_impact::execute((int)$this->categories['N']->id);
        $this->assertSame(['offered' => 3, 'clients' => 3, 'courses' => 2, 'published' => 1], $impact);

        // The same category, or one above it: nothing stops.
        $impact = origin_category_impact::execute((int)$this->categories['S']->id);
        $this->assertSame(['offered' => 0, 'clients' => 0, 'courses' => 3, 'published' => 3], $impact);

        // While "Share my courses" is off nothing is offered, so nothing stops.
        set_config(share::SETTING_ENABLED, 0, share::COMPONENT);
        $impact = origin_category_impact::execute((int)$this->categories['A']->id);
        $this->assertSame(0, $impact['offered']);
        $this->assertSame(0, $impact['clients']);
    }

    /**
     * A category that does not exist is refused.
     *
     * @return void
     */
    public function test_category_impact_unknown_category(): void {
        $this->create_offer();
        $this->expectException(\invalid_parameter_exception::class);
        origin_category_impact::execute((int)$this->categories['N']->id + 1000);
    }

    /**
     * Without local/tresipuntmarket:manageprovider neither service answers.
     *
     * @return void
     */
    public function test_require_manageprovider(): void {
        $this->create_offer();
        $this->setUser($this->getDataGenerator()->create_user());

        $calls = [
            fn() => origin_scope_courses::execute(),
            fn() => origin_category_impact::execute((int)$this->categories['A']->id),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('A user without local/tresipuntmarket:manageprovider used a service of the provider.');
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }
    }

    /**
     * The impact of changing the shared category asks for moodle/site:config too, as Provider › Settings: a manager of
     * the provider without it searches the offer but does not get the impact.
     *
     * @return void
     */
    public function test_category_impact_requires_site_config(): void {
        $this->create_offer();
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        $system = \context_system::instance();
        assign_capability('local/tresipuntmarket:manageprovider', CAP_ALLOW, $roleid, $system->id);
        role_assign($roleid, $user->id, $system->id);
        $this->setUser($user);

        $this->assertSame(3, origin_scope_courses::execute()['total']);
        try {
            origin_category_impact::execute((int)$this->categories['A']->id);
            $this->fail('A manager of the provider without moodle/site:config got the impact of the category.');
        } catch (\required_capability_exception $e) {
            $this->assertSame(get_capability_string('moodle/site:config'), $e->a);
        }
    }
}
