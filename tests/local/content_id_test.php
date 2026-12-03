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
 * Tests of the content ids of the interface, "<catalogid>:<contentid>".
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\content_id
 */
final class content_id_test extends \advanced_testcase {
    /**
     * Build and parse are inverse, and only the first separator counts.
     *
     * @return void
     */
    public function test_build_and_parse(): void {
        $this->assertSame('7:uuid-1', content_id::build(7, 'uuid-1'));
        $this->assertSame([7, 'uuid-1'], content_id::parse('7:uuid-1'));
        $this->assertSame([12, 'a:b:c'], content_id::parse(content_id::build(12, 'a:b:c')));
    }

    /**
     * Ids that are not "<catalogid>:<contentid>" are rejected.
     *
     * The cases are looped here instead of using a data provider, which PHPUnit 9 (Moodle 4.5) and PHPUnit 11
     * (5.1 and later) declare in different ways.
     *
     * @return void
     */
    public function test_parse_invalid(): void {
        $cases = [
            'no catalogue' => 'uuid-1',
            'catalogue zero' => '0:uuid-1',
            'empty content' => '3:',
            'not a number' => 'x:uuid-1',
        ];
        foreach ($cases as $case => $id) {
            try {
                content_id::parse($id);
                $this->fail("'{$case}' must be rejected");
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidcontentid', $e->errorcode, $case);
            }
        }
    }

    /**
     * The ids of a catalogue become connector ids, without repetitions; those of another catalogue are rejected.
     *
     * @return void
     */
    public function test_to_content_ids(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $catalog = $generator->create_catalog();
        $other = $generator->create_catalog();
        $id = (int)$catalog->get('id');

        $this->assertSame(['a', 'b'], content_id::to_content_ids($catalog, ["{$id}:a", "{$id}:b", "{$id}:a"]));

        $this->expectException(\moodle_exception::class);
        content_id::to_content_ids($catalog, ["{$id}:a", $other->get('id') . ':b']);
    }
}
