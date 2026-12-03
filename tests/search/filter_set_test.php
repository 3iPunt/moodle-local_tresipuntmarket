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
 * Tests of the order of the filter options.
 *
 * @package     local_tresipuntmarket
 * @category    test
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\search\filter_set
 */
final class filter_set_test extends \basic_testcase {
    /**
     * Languages and categories in alphabetical order, whatever the case and the accents.
     *
     * @return void
     */
    public function test_labels_in_alphabetical_order(): void {
        $set = filter_set::from_raw_values(
            ['es' => 'Español', 'en' => 'English', 'eu' => 'euskara', 'ca' => 'Català'],
            [1 => 'Zoología', 2 => 'idiomas', 3 => 'Área de salud', 4 => 'Economía'],
            [],
            new search_filter('', 'en', null, '2')
        )->to_array();

        $this->assertSame(['Català', 'English', 'Español', 'euskara'], array_column($set['languages'], 'label'));
        $this->assertSame(['ca', 'en', 'es', 'eu'], array_column($set['languages'], 'value'));
        $this->assertSame(['Área de salud', 'Economía', 'idiomas', 'Zoología'], array_column($set['categories'], 'label'));
        $this->assertSame(['3', '4', '2', '1'], array_column($set['categories'], 'value'));
        $this->assertSame([false, true, false, false], array_column($set['languages'], 'selected'));
        $this->assertSame([false, false, true, false], array_column($set['categories'], 'selected'));
    }

    /**
     * Durations arrive as numbers of contents by seconds and leave as the bars of the filter; labels of the old
     * contract ("≤ 50 min (71)") are not counts and are ignored.
     *
     * @return void
     */
    public function test_durations_become_bars(): void {
        $set = filter_set::from_raw_values([], [], [
            0 => 2,
            600 => 3,
            3600 => 1,
        ], new search_filter('', null, duration_range::create(600, null)))->to_array();

        $this->assertTrue($set['duration']['supported']);
        $this->assertTrue($set['duration']['show']);
        $this->assertSame(4, $set['duration']['total']);
        $this->assertSame(2, $set['duration']['unknown']);
        $this->assertSame(4, array_sum(array_column($set['duration']['bins'], 'count')));
        $this->assertArrayNotHasKey('durations', $set);

        $old = filter_set::from_raw_values([], [], [
            3000 => '≤ 50 min (71)',
            'gt:25200' => '> 7 h (18)',
        ], new search_filter())->to_array();
        $this->assertTrue($old['duration']['supported']);
        $this->assertFalse($old['duration']['show']);
        $this->assertSame([], $old['duration']['bins']);

        $none = filter_set::from_raw_values([], [], null, new search_filter())->to_array();
        $this->assertFalse($none['duration']['supported']);
        $this->assertFalse($none['duration']['show']);
    }
}
