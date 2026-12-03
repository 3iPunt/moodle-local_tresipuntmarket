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
 * Event triggered when a catalogue is deleted.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string provider: connector of the catalogue.
 *      - string name: name of the catalogue.
 * }
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog_deleted extends \core\event\base {
    use catalog_event_trait;

    /**
     * Event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = catalog::TABLE;
    }

    /**
     * Create the event for a catalogue, before it is deleted.
     *
     * @param catalog $catalog Catalogue
     * @return self
     */
    public static function create_from_catalog(catalog $catalog): self {
        $event = self::create(self::get_catalog_event_data($catalog));
        $event->add_catalog_snapshot($catalog);
        return $event;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_catalog_deleted', 'local_tresipuntmarket');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' deleted the catalogue with id '{$this->objectid}' " .
            "of the connector '{$this->other['provider']}'.";
    }

    /**
     * The catalogue no longer exists: link to the list of the panel.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'catalogs']);
    }
}
