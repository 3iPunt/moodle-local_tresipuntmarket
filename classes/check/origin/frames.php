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

namespace local_tresipuntmarket\check\origin;

use core\check\result;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use moodle_url;

/**
 * Check: frame embedding, for the client sites that open the courses inside their pages.
 *
 * Without it, enrol_lti answers a launch in a frame with a link to open the course in a new window. It is a warning,
 * not an error, and only with active clients: this site cannot know which client opens embedded, because that is
 * chosen in the catalogue of each client (doubt 4 of the plan), so no client is named.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class frames extends origin_check {
    /**
     * Frame embedding off: a warning with active clients, information without them.
     *
     * @return array[]
     */
    protected function find_issues(): array {
        global $CFG;
        if (!empty($CFG->allowframembedding)) {
            return [];
        }
        $component = 'local_tresipuntmarket';
        $active = self::has_clients_table() ? client_manager::count_by_state()[client::STATE_ACTIVE] : 0;
        if (!$active) {
            return [self::issue(result::INFO, get_string('check_origin_frames_noclients', $component))];
        }
        $url = self::can_configure() ?
            new moodle_url('/admin/settings.php', ['section' => 'httpsecurity'], 'admin-allowframembedding') : null;
        $message = get_string('check_origin_frames_warning', $component, $active);
        if (!$url) {
            $message .= ' ' . get_string('check_origin_noconfig', $component);
        }
        return [self::issue(result::WARNING, $message, $url, $url ? get_string('panel_fix_enable', $component) : '')];
    }

    /**
     * Summary with frame embedding on.
     *
     * @return string
     */
    protected function get_ok_summary(): string {
        global $CFG;
        return !empty($CFG->allowframembedding) ? get_string('check_origin_frames_ok', 'local_tresipuntmarket') : '';
    }
}
