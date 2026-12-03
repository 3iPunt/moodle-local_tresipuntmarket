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

namespace local_tresipuntmarket\check\catalog;

use action_link;
use core\check\result;
use local_tresipuntmarket\check\base;
use local_tresipuntmarket\output\panel\catalog_source;
use moodle_url;

/**
 * Check: the last connection test of a catalogue went well.
 *
 * It reads the result saved by the last test; it does not call the provider, so the system status report
 * stays fast. "Check now" in the Health tab tests every catalogue again.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection extends base {
    /**
     * Link to the form of the catalogue, where the connection is changed and tested.
     *
     * @return action_link|null
     */
    public function get_action_link(): ?action_link {
        $tested = (int)$this->catalog->get('timelasttest') > 0;
        return new action_link(
            new moodle_url('/local/tresipuntmarket/panel/catalog.php', ['id' => $this->catalog->get('id')]),
            get_string($tested ? 'panel_fix' : 'panel_fix_test', 'local_tresipuntmarket')
        );
    }

    /**
     * Works out the result.
     *
     * @return result
     */
    protected function compute_result(): result {
        $time = (int)$this->catalog->get('timelasttest');
        if (!$time) {
            return new result(result::UNKNOWN, get_string('check_connection_never', 'local_tresipuntmarket'), $this->get_help());
        }
        $when = userdate($time, get_string('strftimedatetimeshort', 'core_langconfig'));
        if ($this->catalog->get('lasttestok')) {
            return new result(result::OK, get_string('check_connection_ok', 'local_tresipuntmarket', $when));
        }
        $error = catalog_source::get_last_error((int)$this->catalog->get('id'), 'connection');
        $a = (object)['when' => $when, 'message' => $error ? s($error->message) : ''];
        return new result(result::ERROR, get_string('check_connection_failed', 'local_tresipuntmarket', $a), $this->get_help());
    }

    /**
     * Title of the check when it has a problem.
     *
     * @return string
     */
    public function get_problem_title(): string {
        return get_string((int)$this->catalog->get('timelasttest') ? 'check_connection_problem' :
            'check_connection_problem_never', 'local_tresipuntmarket');
    }

    /**
     * Help to fix the check.
     *
     * @return string
     */
    public function get_help(): string {
        return get_string('check_connection_help', 'local_tresipuntmarket');
    }
}
