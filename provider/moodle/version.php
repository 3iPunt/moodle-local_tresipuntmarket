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
 * Plugin version and other meta-data are defined here.
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'tresipuntmarket_moodle';  // Full component name.
$plugin->version   = 2026120200;                // Plugin version (YYYYMMDDXX).
$plugin->requires  = 2024100705;                // Requires this Moodle version (4.5).
$plugin->supported = [405, 503];                // Supported Moodle branches, the same as Tresipunt Market.
$plugin->maturity  = MATURITY_STABLE;           // Development maturity.
$plugin->release   = '2.0.0';                   // Travels with Tresipunt Market: same release.
$plugin->dependencies = [
    'local_tresipuntmarket' => 2026120202, // Host 2.0.0: catalogues, LTI parameters, import types and the duration range.
];
