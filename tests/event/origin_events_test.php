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

namespace local_tresipuntmarket\event;

use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\setup_result;
use local_tresipuntmarket\local\origin\setup_step;
use local_tresipuntmarket\reportbuilder\local\entities\audit_log;
use stdClass;

/**
 * Tests of the events of the catalogue provider and their place in the audit of the panel.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\event\client_created
 * @covers      \local_tresipuntmarket\event\client_updated
 * @covers      \local_tresipuntmarket\event\client_scope_updated
 * @covers      \local_tresipuntmarket\event\client_token_renewed
 * @covers      \local_tresipuntmarket\event\client_suspended
 * @covers      \local_tresipuntmarket\event\client_reactivated
 * @covers      \local_tresipuntmarket\event\client_revoked
 * @covers      \local_tresipuntmarket\event\client_registration_regenerated
 * @covers      \local_tresipuntmarket\event\course_prepared
 * @covers      \local_tresipuntmarket\event\course_offered
 * @covers      \local_tresipuntmarket\event\course_withdrawn
 * @covers      \local_tresipuntmarket\event\site_prepared
 * @covers      \local_tresipuntmarket\event\site_repaired
 * @covers      \local_tresipuntmarket\local\origin\client_event_trait
 * @covers      \local_tresipuntmarket\local\origin\course_event_trait
 * @covers      \local_tresipuntmarket\local\origin\site_event_trait
 * @covers      \local_tresipuntmarket\reportbuilder\local\entities\audit_log
 */
final class origin_events_test extends \advanced_testcase {
    /** @var string[] Events of a client, with their create, read, update or delete. */
    private const CLIENT_EVENTS = [
        client_created::class => 'c',
        client_updated::class => 'u',
        client_scope_updated::class => 'u',
        client_token_renewed::class => 'u',
        client_suspended::class => 'u',
        client_reactivated::class => 'u',
        client_revoked::class => 'u',
        client_registration_regenerated::class => 'u',
    ];

    /**
     * Short name of an event class.
     *
     * @param string $class Event class
     * @return string
     */
    private static function short(string $class): string {
        return substr($class, strrpos($class, '\\') + 1);
    }

    /**
     * The events of a client: in the system context, with the client as object and its name, never its token nor
     * its hint.
     *
     * @return void
     */
    public function test_client_events(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $client = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_client([
            'name' => 'Campus Norte',
            'token' => md5('phpunit-fake-token-events'),
        ]);
        $sink = $this->redirectEvents();

        foreach (array_keys(self::CLIENT_EVENTS) as $class) {
            $class::create_from_client($client, ['changed' => ['name']])->trigger();
        }

        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(count(self::CLIENT_EVENTS), $events);
        foreach ($events as $event) {
            $class = get_class($event);
            $this->assertSame(self::CLIENT_EVENTS[$class], $event->crud);
            $this->assertSame((int)\context_system::instance()->id, (int)$event->contextid);
            $this->assertSame(client::TABLE, $event->objecttable);
            $this->assertSame((int)$client->get('id'), (int)$event->objectid);
            $this->assertSame('Campus Norte', $event->other['name']);
            $this->assertSame(get_string('event_' . self::short($class), 'local_tresipuntmarket'), $event::get_name());
            $this->assertStringContainsString("client site with id '{$client->get('id')}'", $event->get_description());
            $this->assertStringContainsString('/local/tresipuntmarket/panel/origin_client.php', $event->get_url()->out(false));
            $data = json_encode($event->get_data());
            $this->assertStringNotContainsString(md5('phpunit-fake-token-events'), $data);
            $this->assertStringNotContainsString('tokenhint', $data);
            $this->assertNull($event->get_record_snapshot(client::TABLE, (int)$client->get('id'))->tokenhint);
        }
    }

    /**
     * The events of a course of the offer, in its context, with its publication as object.
     *
     * @return void
     */
    public function test_course_events(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $sink = $this->redirectEvents();

        course_prepared::create_from_course((int)$course->id, 15, ['actions' => ['publish', 'duration']])->trigger();
        course_offered::create_from_course((int)$course->id, 15)->trigger();
        course_withdrawn::create_from_course((int)$course->id, 0)->trigger();

        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(3, $events);
        foreach ($events as $event) {
            $this->assertSame((int)\context_course::instance($course->id)->id, (int)$event->contextid);
            $this->assertSame((int)$course->id, (int)$event->courseid);
            $this->assertSame('enrol', $event->objecttable);
            $url = '/local/tresipuntmarket/origin_course.php?id=' . $course->id;
            $this->assertStringContainsString($url, $event->get_url()->out(false));
            $this->assertNotEmpty($event::get_name());
        }
        $this->assertSame(['actions' => ['publish', 'duration']], $events[0]->other);
        $this->assertSame(0, (int)$events[2]->objectid);
    }

    /**
     * The events of the site: each step and how it ended.
     *
     * @return void
     */
    public function test_site_events(): void {
        $this->resetAfterTest();
        $steps = [
            (new setup_step('rest', false, true, false))->with_result(setup_step::STATUS_DONE),
            (new setup_step('role', true, false, false))->with_result(setup_step::STATUS_ALREADY),
            (new setup_step('category', false, false, false))->with_result(setup_step::STATUS_FAILED, 'No category'),
        ];
        $sink = $this->redirectEvents();

        site_prepared::create_from_result(new setup_result($steps, true))->trigger();
        site_repaired::create_from_result(new setup_result($steps, false))->trigger();

        $events = $sink->get_events();
        $sink->close();
        $expected = ['rest' => 'done', 'role' => 'already', 'category' => 'failed'];
        foreach ($events as $event) {
            $this->assertSame(['steps' => $expected], $event->other);
            $this->assertSame((int)\context_system::instance()->id, (int)$event->contextid);
            $this->assertStringContainsString('as a catalogue provider', $event->get_description());
        }
        $this->assertSame(get_string('event_site_prepared', 'local_tresipuntmarket'), site_prepared::get_name());
        $this->assertSame(get_string('event_site_repaired', 'local_tresipuntmarket'), site_repaired::get_name());
    }

    /**
     * The audit lists the events of the provider, says what each one did, and filters by client.
     *
     * @return void
     */
    public function test_audit(): void {
        $this->resetAfterTest();
        $options = audit_log::get_event_options();
        $classes = array_merge(array_keys(self::CLIENT_EVENTS), [
            course_prepared::class,
            course_offered::class,
            course_withdrawn::class,
            site_prepared::class,
            site_repaired::class,
        ]);
        foreach ($classes as $class) {
            $this->assertArrayHasKey('\\' . $class, $options);
        }

        $detail = static fn(string $class, array $other): string => audit_log::format_detail(
            '\\' . $class,
            (object)['other' => json_encode($other), 'courseid' => 0, 'id' => 0, 'objectid' => 0]
        );
        $this->assertSame(
            get_string('origin_audit_steps', 'local_tresipuntmarket', (object)['done' => 1, 'already' => 1, 'failed' => 1]),
            $detail(site_repaired::class, ['steps' => ['rest' => 'done', 'role' => 'already', 'category' => 'failed']])
        );
        $this->assertSame(
            get_string('origin_audit_grace', 'local_tresipuntmarket', 7),
            $detail(client_token_renewed::class, ['name' => 'A', 'gracedays' => 7])
        );
        $this->assertSame(
            get_string('origin_audit_grace_none', 'local_tresipuntmarket'),
            $detail(client_token_renewed::class, ['name' => 'A', 'gracedays' => 0])
        );
        $this->assertSame(
            get_string('origin_audit_scope_selection', 'local_tresipuntmarket', 3),
            $detail(client_scope_updated::class, ['name' => 'A', 'scope' => 'selection', 'rules' => 3])
        );
        $this->assertSame(
            get_string('origin_prepare_publish', 'local_tresipuntmarket') . ' · ' .
                get_string('origin_prepare_duration', 'local_tresipuntmarket'),
            $detail(course_prepared::class, ['actions' => ['publish', 'duration', 'unknown']])
        );

        [$sql, $params] = audit_log::get_filter_sql(['clientid' => 12], 'l');
        $this->assertStringContainsString('l.objecttable', $sql);
        $this->assertContains(client::TABLE, $params);
        $this->assertContains(12, $params);
        $this->assertSame(['', []], audit_log::get_filter_sql(['clientid' => 0], 'l'));
    }
}
