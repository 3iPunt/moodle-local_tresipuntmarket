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

namespace tresipuntmarket_moodle\tests;

use tresipuntmarket_moodle\moodle;
use tresipuntmarket_moodle\requests\client;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fake_client.php');

/**
 * Moodle connector that calls the fake client.
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class testable_moodle extends moodle {
    /** @var fake_client|null Client of this instance. */
    private ?fake_client $fakeclient = null;

    /**
     * The fake client, with the connection of the catalogue.
     *
     * @return client
     */
    protected function get_client(): client {
        if ($this->fakeclient === null) {
            $this->fakeclient = new fake_client(
                (string)$this->catalog->get_config_value('url', ''),
                (string)$this->catalog->get_secret('token'),
                (int)$this->catalog->get_config_value('timeout', client::DEFAULT_TIMEOUT)
            );
        }
        return $this->fakeclient;
    }
}
