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

use context_course;
use stdClass;

/**
 * Event triggered when a course is created from a catalogue.
 *
 * It is triggered after the deployment is committed, so observers see the course, its activities and the usage row.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int catalogid: catalogue the content comes from.
 *      - string contentid: content id in the connector.
 *      - int cmid: main LTI activity of the course.
 * }
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_imported extends \core\event\base {
    /** @var string Table of the usage rows. */
    private const TABLE = 'local_tresipuntmarket_import';

    /**
     * Event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = self::TABLE;
    }

    /**
     * Create the event from the usage row of the deployment.
     *
     * @param stdClass $import Row of local_tresipuntmarket_import
     * @return self
     */
    public static function create_from_import(stdClass $import): self {
        $event = self::create([
            'context' => context_course::instance((int)$import->courseid),
            'objectid' => (int)$import->id,
            'courseid' => (int)$import->courseid,
            'other' => [
                'catalogid' => (int)$import->catalogid,
                'contentid' => (string)$import->contentid,
                'cmid' => (int)$import->cmid,
            ],
        ]);
        $event->add_record_snapshot(self::TABLE, $import);
        return $event;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_course_imported', 'local_tresipuntmarket');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' created the course with id '{$this->courseid}' from the content " .
            "'{$this->other['contentid']}' of the catalogue with id '{$this->other['catalogid']}'.";
    }

    /**
     * The created course.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/course/view.php', ['id' => $this->courseid]);
    }

    /**
     * Check the event data.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        foreach (['catalogid', 'contentid'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
    }

    /**
     * The usage row is not mapped on restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => self::TABLE, 'restore' => self::NOT_MAPPED];
    }

    /**
     * Mapping of "other" on restore: the activity is mapped, the catalogue and the content are not.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return [
            'catalogid' => self::NOT_MAPPED,
            'contentid' => self::NOT_MAPPED,
            'cmid' => ['db' => 'course_modules', 'restore' => 'course_module'],
        ];
    }
}
