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
use stdClass;

/**
 * Tests of the shared courses with the filter of a client: what each client sees, the light search of the provider
 * (find()) and the ids of the offer.
 *
 * The offer: S (shared) with cS; A inside S, with cA; B inside S, with cB. Left out: cO (published, in another
 * category) and cU (in S, not published).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\published_courses
 */
final class published_courses_filter_test extends \advanced_testcase {
    /** @var stdClass[] Categories, by key. */
    private array $categories = [];

    /** @var stdClass[] Courses, by key, with the uuid of their publication. */
    private array $courses = [];

    /**
     * The offer of the class comment.
     *
     * @return stdClass The shared category (share::get_category())
     */
    private function create_offer(): stdClass {
        $this->resetAfterTest();
        \core\plugininfo\enrol::enable_plugin('lti', 1);
        \core\plugininfo\auth::enable_plugin('lti', 1);

        $generator = $this->getDataGenerator();
        /** @var \local_tresipuntmarket_generator $market */
        $market = $generator->get_plugin_generator('local_tresipuntmarket');
        $this->categories['S'] = $generator->create_category(['name' => 'S']);
        $this->categories['A'] = $generator->create_category(['name' => 'A', 'parent' => $this->categories['S']->id]);
        $this->categories['B'] = $generator->create_category(['name' => 'B', 'parent' => $this->categories['S']->id]);
        $this->categories['O'] = $generator->create_category(['name' => 'O']);
        foreach (['cS' => 'S', 'cA' => 'A', 'cB' => 'B', 'cO' => 'O'] as $key => $category) {
            $this->courses[$key] = $market->create_published_course([
                'category' => $this->categories[$category]->id,
                'shortname' => $key,
                'fullname' => 'Course ' . $key,
                'summary' => 'Summary',
            ]);
        }
        $this->courses['cU'] = $generator->create_course(['category' => $this->categories['S']->id, 'shortname' => 'cU']);

        set_config(share::SETTING_ENABLED, 1, share::COMPONENT);
        set_config(share::SETTING_CATEGORY, $this->categories['S']->id, share::COMPONENT);
        return share::get_category();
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
     * A rule of a selection.
     *
     * @param string $type client_filter::ITEM_*
     * @param string $key Key of the category or the course
     * @param int $included client_filter::INCLUDED or EXCLUDED
     * @return array
     */
    private function rule(string $type, string $key, int $included): array {
        $item = $type === client_filter::ITEM_CATEGORY ? $this->categories[$key] : $this->courses[$key];
        return ['itemtype' => $type, 'itemid' => (int)$item->id, 'included' => $included];
    }

    /**
     * Keys of some courses, sorted.
     *
     * @param int[] $ids Course ids
     * @return string[]
     */
    private function keys(array $ids): array {
        $keys = [];
        foreach ($this->courses as $key => $course) {
            if (in_array((int)$course->id, array_map('intval', $ids), true)) {
                $keys[] = $key;
            }
        }
        sort($keys);
        return $keys;
    }

    /**
     * Without a filter, and with a client that sees the whole offer, every course of the offer counts.
     *
     * @return void
     */
    public function test_whole_offer(): void {
        $category = $this->create_offer();
        $all = $this->create_client(['scope' => client::SCOPE_ALL]);

        foreach ([null, client_filter::for_client($all)] as $filter) {
            $courses = new published_courses($category, $filter);
            $this->assertSame(3, $courses->count());
            $this->assertSame(['cA', 'cB', 'cS'], $this->keys($courses->get_course_ids()));
            $this->assertSame(3, $courses->search('', '', 0, 0, 20)['total']);
            $this->assertSame(3, $courses->find('', 20)['total']);
        }
    }

    /**
     * A selection: S included and B excluded sees cS and cA, in the count, the search, the lookup by UUID, the ids
     * and find(); the UUID of cB is left out.
     *
     * @return void
     */
    public function test_selection(): void {
        $category = $this->create_offer();
        $client = $this->create_client([
            'scope' => client::SCOPE_SELECTION,
            'rules' => [
                $this->rule(client_filter::ITEM_CATEGORY, 'S', client_filter::INCLUDED),
                $this->rule(client_filter::ITEM_CATEGORY, 'B', client_filter::EXCLUDED),
            ],
        ]);
        $courses = new published_courses($category, client_filter::for_client($client));

        $this->assertSame(2, $courses->count());
        $this->assertSame(['cA', 'cS'], $this->keys($courses->get_course_ids()));
        $search = $courses->search('', '', 0, 0, 20);
        $this->assertSame(2, $search['total']);
        $this->assertSame(['cA', 'cS'], $this->keys(array_column($search['courses'], 'courseid')));
        $this->assertArrayNotHasKey((int)$this->categories['B']->id, $search['categories']);

        $uuids = [$this->courses['cB']->uuid, $this->courses['cA']->uuid, $this->courses['cS']->uuid];
        $found = $courses->get_by_uuids($uuids);
        $this->assertSame([$this->courses['cA']->uuid, $this->courses['cS']->uuid], array_column($found, 'uuid'));
        $this->assertSame(['cA', 'cS'], $this->keys(array_column($courses->find('course', 20)['courses'], 'courseid')));
    }

    /**
     * A loose course included outside any included category is seen alone; a selection without rules sees nothing.
     *
     * @return void
     */
    public function test_loose_course_and_no_rules(): void {
        $category = $this->create_offer();
        $loose = $this->create_client([
            'scope' => client::SCOPE_SELECTION,
            'rules' => [$this->rule(client_filter::ITEM_COURSE, 'cB', client_filter::INCLUDED)],
        ]);
        $none = $this->create_client(['scope' => client::SCOPE_SELECTION]);

        $this->assertSame(['cB'], $this->keys((new published_courses($category, client_filter::for_client($loose)))
            ->get_course_ids()));
        $nothing = new published_courses($category, client_filter::for_client($none));
        $this->assertSame(0, $nothing->count());
        $this->assertSame([], $nothing->get_by_uuids([$this->courses['cS']->uuid]));
        $this->assertSame(['total' => 0, 'courses' => []], $nothing->find('', 20));
    }

    /**
     * find(): the words, the limit, the total beyond it, the category with its path below the shared one, and a course
     * published twice only once.
     *
     * @return void
     */
    public function test_find(): void {
        $category = $this->create_offer();
        $course = get_course($this->courses['cA']->id);
        $fields = course_preparer::get_publication_fields(context_course::instance($course->id)->id);
        enrol_get_plugin('lti')->add_instance($course, $fields);

        $courses = new published_courses($category);
        $all = $courses->find('', 20);
        $this->assertSame(3, $all['total']);
        $this->assertCount(3, $all['courses']);
        $this->assertSame(['cA', 'cB', 'cS'], $this->keys(array_column($all['courses'], 'courseid')));

        $found = $courses->find('course cA', 20);
        $this->assertSame(1, $found['total']);
        $this->assertEquals((object)[
            'courseid' => (int)$this->courses['cA']->id,
            'name' => 'Course cA',
            'shortname' => 'cA',
            'categoryid' => (int)$this->categories['A']->id,
            'categoryname' => 'A',
        ], $found['courses'][0]);

        $limited = $courses->find('', 2);
        $this->assertSame(3, $limited['total']);
        $this->assertCount(2, $limited['courses']);
        $this->assertSame(['total' => 0, 'courses' => []], $courses->find('nothing like this', 20));
    }

    /**
     * The filter goes inside the same queries: counting and searching with a client take the same reads as without.
     *
     * @return void
     */
    public function test_filter_adds_no_query(): void {
        global $DB;
        $category = $this->create_offer();
        $client = $this->create_client([
            'scope' => client::SCOPE_SELECTION,
            'rules' => [$this->rule(client_filter::ITEM_CATEGORY, 'S', client_filter::INCLUDED)],
        ]);
        $filter = client_filter::for_client($client);

        // Once each before measuring, so the caches of contexts and strings are warm for both.
        (new published_courses($category))->search('', '', 0, 0, 20);
        (new published_courses($category, $filter))->search('', '', 0, 0, 20);

        $reads = [];
        foreach (['none' => null, 'client' => $filter] as $key => $value) {
            $courses = new published_courses($category, $value);
            $start = $DB->perf_get_reads();
            $courses->count();
            $courses->search('', '', 0, 0, 20);
            $courses->find('', 20);
            $reads[$key] = $DB->perf_get_reads() - $start;
        }
        $this->assertSame($reads['none'], $reads['client']);
    }
}
