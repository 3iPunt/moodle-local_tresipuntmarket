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

use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_event_trait;

/**
 * Event triggered when a catalogue is tested (its connection).
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string provider: connector of the catalogue.
 *      - string name: name of the catalogue.
 *      - int success: 1 if the connection works.
 *      - int errorlogid: error log row of a failed test, 0 if none.
 * }
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog_connection_tested extends \core\event\base {
    use catalog_event_trait;

    /**
     * Event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = catalog::TABLE;
    }

    /**
     * Create the event for the connection test of a catalogue.
     *
     * @param catalog $catalog Tested catalogue
     * @param \local_tresipuntmarket\local\connection_result $result Result of the test
     * @param int $errorlogid Error log row of a failed test, 0 if none
     * @return self
     */
    public static function create_from_result(
        catalog $catalog,
        \local_tresipuntmarket\local\connection_result $result,
        int $errorlogid = 0
    ): self {
        $details = $result->get_details();
        return self::create(self::get_catalog_event_data($catalog, [
            'success' => $result->is_ok() ? 1 : 0,
            'errorlogid' => $errorlogid,
            'elapsedms' => (int)($details['elapsedms'] ?? 0),
        ]));
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_catalog_connection_tested', 'local_tresipuntmarket');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        $result = empty($this->other['success']) ? 'failed' : 'worked';
        return "The user with id '{$this->userid}' tested the connection of the catalogue with id " .
            "'{$this->objectid}': it {$result}.";
    }
}
