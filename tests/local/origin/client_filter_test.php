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

use moodle_exception;

/**
 * Tests of the filter by client: the rule of the scope, in SQL and in PHP, and the counts of "Lo ven".
 *
 * The tree: S (shared) with the course cS; A inside S, with cA; A1 inside A, with cA1; B inside S, with cB and cB2.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\client_filter
 */
final class client_filter_test extends \advanced_testcase {
    /** @var \stdClass[] Categories, by key. */
    private array $categories = [];

    /** @var \stdClass[] Courses, by key. */
    private array $courses = [];

    /**
     * The tree of categories and courses, and a prepared provider.
     *
     * @return void
     */
    private function create_tree(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->categories['S'] = $generator->create_category(['name' => 'S']);
        $this->categories['A'] = $generator->create_category(['name' => 'A', 'parent' => $this->categories['S']->id]);
        $this->categories['A1'] = $generator->create_category(['name' => 'A1', 'parent' => $this->categories['A']->id]);
        $this->categories['B'] = $generator->create_category(['name' => 'B', 'parent' => $this->categories['S']->id]);
        foreach (['cS' => 'S', 'cA' => 'A', 'cA1' => 'A1', 'cB' => 'B', 'cB2' => 'B'] as $course => $category) {
            $this->courses[$course] = $generator->create_course([
                'category' => $this->categories[$category]->id,
                'shortname' => $course,
            ]);
        }
        site_setup::run(new setup_options((int)$this->categories['S']->id));
    }

    /**
     * A rule.
     *
     * @param string $type category or course
     * @param string $key Key of the category or the course
     * @param int $included client_filter::INCLUDED or EXCLUDED
     * @return array
     */
    private function rule(string $type, string $key, int $included): array {
        $item = $type === client_filter::ITEM_CATEGORY ? $this->categories[$key] : $this->courses[$key];
        return ['itemtype' => $type, 'itemid' => (int)$item->id, 'included' => $included];
    }

    /**
     * Courses a client sees, by the SQL of the filter.
     *
     * @param client $client The client
     * @return string[] Keys of the courses, sorted
     */
    private function seen_by_sql(client $client): array {
        global $DB;
        [$sql, $params] = client_filter::for_client($client)->get_sql('c', 'cc');
        [$insql, $inparams] = $DB->get_in_or_equal(array_map(static fn($c) => $c->id, $this->courses), SQL_PARAMS_NAMED);
        $shortnames = $DB->get_fieldset_sql(
            "SELECT c.shortname FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
              WHERE c.id {$insql} AND {$sql}",
            $inparams + $params
        );
        sort($shortnames);
        return $shortnames;
    }

    /**
     * Courses a client sees, by the rule in PHP.
     *
     * @param client $client The client
     * @return string[] Keys of the courses, sorted
     */
    private function seen_by_php(client $client): array {
        $seen = [];
        foreach ($this->courses as $key => $course) {
            foreach (client_filter::get_clients_for_course((int)$course->id) as $item) {
                if ((int)$item->client->get('id') === (int)$client->get('id') && $item->inscope) {
                    $seen[] = $key;
                }
            }
        }
        sort($seen);
        return $seen;
    }

    /**
     * Every combination of the rule, the same in SQL and in PHP, and in the counts by client.
     *
     * @return void
     */
    public function test_rule_of_the_scope(): void {
        $this->create_tree();
        $in = client_filter::INCLUDED;
        $out = client_filter::EXCLUDED;
        $cases = [
            'whole offer' => [client::SCOPE_ALL, [], ['cA', 'cA1', 'cB', 'cB2', 'cS']],
            'no rules' => [client::SCOPE_SELECTION, [], []],
            'a category, with its subcategories' => [
                client::SCOPE_SELECTION,
                [['category', 'A', $in]],
                ['cA', 'cA1'],
            ],
            'a subcategory excluded' => [
                client::SCOPE_SELECTION,
                [['category', 'A', $in], ['category', 'A1', $out]],
                ['cA'],
            ],
            'a course excluded' => [
                client::SCOPE_SELECTION,
                [['category', 'A', $in], ['course', 'cA', $out]],
                ['cA1'],
            ],
            'a course alone' => [
                client::SCOPE_SELECTION,
                [['course', 'cB', $in]],
                ['cB'],
            ],
            'an included course beats an excluded category' => [
                client::SCOPE_SELECTION,
                [['category', 'S', $in], ['category', 'B', $out], ['course', 'cB2', $in]],
                ['cA', 'cA1', 'cB2', 'cS'],
            ],
            'two categories and a course' => [
                client::SCOPE_SELECTION,
                [['category', 'A1', $in], ['category', 'B', $in], ['course', 'cB', $out], ['course', 'cS', $in]],
                ['cA1', 'cB2', 'cS'],
            ],
        ];
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $courseids = array_map(static fn($c) => (int)$c->id, $this->courses);
        foreach ($cases as $name => [$scope, $rules, $expected]) {
            $client = $generator->create_client([
                'name' => $name,
                'scope' => $scope,
                'rules' => array_map(fn($r) => $this->rule(...$r), $rules),
            ]);
            $this->assertSame($expected, $this->seen_by_sql($client), "SQL: {$name}");
            $this->assertSame($expected, $this->seen_by_php($client), "PHP: {$name}");
            $counts = client_filter::count_courses_for_clients([(int)$client->get('id')], $courseids);
            $this->assertSame(count($expected), $counts[(int)$client->get('id')], "Count: {$name}");
        }
    }

    /**
     * Two filters in one query keep their parameters apart.
     *
     * @return void
     */
    public function test_two_filters_in_one_query(): void {
        global $DB;
        $this->create_tree();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $first = $generator->create_client([
            'scope' => client::SCOPE_SELECTION,
            'rules' => [$this->rule('category', 'A', client_filter::INCLUDED)],
        ]);
        $second = $generator->create_client([
            'scope' => client::SCOPE_SELECTION,
            'rules' => [$this->rule('category', 'A1', client_filter::INCLUDED)],
        ]);
        [$sql1, $params1] = client_filter::for_client($first)->get_sql();
        [$sql2, $params2] = client_filter::for_client($second)->get_sql();

        $shortnames = $DB->get_fieldset_sql(
            "SELECT c.shortname FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
              WHERE {$sql1} AND {$sql2}",
            $params1 + $params2
        );

        $this->assertSame(['cA1'], $shortnames);
    }

    /**
     * The filter of the user of a token: none without a client, an error with the state of a client not active.
     *
     * @return void
     */
    public function test_for_user(): void {
        $this->create_tree();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $active = $generator->create_client();
        $suspended = $generator->create_client(['status' => client::STATUS_SUSPENDED]);
        $pending = $generator->create_client(['registration' => 'draft']);

        $this->assertNull(client_filter::for_user((int)$this->getDataGenerator()->create_user()->id));
        $this->assertNull(client_filter::for_user(0));
        $filter = client_filter::for_user((int)$active->get('userid'));
        $this->assertSame((int)$active->get('id'), (int)$filter->get_client()->get('id'));
        $this->assertSame(['1 = 1', []], $filter->get_sql());

        foreach ([client::STATE_SUSPENDED => $suspended, client::STATE_PENDING => $pending] as $state => $client) {
            try {
                client_filter::for_user((int)$client->get('userid'));
                $this->fail('Expected origin_clientinactive');
            } catch (moodle_exception $e) {
                $this->assertSame('origin_clientinactive', $e->errorcode);
                $this->assertStringContainsString(get_string('origin_state_' . $state, share::COMPONENT), $e->getMessage());
            }
        }
    }

    /**
     * "Lo ven" counts only the active clients that see each course.
     *
     * @return void
     */
    public function test_count_clients_for_courses(): void {
        $this->create_tree();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $generator->create_client();
        $generator->create_client([
            'scope' => client::SCOPE_SELECTION,
            'rules' => [$this->rule('category', 'A', client_filter::INCLUDED)],
        ]);
        $generator->create_client(['status' => client::STATUS_SUSPENDED]);
        $generator->create_client(['registration' => 'draft']);
        $generator->create_client(['status' => client::STATUS_REVOKED, 'token' => false]);
        $ca = (int)$this->courses['cA']->id;
        $cb = (int)$this->courses['cB']->id;

        $counts = client_filter::count_clients_for_courses([$ca, $cb]);

        $this->assertSame([$ca => ['visible' => 2, 'total' => 2], $cb => ['visible' => 1, 'total' => 2]], $counts);
        $this->assertSame([], client_filter::count_clients_for_courses([]));
    }

    /**
     * The clients of a course, with their state and why they see it or not; revoked ones are left out.
     *
     * @return void
     */
    public function test_get_clients_for_course(): void {
        $this->create_tree();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $generator->create_client(['name' => 'All']);
        $generator->create_client([
            'name' => 'Excluded',
            'scope' => client::SCOPE_SELECTION,
            'rules' => [
                $this->rule('category', 'A', client_filter::INCLUDED),
                $this->rule('category', 'A1', client_filter::EXCLUDED),
            ],
        ]);
        $generator->create_client([
            'name' => 'Included',
            'scope' => client::SCOPE_SELECTION,
            'status' => client::STATUS_SUSPENDED,
            'rules' => [$this->rule('course', 'cA1', client_filter::INCLUDED)],
        ]);
        $generator->create_client(['name' => 'Nothing', 'scope' => client::SCOPE_SELECTION]);
        $generator->create_client(['name' => 'Revoked', 'status' => client::STATUS_REVOKED, 'token' => false]);

        $items = client_filter::get_clients_for_course((int)$this->courses['cA1']->id);

        $summary = [];
        foreach ($items as $item) {
            $summary[$item->client->get('name')] = [$item->state, $item->inscope, $item->sees, $item->reason];
        }
        $this->assertSame([
            'All' => [client::STATE_ACTIVE, true, true, client_filter::REASON_ALL],
            'Excluded' => [client::STATE_ACTIVE, false, false, client_filter::REASON_EXCLUDEDCATEGORY],
            'Included' => [client::STATE_SUSPENDED, true, false, client_filter::REASON_INCLUDEDCOURSE],
            'Nothing' => [client::STATE_ACTIVE, false, false, client_filter::REASON_NOTINCLUDED],
        ], $summary);
    }
}
