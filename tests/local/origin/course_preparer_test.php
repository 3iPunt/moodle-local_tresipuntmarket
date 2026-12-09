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

use core_customfield\api;
use core_customfield\field_controller;
use local_tresipuntmarket\event\course_offered;
use local_tresipuntmarket\event\course_prepared;
use local_tresipuntmarket\event\course_withdrawn;
use moodle_exception;

/**
 * Tests of preparing, offering and withdrawing the courses of the offer.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\course_preparer
 * @covers      \local_tresipuntmarket\local\origin\course_result
 */
final class course_preparer_test extends \advanced_testcase {
    /** @var \core_course_category Shared category. */
    private \core_course_category $category;

    /**
     * A prepared provider, as the administrator.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->category = $this->getDataGenerator()->create_category(['name' => 'Offer']);
        site_setup::run(new setup_options((int)$this->category->id));
    }

    /**
     * The duration of a course as the handler saved it: its value, and that the row is the one of the handler.
     *
     * @param int $courseid Course
     * @return float|null Minutes, null without a row
     */
    private static function get_duration(int $courseid): ?float {
        global $DB;
        $record = $DB->get_record('customfield_data', [
            'fieldid' => course_preparer::get_duration_field(),
            'instanceid' => $courseid,
        ]);
        if (!$record) {
            return null;
        }
        if (property_exists($record, 'component')) {
            // Moodle 5.1 and later: the row the handler sees (customfields.md).
            self::assertSame('core_course', $record->component);
            self::assertSame('course', $record->area);
        }
        return (float)$record->decvalue;
    }

    /**
     * Preparing a course: published with the values of the settings, visible, with its duration and language.
     *
     * @return void
     */
    public function test_prepare(): void {
        global $DB;
        set_config(course_preparer::SETTING_PROVISIONING, course_preparer::PROVISIONING_PROMPT, share::COMPONENT);
        set_config(course_preparer::SETTING_GRADESYNC, 0, share::COMPONENT);
        $course = $this->getDataGenerator()->create_course(['category' => $this->category->id, 'visible' => 0]);
        $sink = $this->redirectEvents();

        $result = course_preparer::prepare((int)$course->id, (object)[
            'publish' => true,
            'makevisible' => true,
            'durationminutes' => 45,
            'lang' => 'en',
        ]);

        $this->assertTrue($result->is_success());
        $this->assertSame([
            course_result::ACTION_PUBLISH,
            course_result::ACTION_VISIBLE,
            course_result::ACTION_DURATION,
            course_result::ACTION_LANG,
        ], $result->get_done());
        $instance = $result->get_readiness()->get_instance();
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $instance->uuid);
        $tool = $DB->get_record('enrol_lti_tools', ['enrolid' => $instance->id], '*', MUST_EXIST);
        $this->assertSame(published_courses::LTI_VERSION, $tool->ltiversion);
        $this->assertSame((int)\context_course::instance($course->id)->id, (int)$tool->contextid);
        $this->assertSame(course_preparer::get_role_id(course_preparer::SETTING_ROLELEARNER, 'student'), (int)$tool->rolelearner);
        $this->assertSame(\auth_plugin_lti::PROVISIONING_MODE_PROMPT_NEW_EXISTING, (int)$tool->provisioningmodelearner);
        $this->assertSame(0, (int)$tool->gradesync);
        $this->assertSame(1, (int)$tool->membersync);
        $this->assertSame(1, (int)$DB->get_field('course', 'visible', ['id' => $course->id]));
        $this->assertSame('en', $DB->get_field('course', 'lang', ['id' => $course->id]));
        $this->assertSame(45.0, self::get_duration((int)$course->id));
        $this->assertNotContains('noduration', $result->get_readiness()->get_warnings());

        $events = array_values(array_filter($sink->get_events(), static fn($e) => $e instanceof course_prepared));
        $this->assertCount(1, $events);
        $this->assertSame(['actions' => $result->get_done()], $events[0]->other);
        $this->assertSame((int)$instance->id, (int)$events[0]->objectid);
        $this->assertSame((int)$course->id, (int)$events[0]->courseid);
        $sink->close();

        // Nothing missing: nothing done and no event.
        $sink = $this->redirectEvents();
        $again = course_preparer::prepare((int)$course->id, (object)['publish' => true, 'makevisible' => true, 'lang' => 'en']);
        $this->assertSame([], $again->get_done());
        $this->assertCount(0, array_filter($sink->get_events(), static fn($e) => $e instanceof course_prepared));
        $sink->close();
        $this->assertCount(1, $DB->get_records('enrol', ['courseid' => $course->id, 'enrol' => 'lti']));

        // The duration, changed by the handler.
        course_preparer::prepare((int)$course->id, (object)['durationminutes' => '120']);
        $this->assertSame(120.0, self::get_duration((int)$course->id));
    }

    /**
     * What cannot be done leaves the course as it was: no duration field, a language not installed.
     *
     * @return void
     */
    public function test_prepare_errors(): void {
        $course = $this->getDataGenerator()->create_course(['category' => $this->category->id]);

        try {
            course_preparer::prepare((int)$course->id, (object)['publish' => true, 'lang' => 'xx_nothere']);
            $this->fail('Expected origin_course_invalidlang');
        } catch (moodle_exception $e) {
            $this->assertSame('origin_course_invalidlang', $e->errorcode);
        }
        $this->assertSame([], course_readiness::get_instances([$course->id]));

        api::delete_field_configuration(field_controller::create(course_preparer::get_duration_field()));
        $this->assertNull(course_preparer::get_duration_field());
        try {
            course_preparer::prepare((int)$course->id, (object)['durationminutes' => 30]);
            $this->fail('Expected origin_course_nodurationfield');
        } catch (moodle_exception $e) {
            $this->assertSame('origin_course_nodurationfield', $e->errorcode);
        }
    }

    /**
     * Withdrawing disables the publication and keeps its UUID; offering it again enables the same one.
     *
     * @return void
     */
    public function test_withdraw_and_offer_keep_the_uuid(): void {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $course = $generator->create_published_course(['category' => $this->category->id]);
        // A second publication, newer: withdrawing has to disable it too, or it would keep offering the course.
        $fields = course_preparer::get_publication_fields(\context_course::instance($course->id)->id);
        $second = enrol_get_plugin('lti')->add_instance($course, $fields);
        $sink = $this->redirectEvents();

        $withdrawn = course_preparer::withdraw((int)$course->id);

        $this->assertSame([course_result::ACTION_WITHDRAW], $withdrawn->get_done());
        $this->assertSame(readiness::OFFER_WITHDRAWN, $withdrawn->get_readiness()->get_offer_state());
        $this->assertSame(ENROL_INSTANCE_DISABLED, (int)$DB->get_field('enrol', 'status', ['id' => $course->enrolid]));
        $this->assertSame(ENROL_INSTANCE_DISABLED, (int)$DB->get_field('enrol', 'status', ['id' => $second]));
        $this->assertSame($course->uuid, $DB->get_field('enrol_lti_tools', 'uuid', ['enrolid' => $course->enrolid]));

        $offered = course_preparer::offer((int)$course->id);

        $this->assertSame([course_result::ACTION_OFFER], $offered->get_done());
        $this->assertSame(readiness::OFFER_OFFERED, $offered->get_readiness()->get_offer_state());
        $this->assertSame($course->uuid, $offered->get_readiness()->get_instance()->uuid);
        $this->assertSame(ENROL_INSTANCE_ENABLED, (int)$DB->get_field('enrol', 'status', ['id' => $course->enrolid]));
        $this->assertSame(2, $DB->count_records('enrol', ['courseid' => $course->id, 'enrol' => 'lti']));

        $events = $sink->get_events();
        $this->assertCount(1, array_filter($events, static fn($e) => $e instanceof course_withdrawn));
        $this->assertCount(1, array_filter($events, static fn($e) => $e instanceof course_offered));
        $sink->close();

        // Already offered: nothing to do.
        $this->assertSame([], course_preparer::offer((int)$course->id)->get_done());
    }

    /**
     * Offering a course that is not published fails, so the page opens "Prepare"; in a batch the others go on.
     *
     * @return void
     */
    public function test_offer_unpublished(): void {
        $generator = $this->getDataGenerator();
        $published = $generator->get_plugin_generator('local_tresipuntmarket')->create_published_course([
            'category' => $this->category->id,
            'status' => ENROL_INSTANCE_DISABLED,
        ]);
        $unpublished = $generator->create_course(['category' => $this->category->id]);

        try {
            course_preparer::offer((int)$unpublished->id);
            $this->fail('Expected origin_course_notpublished');
        } catch (moodle_exception $e) {
            $this->assertSame('origin_course_notpublished', $e->errorcode);
        }

        $results = course_preparer::offer_many([$unpublished->id, $published->id]);

        $this->assertFalse($results[$unpublished->id]->is_success());
        $this->assertSame(get_string('origin_course_notpublished', share::COMPONENT), $results[$unpublished->id]->get_error());
        $this->assertTrue($results[$published->id]->is_success());
        $this->assertSame([course_result::ACTION_OFFER], $results[$published->id]->get_done());
        $this->assertSame([], course_preparer::withdraw((int)$unpublished->id)->get_done());
        $this->assertCount(2, course_preparer::withdraw_many([$unpublished->id, $published->id]));
    }

    /**
     * A batch goes on when a course fails: one that does not exist, a wrong duration or a missing capability.
     *
     * @return void
     */
    public function test_prepare_many_goes_on(): void {
        $generator = $this->getDataGenerator();
        $first = $generator->create_course(['category' => $this->category->id]);
        $second = $generator->create_course(['category' => $this->category->id]);

        $results = course_preparer::prepare_many([
            $first->id => (object)['publish' => true],
            -1 => (object)['publish' => true],
            $second->id => (object)['publish' => true, 'durationminutes' => 'soon'],
        ]);

        $this->assertTrue($results[$first->id]->is_success());
        $this->assertFalse($results[-1]->is_success());
        $this->assertNotSame('', $results[-1]->get_error());
        $this->assertFalse($results[$second->id]->is_success());
        // A failed course is left as it was.
        $this->assertSame([(int)$first->id], array_keys(course_readiness::get_instances([$first->id, $second->id])));

        // Without the capabilities of the course, nothing is published.
        $this->setUser($generator->create_user());
        $third = $generator->create_course(['category' => $this->category->id]);
        $results = course_preparer::prepare_many([$third->id => (object)['publish' => true]]);
        $this->assertFalse($results[$third->id]->is_success());
        $this->assertSame([], course_readiness::get_instances([$third->id]));
    }

    /**
     * Whether a course is in the shared category or below it, and the courses there.
     *
     * @return void
     */
    public function test_shared_tree(): void {
        $generator = $this->getDataGenerator();
        $sub = $generator->create_category(['parent' => $this->category->id]);
        $inside = $generator->create_course(['category' => $this->category->id]);
        $below = $generator->create_course(['category' => $sub->id, 'visible' => 0]);
        $outside = $generator->create_course();

        $this->assertTrue(course_preparer::is_in_shared_tree((int)$inside->id));
        $this->assertTrue(course_preparer::is_in_shared_tree((int)$below->id));
        $this->assertFalse(course_preparer::is_in_shared_tree((int)$outside->id));
        $this->assertFalse(course_preparer::is_in_shared_tree(-1));
        $ids = course_preparer::get_shared_course_ids();
        sort($ids);
        $this->assertSame([(int)$inside->id, (int)$below->id], $ids);
        $this->assertSame([(int)$inside->id], course_preparer::get_shared_course_ids(true));

        unset_config(share::SETTING_CATEGORY, share::COMPONENT);
        $this->assertFalse(course_preparer::is_in_shared_tree((int)$inside->id));
        $this->assertSame([], course_preparer::get_shared_course_ids());
    }
}
