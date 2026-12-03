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

/**
 * Tests of the numbers as the language writes them.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\numbers
 */
final class numbers_test extends \advanced_testcase {
    /**
     * Thousands and millions with the separator of the language pack (English: comma), unlike format_float().
     *
     * @return void
     */
    public function test_format(): void {
        force_current_language('en');
        $this->assertSame('8', numbers::format(8));
        $this->assertSame('3,147', numbers::format(3147));
        $this->assertSame('1,234,567', numbers::format(1234567));
        $this->assertSame('3147', format_float(3147, 0));
    }
}
