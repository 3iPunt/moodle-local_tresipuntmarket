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
 * Tests of the figures and the warnings of the Summary of the provider.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\summary
 */
final class summary_test extends \advanced_testcase {
    /** @var int A fixed time. */
    private const NOW = 1780308000;

    /**
     * Figures and warnings of a provider with some clients and courses.
     *
     * @return void
     */
    public function test_counts_and_attention(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        // Written at once, as the tests of logstore_standard do: a buffered event would be written when the test resets
        // the log manager, outside the test.
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);
        $category = $this->getDataGenerator()->create_category(['name' => 'Offer']);
        site_setup::run(new setup_options((int)$category->id));
        $this->mock_clock_with_frozen(self::NOW);
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');

        // Courses: one with everything, one offered without duration, one withdrawn and one not published.
        $ready = $generator->create_published_course([
            'category' => $category->id,
            'fullname' => 'Ready',
            'summary' => '<p>Summary</p>',
            'lang' => 'en',
            'customfield_' . published_courses::DURATION_FIELD => 60,
        ]);
        $this->getDataGenerator()->create_module('page', ['course' => $ready->id]);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_course::instance($ready->id)->id,
            'component' => 'course',
            'filearea' => 'overviewfiles',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'cover.png',
            'mimetype' => 'image/png',
        ], base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        $notready = $generator->create_published_course(['category' => $category->id, 'fullname' => 'Not ready']);
        $generator->create_published_course(['category' => $category->id, 'status' => ENROL_INSTANCE_DISABLED]);
        $this->getDataGenerator()->create_course(['category' => $category->id]);

        // Clients: one active that expires soon and never read the catalogue, one pending and one suspended.
        $expiring = $generator->create_client(['name' => 'Expiring', 'timeexpires' => self::NOW + 10 * DAYSECS]);
        $DB->set_field(client::TABLE, 'timecreated', self::NOW - 100 * DAYSECS, ['id' => $expiring->get('id')]);
        $pending = $generator->create_client(['name' => 'Pending', 'registration' => 'draft']);
        $generator->create_client(['name' => 'Suspended', 'status' => client::STATUS_SUSPENDED]);

        $counts = summary::get_counts();

        $this->assertSame(1, $counts['active']);
        $this->assertSame(1, $counts['pending']);
        $this->assertSame(1, $counts['clients'][client::STATE_SUSPENDED]);
        $this->assertSame(2, $counts['offered']);
        $this->assertSame(1, $counts['notready']);
        $this->assertSame(0, $counts['launches']);
        $this->assertSame(0, $counts['learners']);

        $attention = array_column(summary::get_attention(), null, 'type');
        $this->assertSame(
            [summary::ATTENTION_EXPIRING, summary::ATTENTION_INACTIVE, summary::ATTENTION_NOTREADY, summary::ATTENTION_PENDING],
            array_keys($attention)
        );
        $this->assertSame((int)$expiring->get('id'), $attention[summary::ATTENTION_EXPIRING]['items'][0]['id']);
        $this->assertSame(self::NOW + 10 * DAYSECS, $attention[summary::ATTENTION_EXPIRING]['items'][0]['timeexpires']);
        $this->assertSame(1, $attention[summary::ATTENTION_INACTIVE]['count']);
        $this->assertSame([['id' => (int)$notready->id, 'name' => 'Not ready']], $attention[summary::ATTENTION_NOTREADY]['items']);
        $this->assertSame((int)$pending->get('id'), $attention[summary::ATTENTION_PENDING]['items'][0]['id']);

        // Without the standard log, no launches.
        set_config('enabled_stores', '', 'tool_log');
        $this->assertNull(summary::get_counts()['launches']);
    }

    /**
     * A provider without anything has nothing to warn about.
     *
     * @return void
     */
    public function test_empty(): void {
        $this->resetAfterTest();
        $counts = summary::get_counts();
        $this->assertSame(0, $counts['active']);
        $this->assertSame(0, $counts['offered']);
        $this->assertSame([], summary::get_attention());
    }
}
