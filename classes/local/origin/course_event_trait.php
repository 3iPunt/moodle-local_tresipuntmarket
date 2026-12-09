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
use moodle_url;

/**
 * What the events of a course of the offer (course_prepared, course_offered, course_withdrawn) share.
 *
 * They are logged in the context of the course, with its LTI enrolment instance (the publication) as object: 0 when
 * the course is not published.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait course_event_trait {
    /**
     * Create the event of a course.
     *
     * @param int $courseid Course
     * @param int $instanceid Its LTI enrolment instance, 0 if it has none
     * @param array $other Extra "other" data
     * @return self
     */
    public static function create_from_course(int $courseid, int $instanceid, array $other = []): self {
        return self::create([
            'context' => context_course::instance($courseid),
            'courseid' => $courseid,
            'objectid' => $instanceid,
            'other' => $other,
        ]);
    }

    /**
     * Event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'enrol';
    }

    /**
     * Check the event data.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if ($this->contextlevel != CONTEXT_COURSE) {
            throw new \coding_exception('Context level must be CONTEXT_COURSE.');
        }
        if (!isset($this->objectid)) {
            throw new \coding_exception('The enrolment instance must be set in objectid, 0 if there is none.');
        }
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        $class = static::class;
        return get_string('event_' . substr($class, strrpos($class, '\\') + 1), 'local_tresipuntmarket');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' " . static::DESCRIPTION . " the course with id '{$this->courseid}' " .
            'in the catalogue of this site.';
    }

    /**
     * Page "Offer in the catalogue" of the course.
     *
     * @return moodle_url
     */
    public function get_url() {
        return new moodle_url('/local/tresipuntmarket/origin_course.php', ['id' => $this->courseid]);
    }

    /**
     * The enrolment instance, as the events of enrolment instances of the core map it.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'enrol', 'restore' => 'enrol'];
    }

    /**
     * Nothing in "other" is mapped on restore.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
