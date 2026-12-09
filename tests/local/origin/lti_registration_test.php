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

/**
 * Tests of the LTI registrations of the client sites, the only place that uses the internal API of enrol_lti.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\lti_registration
 */
final class lti_registration_test extends \advanced_testcase {
    /**
     * A draft: incomplete, with its registration URL, and deleted on request.
     *
     * @return void
     */
    public function test_draft(): void {
        global $DB;
        $this->resetAfterTest();

        $id = lti_registration::create_draft('  Campus Norte  ');

        $registration = lti_registration::get($id);
        $this->assertSame($id, $registration->id);
        $this->assertFalse($registration->complete);
        $this->assertSame('Campus Norte', $DB->get_field(lti_registration::TABLE, 'name', ['id' => $id]));
        $url = lti_registration::get_registration_url($registration);
        $this->assertStringEndsWith('/enrol/lti/register.php', $url->get_path(false));
        $this->assertSame($registration->uniqueid, $url->get_param('token'));

        $this->assertTrue(lti_registration::delete_draft($id));
        $this->assertNull(lti_registration::get($id));
        $this->assertFalse(lti_registration::delete_draft($id));
        $this->assertFalse(lti_registration::delete_draft(0));
    }

    /**
     * A complete registration is never deleted here, has no registration URL, and is found as login.php finds it.
     *
     * @return void
     */
    public function test_complete(): void {
        $this->resetAfterTest();
        $registration = $this->getDataGenerator()->get_plugin_generator('enrol_lti')->create_application_registration([
            'name' => 'Campus',
            'platformid' => 'https://campus.example.com',
            'clientid' => 'abc123',
            'authrequesturl' => 'https://campus.example.com/mod/lti/auth.php',
            'jwksurl' => 'https://campus.example.com/mod/lti/certs.php',
            'accesstokenurl' => 'https://campus.example.com/mod/lti/token.php',
        ]);
        $id = (int)$registration->get_id();
        $draft = lti_registration::create_draft('Other');

        $record = lti_registration::get($id);
        $this->assertTrue($record->complete);
        $this->assertNull(lti_registration::get_registration_url($record));
        $this->assertFalse(lti_registration::delete_draft($id));
        $this->assertNotNull(lti_registration::get($id));

        $this->assertSame($id, lti_registration::find_by_launch('https://campus.example.com', 'abc123'));
        $this->assertSame($id, lti_registration::find_by_launch('https://campus.example.com', $registration->get_uniqueid()));
        $this->assertNull(lti_registration::find_by_launch('https://campus.example.com', 'other'));
        $this->assertNull(lti_registration::find_by_launch('', 'abc123'));

        $many = lti_registration::get_many([$id, $draft, 0, -3, $id]);
        $this->assertEqualsCanonicalizing([$id, $draft], array_keys($many));
        $this->assertSame([], lti_registration::get_many([]));
    }
}
