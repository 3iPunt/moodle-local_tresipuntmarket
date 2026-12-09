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

/**
 * Tests of the forms that can be sent once ("New client" and "Renew"): reloading the response that draws the kit does
 * not create another client nor renew again.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\output\origin\single_use
 * @covers      \local_tresipuntmarket\output\origin\confirm
 */
final class single_use_test extends \advanced_testcase {
    /**
     * An id is pending until its action ends well, and then refused: the second send of the same form does nothing.
     *
     * @return void
     */
    public function test_once(): void {
        global $SESSION;
        $this->resetAfterTest();

        $id = single_use::issue(single_use::NEW_CLIENT);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $id);
        $this->assertTrue(single_use::is_pending(single_use::NEW_CLIENT, $id));
        // A failed action does not use it: the form can be sent again.
        $this->assertTrue(single_use::is_pending(single_use::NEW_CLIENT, $id));

        single_use::complete(single_use::NEW_CLIENT, $id);
        $this->assertFalse(single_use::is_pending(single_use::NEW_CLIENT, $id));

        // Unknown, empty or of another form.
        $this->assertFalse(single_use::is_pending(single_use::NEW_CLIENT, ''));
        $this->assertFalse(single_use::is_pending(single_use::NEW_CLIENT, str_repeat('a', 32)));
        $this->assertFalse(single_use::is_pending(single_use::RENEW, $id, 0));
        // Nothing but the ids and the subjects done is kept.
        $this->assertSame([single_use::NEW_CLIENT => [$id => [0]]], $SESSION->local_tresipuntmarket_singleuse);
    }

    /**
     * The id of a page with the "Renew" of several clients is used per client.
     *
     * @return void
     */
    public function test_subjects(): void {
        $this->resetAfterTest();
        $id = single_use::issue(single_use::RENEW);

        single_use::complete(single_use::RENEW, $id, 5);

        $this->assertFalse(single_use::is_pending(single_use::RENEW, $id, 5));
        $this->assertTrue(single_use::is_pending(single_use::RENEW, $id, 6));
        single_use::complete(single_use::RENEW, $id, 6);
        $this->assertFalse(single_use::is_pending(single_use::RENEW, $id, 6));
    }

    /**
     * Only the last MAX_IDS ids of a form are kept, so the session does not grow.
     *
     * @return void
     */
    public function test_limit(): void {
        $this->resetAfterTest();
        $first = single_use::issue(single_use::RENEW);
        $ids = [];
        for ($i = 0; $i < single_use::MAX_IDS; $i++) {
            $ids[] = single_use::issue(single_use::RENEW);
        }

        $this->assertFalse(single_use::is_pending(single_use::RENEW, $first, 1));
        foreach ($ids as $id) {
            $this->assertTrue(single_use::is_pending(single_use::RENEW, $id, 1));
        }
    }

    /**
     * The form of "Renew" carries the id, and the token never goes in it.
     *
     * @return void
     */
    public function test_renew_form_carries_id(): void {
        global $PAGE;
        $this->resetAfterTest();
        $id = single_use::issue(single_use::RENEW);
        $confirm = new confirm([
            'type' => 'renew',
            'clientid' => 3,
            'clientname' => 'Campus',
            'actionurl' => 'https://example.org/local/tresipuntmarket/panel/origin_client.php',
            'sesskey' => 'abc',
            'formid' => $id,
        ]);

        $html = $PAGE->get_renderer('local_tresipuntmarket')->render($confirm);

        $this->assertStringContainsString('name="formid" value="' . $id . '"', $html);
        $this->assertSame($id, json_decode($confirm->get_json(), true)['formid']);
    }
}
