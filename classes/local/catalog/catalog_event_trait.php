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

namespace local_tresipuntmarket\local\catalog;

use context_system;
use moodle_url;

/**
 * What the catalogue events (classes/event) (created, updated, deleted, connection tested) share.
 *
 * They are logged in the system context with the catalogue as object. "other" keeps the connector and the name, so
 * the audit can tell what it was after the catalogue is deleted. The snapshot never carries the secrets.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait catalog_event_trait {
    /**
     * Event data of a catalogue.
     *
     * @param catalog $catalog Catalogue
     * @param array $other Extra "other" data
     * @return array Data for create()
     */
    protected static function get_catalog_event_data(catalog $catalog, array $other = []): array {
        return [
            'context' => context_system::instance(),
            'objectid' => (int)$catalog->get('id'),
            'other' => [
                'provider' => (string)$catalog->get('provider'),
                'name' => (string)$catalog->get('name'),
            ] + $other,
        ];
    }

    /**
     * Add the catalogue record, without its secrets, for the observers of this request.
     *
     * @param catalog $catalog Catalogue
     * @return void
     */
    protected function add_catalog_snapshot(catalog $catalog): void {
        $record = $catalog->to_record();
        $record->secrets = null;
        $this->add_record_snapshot(catalog::TABLE, $record);
    }

    /**
     * Check the event data.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->objectid)) {
            throw new \coding_exception('The catalogue id must be set in objectid.');
        }
        if (!isset($this->other['provider'])) {
            throw new \coding_exception('The connector must be set in other[provider].');
        }
    }

    /**
     * Panel page of the catalogue.
     *
     * @return moodle_url
     */
    public function get_url() {
        return new moodle_url('/local/tresipuntmarket/panel/catalog.php', ['id' => $this->objectid]);
    }

    /**
     * The catalogue id is not mapped on restore: catalogues are site configuration.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => catalog::TABLE, 'restore' => \core\event\base::NOT_MAPPED];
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
