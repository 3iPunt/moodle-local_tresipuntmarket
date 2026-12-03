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
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\tests\fake_provider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/fake_provider.php');

/**
 * Tests of the search engine with connectors that paginate and that do not, past their last page.
 *
 * @package     local_tresipuntmarket
 * @category    test
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\search\search_engine
 * @covers      \local_tresipuntmarket\search\paginator
 */
final class search_engine_test extends \advanced_testcase {
    /**
     * A connector that paginates like an API: it returns the page asked for and the total it says.
     *
     * @param int $count Contents it has
     * @param int|null $total Total it answers with, null for none; -1 for the number of contents
     * @return fake_provider With the public property $pages: the pages asked for, in order
     */
    private function create_paginating_provider(int $count, ?int $total = -1): fake_provider {
        $this->resetAfterTest();
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();
        $items = [];
        for ($n = 1; $n <= $count; $n++) {
            $items[] = new content('c' . $n, 'Content ' . $n, []);
        }

        return new class ($catalog, $items, $total === -1 ? $count : $total) extends fake_provider {
            /** @var int[] Pages asked for. */
            public array $pages = [];

            /** @var content[] Every content. */
            private array $items;

            /** @var int|null Total answered. */
            private ?int $total;

            /**
             * Constructor.
             *
             * @param catalog $catalog Catalogue
             * @param content[] $items Every content
             * @param int|null $total Total answered
             */
            public function __construct(catalog $catalog, array $items, ?int $total) {
                parent::__construct($catalog);
                $this->items = $items;
                $this->total = $total;
            }

            /**
             * The page asked for, as an API returns it: nothing past the last one.
             *
             * @param search_filter $filter Filter
             * @return provider_result
             */
            public function search(search_filter $filter): provider_result {
                $this->pages[] = $filter->get_page();
                $offset = ($filter->get_page() - 1) * $filter->get_perpage();
                $page = array_slice($this->items, $offset, $filter->get_perpage());
                return new provider_result($page, $this->total, true);
            }
        };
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
     * A connector that paginates is asked once more, for the last page, when the page is past it.
     *
     * @return void
     */
    public function test_paginated_past_the_last_page(): void {
        $provider = $this->create_paginating_provider(10);

        $result = (new search_engine($provider))->search(new search_filter('', null, null, null, 3, 9));

        $this->assertSame([3, 2], $provider->pages);
        $this->assertSame(['c10'], self::ids($result));
        $this->assertSame(2, $result->get_pagination()->get_page());
    }

    /**
     * The biggest page an integer holds: the connector gets MAX_PAGE and then the last page.
     *
     * @return void
     */
    public function test_paginated_huge_page(): void {
        $provider = $this->create_paginating_provider(10);

        $result = (new search_engine($provider))->search(new search_filter('', null, null, null, PHP_INT_MAX, 9));

        $this->assertSame([search_filter::MAX_PAGE, 2], $provider->pages);
        $this->assertSame(['c10'], self::ids($result));
    }

    /**
     * A page within the results is asked for once.
     *
     * @return void
     */
    public function test_paginated_within_range(): void {
        $provider = $this->create_paginating_provider(10);

        $result = (new search_engine($provider))->search(new search_filter('', null, null, null, 2, 9));

        $this->assertSame([2], $provider->pages);
        $this->assertSame(['c10'], self::ids($result));
    }

    /**
     * Without results there is nothing to ask for again: the first page, empty.
     *
     * @return void
     */
    public function test_paginated_without_results(): void {
        $provider = $this->create_paginating_provider(0);

        $result = (new search_engine($provider))->search(new search_filter('', null, null, null, 4, 9));

        $this->assertSame([4], $provider->pages);
        $this->assertSame([], $result->get_items());
        $this->assertSame(1, $result->get_pagination()->get_page());
        $this->assertFalse($result->get_pagination()->is_visible());
    }

    /**
     * Without a total the last page is unknown: no second call, and a link back to the previous page.
     *
     * @return void
     */
    public function test_paginated_without_total(): void {
        $provider = $this->create_paginating_provider(10, null);

        $result = (new search_engine($provider))->search(new search_filter('', null, null, null, 3, 9));

        $this->assertSame([3], $provider->pages);
        $this->assertSame([], $result->get_items());
        $this->assertSame(3, $result->get_pagination()->get_page());
        $export = $result->get_pagination()->export_for_template($provider, []);
        $this->assertSame(2, $export['prev']['page']);
    }

    /**
     * A total that does not match the contents (it changed between calls) is asked for again only once.
     *
     * @return void
     */
    public function test_paginated_asks_again_once(): void {
        $provider = $this->create_paginating_provider(5, 10);

        $result = (new search_engine($provider))->search(new search_filter('', null, null, null, 7, 2));

        $this->assertSame([7, 5], $provider->pages);
        $this->assertSame([], $result->get_items());
    }

    /**
     * A connector that does not paginate gets the page as asked for, and the core shows the last one.
     *
     * @return void
     */
    public function test_local_past_the_last_page(): void {
        $this->resetAfterTest();
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();
        // Its catalogue has two contents, a and b.
        $provider = new fake_provider($catalog);

        $result = (new search_engine($provider))->search(new search_filter('', null, null, null, 5, 1));

        $this->assertSame(['b'], self::ids($result));
        $this->assertSame(2, $result->get_pagination()->get_page());
    }
}
