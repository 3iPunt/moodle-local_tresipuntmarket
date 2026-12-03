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

/**
 * Cache.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    // Full catalogue of a connector that does not paginate, keyed by catalogue ("catalog_<id>"). How long it is kept is
    // the setting cachettl, checked against the time stored with it (provider_cache), not a fixed ttl here.
    'provider_search' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        // The search, the filters and the usage of a page read the same catalogue several times per request.
        'staticacceleration' => true,
        'staticaccelerationsize' => 4,
    ],
];
