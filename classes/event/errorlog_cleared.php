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

/**
 * Event: an administrator emptied the error log from the panel, all of it or the errors its filters showed.
 *
 * Other data: "count" (rows deleted) and "filtered" (whether filters were applied). The audit lists it, so who emptied
 * the log stays in the site log.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class errorlog_cleared extends \core\event\base {
    /**
     * Event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Create the event.
     *
     * @param int $count Rows deleted
     * @param bool $filtered Whether filters were applied
     * @return self
     */
    public static function create_from_count(int $count, bool $filtered): self {
        return self::create([
            'context' => \context_system::instance(),
            'other' => ['count' => $count, 'filtered' => $filtered],
        ]);
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_errorlog_cleared', 'local_tresipuntmarket');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        $filtered = !empty($this->other['filtered']) ? ' shown by the filters' : '';
        return "The user with id '{$this->userid}' deleted {$this->other['count']} rows{$filtered} of the error log " .
            "of tresipuntmarket.";
    }

    /**
     * Validate the data.
     *
     * @return void
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['count'])) {
            throw new \coding_exception('The \'count\' value must be set in other.');
        }
    }

    /**
     * Mapping of "other" for backup and restore: nothing refers to other records.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
