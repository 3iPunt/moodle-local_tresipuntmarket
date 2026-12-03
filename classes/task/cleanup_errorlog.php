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

namespace local_tresipuntmarket\task;

use local_tresipuntmarket\local\log\error_logger;

/**
 * Delete the error log rows older than the retention ("errorretention" days: 90 by default, 365 at most).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_errorlog extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_cleanup_errorlog', 'local_tresipuntmarket');
    }

    /**
     * Delete the old rows.
     *
     * @return void
     */
    public function execute() {
        $days = error_logger::get_retention_days();
        $deleted = error_logger::cleanup($days);
        mtrace("Deleted {$deleted} error log rows older than {$days} days.");
    }
}
