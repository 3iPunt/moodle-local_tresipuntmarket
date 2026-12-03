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

namespace local_tresipuntmarket\local;

use local_tresipuntmarket\content;

/**
 * Tests of the durations as the language writes them.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\durations
 * @covers      \local_tresipuntmarket\content::get_duration
 */
final class durations_test extends \advanced_testcase {
    /**
     * Minutes, hours, or both, rounded to the minute and never below one; the card says it the same way.
     *
     * @return void
     */
    public function test_format(): void {
        force_current_language('en');
        $this->assertSame('45 min', durations::format(45 * MINSECS));
        $this->assertSame('1 h 20 min', durations::format(80 * MINSECS));
        $this->assertSame('6 h', durations::format(6 * HOURSECS));
        $this->assertSame('7 h 33 min', durations::format(453 * MINSECS + 10));
        $this->assertSame('2 min', durations::format(90));
        $this->assertSame('1 min', durations::format(20));

        $card = new content('a', 'A', [], null, null, 'en', 80 * MINSECS);
        $this->assertSame('1 h 20 min', $card->get_duration());
        $this->assertSame('', (new content('b', 'B', [], null, null, 'en', null))->get_duration());
    }
}
