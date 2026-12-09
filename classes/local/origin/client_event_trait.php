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

use context_system;
use moodle_url;

/**
 * What the events of a client site (classes/event/client_*) share.
 *
 * They are logged in the system context with the client as object, and "other" keeps its name, so the audit can tell
 * which client it was after it is deleted. None carries the token nor its last characters.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait client_event_trait {
    /**
     * Create the event of a client.
     *
     * @param client $client Client
     * @param array $other Extra "other" data
     * @return self
     */
    public static function create_from_client(client $client, array $other = []): self {
        $event = self::create([
            'context' => context_system::instance(),
            'objectid' => (int)$client->get('id'),
            'other' => ['name' => (string)$client->get('name')] + $other,
        ]);
        $record = $client->to_record();
        $record->tokenhint = null;
        $event->add_record_snapshot(client::TABLE, $record);
        return $event;
    }

    /**
     * Event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = client::TABLE;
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
            throw new \coding_exception('The client id must be set in objectid.');
        }
        if (!isset($this->other['name'])) {
            throw new \coding_exception('The name of the client must be set in other[name].');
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
        return "The user with id '{$this->userid}' " . static::DESCRIPTION . " the client site with id '{$this->objectid}'.";
    }

    /**
     * Page of the client in the provider.
     *
     * @return moodle_url
     */
    public function get_url() {
        return new moodle_url('/local/tresipuntmarket/panel/origin_client.php', ['id' => $this->objectid]);
    }

    /**
     * The client is not mapped on restore: clients are site configuration.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => client::TABLE, 'restore' => \core\event\base::NOT_MAPPED];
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
