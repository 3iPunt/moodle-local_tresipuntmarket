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

use context;

/**
 * Event triggered when creating a course from a catalogue fails.
 *
 * Nothing of the course is kept (the deployment is rolled back); the reason is in the error log row.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int catalogid: catalogue the content comes from.
 *      - string contentid: content id in the connector.
 *      - int categoryid: destination course category.
 *      - string errortype: type of the error log row (deploy, lti...).
 *      - int errorlogid: error log row, 0 if it could not be written.
 * }
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_failed extends \core\event\base {
    /**
     * Event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Create the event for a failed deployment.
     *
     * @param context $context Context of the destination category (the system if it is not known)
     * @param int $catalogid Catalogue id
     * @param string $contentid Content id in the connector
     * @param int $categoryid Destination category id
     * @param string $errortype Type of the error log row
     * @param int $errorlogid Error log row, 0 if none
     * @return self
     */
    public static function create_from_failure(
        context $context,
        int $catalogid,
        string $contentid,
        int $categoryid,
        string $errortype,
        int $errorlogid
    ): self {
        return self::create([
            'context' => $context,
            'other' => [
                'catalogid' => $catalogid,
                'contentid' => $contentid,
                'categoryid' => $categoryid,
                'errortype' => $errortype,
                'errorlogid' => $errorlogid,
            ],
        ]);
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_import_failed', 'local_tresipuntmarket');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' could not create a course from the content " .
            "'{$this->other['contentid']}' of the catalogue with id '{$this->other['catalogid']}' " .
            "({$this->other['errortype']} error).";
    }

    /**
     * Error log of the panel.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'errors']);
    }

    /**
     * Check the event data.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        foreach (['catalogid', 'contentid', 'errortype'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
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
