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

/**
 * Tests of the bars of the duration filter and of the durations a search asks for.
 *
 * @package     local_tresipuntmarket
 * @category    test
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\search\duration_histogram
 * @covers      \local_tresipuntmarket\search\duration_range
 */
final class duration_histogram_test extends \basic_testcase {
    /**
     * From the shortest course to the longest in 20 bars of whole minutes: from 5 min to 6 h 5 min, bars of 18 min. A
     * course on an edge is in the bar that ends there; the shortest one, in the first bar.
     *
     * @return void
     */
    public function test_bars_from_the_shortest_to_the_longest(): void {
        $histogram = duration_histogram::from_counts([
            5 * MINSECS => 3,
            23 * MINSECS => 2,
            24 * MINSECS => 1,
            365 * MINSECS => 4,
            0 => 7,
        ]);
        $bins = $histogram->get_bins();

        $this->assertCount(20, $bins);
        $this->assertSame(['from' => 5 * MINSECS, 'to' => 23 * MINSECS, 'count' => 5], $bins[0]);
        $this->assertSame(['from' => 23 * MINSECS, 'to' => 41 * MINSECS, 'count' => 1], $bins[1]);
        $this->assertSame(['from' => 347 * MINSECS, 'to' => 365 * MINSECS, 'count' => 4], $bins[19]);
        $this->assertSame(10, $histogram->get_total());
        $this->assertSame(7, $histogram->get_unknown());
        $this->assertTrue($histogram->is_shown());
    }

    /**
     * Ends that are not whole minutes are rounded out, and a short span goes minute by minute: from 2 to 15 min, 13 bars.
     * The last bar ends at the longest course.
     *
     * @return void
     */
    public function test_short_span_goes_minute_by_minute(): void {
        $bins = duration_histogram::from_counts([2 * MINSECS + 20 => 1, 14 * MINSECS + 40 => 1])->get_bins();

        $this->assertCount(13, $bins);
        $this->assertSame(2 * MINSECS, $bins[0]['from']);
        $this->assertSame(15 * MINSECS, $bins[12]['to']);
        $this->assertSame([1, 1], [$bins[0]['count'], $bins[12]['count']]);

        $uneven = duration_histogram::from_counts([MINSECS => 1, 30 * MINSECS => 1])->get_bins();
        $this->assertCount(15, $uneven, 'Bars of 2 min from 1 to 30 min: the last one is shorter.');
        $this->assertSame([29 * MINSECS, 30 * MINSECS], [$uneven[14]['from'], $uneven[14]['to']]);
    }

    /**
     * Courses that last about the same give no bars, and the filter hides unless a duration is chosen (to remove it).
     * Without counts the connector cannot filter by duration.
     *
     * @return void
     */
    public function test_no_bars_when_the_courses_last_about_the_same(): void {
        $counts = [30 * MINSECS => 5, 33 * MINSECS => 2];
        $histogram = duration_histogram::from_counts($counts);
        $this->assertSame([], $histogram->get_bins());
        $this->assertTrue($histogram->is_supported());
        $this->assertFalse($histogram->is_shown());
        $this->assertSame(7, $histogram->get_total());

        $chosen = duration_histogram::from_counts($counts, duration_range::create(null, 31 * MINSECS));
        $this->assertTrue($chosen->is_shown());

        $unsupported = duration_histogram::from_counts(null, duration_range::create(null, 31 * MINSECS));
        $this->assertFalse($unsupported->is_supported());
        $this->assertFalse($unsupported->is_shown());

        $empty = duration_histogram::from_counts([0 => 4]);
        $this->assertSame([0, 4], [$empty->get_total(), $empty->get_unknown()]);
        $this->assertFalse($empty->is_shown());
    }

    /**
     * What the filter shows before it is applied is what the search finds: for every pair of edges, the bars between
     * them add up to the courses the range of those edges matches (a thumb at its end sets no bound), with courses on
     * the edges and without a duration.
     *
     * @return void
     */
    public function test_bars_between_two_edges_are_what_the_search_finds(): void {
        mt_srand(20261202);
        $durations = [];
        for ($i = 0; $i < 400; $i++) {
            // Whole minutes, as both connectors give them, with many on round values: the edges are hit often.
            $durations[] = mt_rand(0, 9) === 0 ? 0 : mt_rand(3, 453) * MINSECS;
        }
        $counts = array_count_values($durations);
        $bins = duration_histogram::from_counts($counts)->get_bins();
        $edges = array_merge([$bins[0]['from']], array_column($bins, 'to'));
        $last = count($edges) - 1;

        for ($from = 0; $from < $last; $from++) {
            for ($to = $from + 1; $to <= $last; $to++) {
                $range = duration_range::create($from > 0 ? $edges[$from] : null, $to < $last ? $edges[$to] : null);
                $found = count(array_filter($durations, static fn(int $seconds) => $range === null
                    || $range->matches($seconds ?: null)));
                $shown = $range === null ? count($durations)
                    : array_sum(array_column(array_slice($bins, $from, $to - $from), 'count'));
                $this->assertSame($found, $shown, "Thumbs on edges {$from} and {$to}.");
            }
        }
    }

    /**
     * A range keeps a bound only when it is positive; the minimum is left out and the maximum kept; a course without a
     * duration matches no range.
     *
     * @return void
     */
    public function test_range(): void {
        $this->assertNull(duration_range::create(null, null));
        $this->assertNull(duration_range::create(0, -60));

        $range = duration_range::create(600, 3600);
        $this->assertSame([600, 3600], [$range->get_min(), $range->get_max()]);
        $this->assertFalse($range->matches(600));
        $this->assertTrue($range->matches(601));
        $this->assertTrue($range->matches(3600));
        $this->assertFalse($range->matches(3601));
        $this->assertFalse($range->matches(null));
        $this->assertFalse($range->matches(0));

        $upto = duration_range::create(0, 3600);
        $this->assertNull($upto->get_min());
        $this->assertTrue($upto->matches(1));

        $filter = new search_filter('', null, $range);
        $this->assertTrue($filter->has_filters());
        $this->assertFalse($filter->matches_duration(null));
        $this->assertTrue($filter->without_duration()->matches_duration(null));
        $this->assertSame(['durationmin' => 600, 'durationmax' => 3600], array_intersect_key(
            $filter->to_array(),
            ['durationmin' => 0, 'durationmax' => 0]
        ));
        $this->assertSame($range, $filter->get_duration(), 'without_duration() does not change the filter.');
    }
}
