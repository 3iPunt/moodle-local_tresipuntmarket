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

namespace local_tresipuntmarket\search;

use local_tresipuntmarket\content;
use local_tresipuntmarket\provider;

/**
 * Tests of the local pagination and of the page a search asks for.
 *
 * @package     local_tresipuntmarket
 * @category    test
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\search\paginator
 * @covers      \local_tresipuntmarket\search\search_filter
 * @covers      \local_tresipuntmarket\search\pagination
 */
final class paginator_test extends \basic_testcase {
    /**
     * A catalogue of contents c1, c2...
     *
     * @param int $count Number of contents
     * @return provider_result
     */
    private static function catalogue(int $count): provider_result {
        $items = [];
        for ($n = 1; $n <= $count; $n++) {
            $items[] = new content('c' . $n, 'Content ' . $n, []);
        }
        return provider_result::from_items($items);
    }

    /**
     * Ids of the contents of a result.
     *
     * @param search_result $result Result
     * @return string[]
     */
    private static function ids(search_result $result): array {
        return array_map(static fn(content $content) => $content->get_id(), $result->get_items());
    }

    /**
     * Numbered pages the template gets, and the active one.
     *
     * @param pagination $pagination Pagination
     * @return array [numbers, active numbers]
     */
    private function pages(pagination $pagination): array {
        $export = $pagination->export_for_template($this->createMock(provider::class), []);
        $pages = array_filter($export['pages'], static fn(array $page) => empty($page['ellipsis']));
        return [
            array_values(array_column($pages, 'number')),
            array_values(array_column(array_filter($pages, static fn(array $page) => $page['active']), 'number')),
        ];
    }

    /**
     * A page within the results: its items and the links around it.
     *
     * @return void
     */
    public function test_page_within_range(): void {
        $result = (new paginator())->to_search_result(self::catalogue(10), new search_filter('', null, null, null, 1, 9));

        $this->assertCount(9, $result->get_items());
        $this->assertSame(1, $result->get_pagination()->get_page());
        $export = $result->get_pagination()->export_for_template($this->createMock(provider::class), []);
        $this->assertArrayNotHasKey('prev', $export);
        $this->assertSame(2, $export['next']['page']);
        $this->assertSame([[1, 2], [1]], $this->pages($result->get_pagination()));
    }

    /**
     * Past the last page the last one is shown, with its number active, not "no results".
     *
     * @return void
     */
    public function test_page_past_the_last(): void {
        $result = (new paginator())->to_search_result(self::catalogue(10), new search_filter('', null, null, null, 3, 9));

        $this->assertSame(['c10'], self::ids($result));
        $this->assertSame(2, $result->get_pagination()->get_page());
        $export = $result->get_pagination()->export_for_template($this->createMock(provider::class), []);
        $this->assertSame(1, $export['prev']['page']);
        $this->assertArrayNotHasKey('next', $export);
        $this->assertSame(10, $export['from']);
        $this->assertSame(10, $export['to']);
        $this->assertSame([[1, 2], [2]], $this->pages($result->get_pagination()));
    }

    /**
     * The biggest page an integer holds is the last page too, without a TypeError in the slice.
     *
     * @return void
     */
    public function test_huge_page(): void {
        $filter = new search_filter('', null, null, null, PHP_INT_MAX, 9);
        $this->assertSame(search_filter::MAX_PAGE, $filter->get_page());

        $result = (new paginator())->to_search_result(self::catalogue(10), $filter);

        $this->assertSame(['c10'], self::ids($result));
        $this->assertSame(2, $result->get_pagination()->get_page());
    }

    /**
     * Without results any page is the first one, with nothing before it.
     *
     * @return void
     */
    public function test_page_without_results(): void {
        $result = (new paginator())->to_search_result(self::catalogue(0), new search_filter('', null, null, null, 3, 9));

        $this->assertSame([], $result->get_items());
        $this->assertSame(1, $result->get_pagination()->get_page());
        $this->assertFalse($result->get_pagination()->is_visible());
    }

    /**
     * A page as big as an integer holds everything and has no next page.
     *
     * @return void
     */
    public function test_huge_perpage(): void {
        $filter = new search_filter('', null, null, null, 2, PHP_INT_MAX);

        $result = (new paginator())->to_search_result(self::catalogue(3), $filter);

        $this->assertSame(['c1', 'c2', 'c3'], self::ids($result));
        $this->assertSame(1, $result->get_pagination()->get_page());
        $this->assertFalse($result->get_pagination()->is_visible());
    }

    /**
     * The page of a filter stays between 1 and MAX_PAGE, also on another page of the same search.
     *
     * @return void
     */
    public function test_filter_page_bounds(): void {
        $filter = new search_filter('leader', 'es', duration_range::create(null, 600), '7', -4, 9);
        $this->assertSame(1, $filter->get_page());

        $other = $filter->with_page(PHP_INT_MAX);
        $this->assertSame(search_filter::MAX_PAGE, $other->get_page());
        $this->assertSame(1, $filter->get_page(), 'The filter is not changed.');
        $this->assertSame(['leader', 'es', 600, '7', 9], [$other->get_query(), $other->get_language(),
            $other->get_duration()->get_max(), $other->get_category(), $other->get_perpage()]);
        $this->assertSame(1, $filter->with_page(0)->get_page());
    }
}
