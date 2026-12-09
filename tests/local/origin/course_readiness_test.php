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

use context_course;

/**
 * Tests of the traffic light of the courses of the offer.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\course_readiness
 * @covers      \local_tresipuntmarket\local\origin\readiness
 */
final class course_readiness_test extends \advanced_testcase {
    /** @var int A fixed time. */
    private const NOW = 1780308000;

    /** @var \core_course_category Shared category. */
    private \core_course_category $category;

    /**
     * A prepared provider, with the duration field, and the clock frozen.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->category = $this->getDataGenerator()->create_category(['name' => 'Offer']);
        site_setup::run(new setup_options((int)$this->category->id));
        $this->mock_clock_with_frozen(self::NOW);
    }

    /**
     * A course with everything the catalogue shows: published, visible, duration, image, summary, language and an
     * activity.
     *
     * @param array $record Course fields and publication (status, enrolstartdate, enrolenddate)
     * @param bool $publish Whether to publish it
     * @return \stdClass
     */
    private function create_full_course(array $record = [], bool $publish = true): \stdClass {
        $generator = $this->getDataGenerator();
        $record += [
            'category' => $this->category->id,
            'summary' => '<p>About leadership</p>',
            'summaryformat' => FORMAT_HTML,
            'lang' => 'en',
            'customfield_' . published_courses::DURATION_FIELD => 90,
        ];
        if ($publish) {
            $course = $generator->get_plugin_generator('local_tresipuntmarket')->create_published_course($record);
        } else {
            $course = $generator->create_course($record);
        }
        $generator->create_module('page', ['course' => $course->id]);
        $this->add_image($course->id);
        return $course;
    }

    /**
     * Give a course its course image.
     *
     * @param int $courseid Course
     * @return void
     */
    private function add_image(int $courseid): void {
        get_file_storage()->create_file_from_string([
            'contextid' => context_course::instance($courseid)->id,
            'component' => 'course',
            'filearea' => 'overviewfiles',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'cover.png',
            'mimetype' => 'image/png',
        ], base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
    }

    /**
     * A course with everything is ready; each blocker and warning is seen.
     *
     * @return void
     */
    public function test_levels(): void {
        global $DB;
        $ready = $this->create_full_course();
        $hidden = $this->create_full_course(['visible' => 0]);
        $notpublished = $this->create_full_course([], false);
        $disabled = $this->create_full_course(['status' => ENROL_INSTANCE_DISABLED]);
        $future = $this->create_full_course(['enrolstartdate' => self::NOW + DAYSECS]);
        $ended = $this->create_full_course(['enrolenddate' => self::NOW - DAYSECS]);
        $bare = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_published_course([
            'category' => $this->category->id,
            'summary' => '<p> </p>',
        ]);
        $DB->set_field('course', 'lang', '', ['id' => $bare->id]);

        $ids = [$ready->id, $hidden->id, $notpublished->id, $disabled->id, $future->id, $ended->id, $bare->id, 0, -5];
        $result = course_readiness::for_courses($ids);

        $this->assertCount(7, $result);
        $this->assertSame(readiness::LEVEL_READY, $result[$ready->id]->get_level());
        $this->assertSame([], $result[$ready->id]->get_blockers());
        $this->assertSame([], $result[$ready->id]->get_warnings());
        $this->assertSame(readiness::OFFER_OFFERED, $result[$ready->id]->get_offer_state());
        $this->assertSame($ready->uuid, $result[$ready->id]->get_instance()->uuid);

        $this->assertSame(['notvisible'], $result[$hidden->id]->get_blockers());
        $this->assertSame(readiness::LEVEL_BLOCKED, $result[$hidden->id]->get_level());
        $this->assertSame(['notpublished'], $result[$notpublished->id]->get_blockers());
        $this->assertSame(readiness::OFFER_NOTOFFERED, $result[$notpublished->id]->get_offer_state());
        $this->assertNull($result[$notpublished->id]->get_instance());
        $this->assertSame(['disabled'], $result[$disabled->id]->get_blockers());
        $this->assertSame(readiness::OFFER_WITHDRAWN, $result[$disabled->id]->get_offer_state());
        $this->assertSame(['outofdates'], $result[$future->id]->get_blockers());
        $this->assertSame(['outofdates'], $result[$ended->id]->get_blockers());

        $this->assertSame(readiness::LEVEL_WARNING, $result[$bare->id]->get_level());
        $this->assertSame(readiness::WARNINGS, $result[$bare->id]->get_warnings());
        $this->assertSame(get_string('origin_ready_noduration', share::COMPONENT), readiness::get_message('noduration'));
    }

    /**
     * With several publications of a course, the oldest one; an activity publication does not count.
     *
     * @return void
     */
    public function test_oldest_publication(): void {
        $course = $this->create_full_course();
        $context = context_course::instance($course->id);
        $fields = course_preparer::get_publication_fields($context->id);
        enrol_get_plugin('lti')->add_instance($course, ['status' => ENROL_INSTANCE_DISABLED] + $fields);

        $instance = course_readiness::get_instances([$course->id])[$course->id];

        $this->assertSame((int)$course->enrolid, $instance->id);
        $this->assertSame(ENROL_INSTANCE_ENABLED, $instance->status);

        $other = $this->getDataGenerator()->create_course(['category' => $this->category->id]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $other->id]);
        $this->getDataGenerator()->create_lti_tool((object)[
            'courseid' => $other->id,
            'cmid' => $page->cmid,
            'ltiversion' => 'LTI-1p3',
        ]);
        $this->assertSame([], course_readiness::get_instances([$other->id]));
    }

    /**
     * The same queries for a page of two courses as for a page of eight: no query per course.
     *
     * @return void
     */
    public function test_queries_do_not_grow(): void {
        global $DB;
        $courses = [];
        for ($i = 0; $i < 8; $i++) {
            $courses[] = (int)$this->create_full_course()->id;
        }
        // The first call reads the columns of customfield_data, which the database layer then keeps.
        course_readiness::for_courses($courses);

        $reads = $DB->perf_get_reads();
        course_readiness::for_courses(array_slice($courses, 0, 2));
        $two = $DB->perf_get_reads() - $reads;
        $reads = $DB->perf_get_reads();
        course_readiness::for_courses($courses);
        $eight = $DB->perf_get_reads() - $reads;

        $this->assertSame($two, $eight);
    }

    /**
     * The courses offered now: visible, in the shared tree, published, enabled and within their dates.
     *
     * @return void
     */
    public function test_get_offered_course_ids(): void {
        $offered = $this->create_full_course();
        $this->create_full_course(['visible' => 0]);
        $this->create_full_course(['status' => ENROL_INSTANCE_DISABLED]);
        $this->create_full_course(['enrolenddate' => self::NOW - DAYSECS]);
        $this->create_full_course([], false);
        $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_published_course();

        $this->assertSame([(int)$offered->id], course_readiness::get_offered_course_ids());
    }

    /**
     * The traffic light, for the template.
     *
     * @return void
     */
    public function test_export_for_template(): void {
        global $PAGE;
        $course = $this->create_full_course(['visible' => 0]);

        $data = course_readiness::for_course((int)$course->id)->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data['blocked']);
        $this->assertSame('offered', $data['offerstate']);
        $expected = [['code' => 'notvisible', 'message' => get_string('origin_ready_notvisible', share::COMPONENT)]];
        $this->assertSame($expected, $data['blockers']);
        $this->assertNull(course_readiness::for_course(-1));
    }
}
