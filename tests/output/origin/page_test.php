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

namespace local_tresipuntmarket\output\origin;

use local_tresipuntmarket\local\origin\client_filter;

/**
 * Tests of the rules of a selection built from the boxes of "What it can see" (page::get_scope_rules()).
 *
 * The tree has the shape of page::get_offer_tree(), written by hand: the shared category 1 holds course 11 and the
 * categories 2 (courses 21 and 22, and category 3 with course 31) and 4 (course 41).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\output\origin\page
 */
final class page_test extends \basic_testcase {
    /**
     * A node of the offer tree.
     *
     * @param int $id Category
     * @param int[] $courseids Courses right in it
     * @param array[] $children Nodes below it
     * @return array
     */
    private static function node(int $id, array $courseids, array $children = []): array {
        return [
            'id' => $id,
            'name' => 'Category ' . $id,
            'courses' => array_map(static fn(int $courseid) => ['id' => $courseid, 'name' => 'Course ' . $courseid], $courseids),
            'children' => $children,
        ];
    }

    /**
     * The tree of the tests.
     *
     * @return array
     */
    private static function tree(): array {
        return self::node(1, [11], [
            self::node(2, [21, 22], [self::node(3, [31])]),
            self::node(4, [41]),
        ]);
    }

    /**
     * A rule, as get_scope_rules() returns it.
     *
     * @param string $itemtype client_filter::ITEM_CATEGORY or ITEM_COURSE
     * @param int $itemid Category or course
     * @param bool $include Include (true) or exclude (false)
     * @return array
     */
    private static function rule(string $itemtype, int $itemid, bool $include): array {
        return [
            'itemtype' => $itemtype,
            'itemid' => $itemid,
            'included' => $include ? client_filter::INCLUDED : client_filter::EXCLUDED,
        ];
    }

    /**
     * Data for test_get_scope_rules().
     *
     * @return array[] Categories ticked, courses ticked and the rules expected
     */
    public static function scope_rules_provider(): array {
        $cat = client_filter::ITEM_CATEGORY;
        $course = client_filter::ITEM_COURSE;
        return [
            'nothing ticked: no rule, it sees nothing' => [[], [], []],
            'everything ticked: the shared category, so it also sees what is added later' => [
                [2, 3, 4],
                [11, 21, 22, 31, 41],
                [self::rule($cat, 1, true)],
            ],
            'everything but one course: the shared category without that course' => [
                [2, 3, 4],
                [11, 21, 31, 41],
                [self::rule($cat, 1, true), self::rule($course, 22, false)],
            ],
            'everything but a subcategory: the shared category without it' => [
                [2, 4],
                [11, 21, 22, 41],
                [self::rule($cat, 1, true), self::rule($cat, 3, false)],
            ],
            'a course of the shared category unticked: the shared category is not ticked' => [
                [2, 3, 4],
                [21, 22, 31, 41],
                [self::rule($cat, 2, true), self::rule($cat, 4, true)],
            ],
            'one category and one loose course' => [
                [4],
                [41, 21],
                [self::rule($course, 21, true), self::rule($cat, 4, true)],
            ],
            'a category without one of its courses, and a subcategory of an unticked one' => [
                [3, 4],
                [31],
                [self::rule($cat, 3, true), self::rule($cat, 4, true), self::rule($course, 41, false)],
            ],
            'a category ticked without its subcategory' => [
                [2],
                [21, 22],
                [self::rule($cat, 2, true), self::rule($cat, 3, false)],
            ],
            'ids as the form sends them, as strings' => [
                ['4'],
                ['41'],
                [self::rule($cat, 4, true)],
            ],
        ];
    }

    /**
     * Each box ticked whose parent is not, and each one unticked whose parent is, makes one rule.
     *
     * @dataProvider scope_rules_provider
     * @param array $categoryids Categories ticked
     * @param array $courseids Courses ticked
     * @param array[] $expected Rules
     * @return void
     */
    public function test_get_scope_rules(array $categoryids, array $courseids, array $expected): void {
        $this->assertSame($expected, page::get_scope_rules(self::tree(), $categoryids, $courseids));
    }

    /**
     * Without a shared category there is no tree, and no rule whatever comes ticked.
     *
     * @return void
     */
    public function test_get_scope_rules_without_tree(): void {
        $this->assertSame([], page::get_scope_rules([], [1, 2], [11]));
    }

    /**
     * A shared category with no course of the offer: nothing to tick, so it is never included.
     *
     * @return void
     */
    public function test_get_scope_rules_empty_offer(): void {
        $this->assertSame([], page::get_scope_rules(self::node(1, []), [], []));
    }

    /**
     * A shared category with only its own courses, all ticked: the category, not each course.
     *
     * @return void
     */
    public function test_get_scope_rules_only_own_courses(): void {
        $this->assertSame(
            [self::rule(client_filter::ITEM_CATEGORY, 1, true)],
            page::get_scope_rules(self::node(1, [11, 12]), [], [11, 12])
        );
    }
}
