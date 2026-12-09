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

use local_tresipuntmarket\local\origin\client_event_trait;

/**
 * Event triggered when what a client site sees changes.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string name: name of the client.
 *      - string scope: all or selection.
 *      - int rules: number of rules of the selection.
 * }
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client_scope_updated extends \core\event\base {
    use client_event_trait;

    /** @var string Create, read, update or delete. */
    protected const CRUD = 'u';

    /** @var string What the user did to the client, for the description. */
    protected const DESCRIPTION = 'changed the courses offered to';
}
