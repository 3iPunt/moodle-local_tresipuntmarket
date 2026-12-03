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

namespace local_tresipuntmarket\check\general;

use action_link;
use core\check\result;
use core\task\manager;
use local_tresipuntmarket\check\base;
use local_tresipuntmarket\local\log\error_logger;
use moodle_url;

/**
 * Check: the scheduled task that removes old errors from the log is enabled.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends base {
    /** @var string Class of the cleanup task. */
    private const TASK = 'local_tresipuntmarket\task\cleanup_errorlog';

    /**
     * Link to the schedule of the task, to enable it.
     *
     * @return action_link|null
     */
    public function get_action_link(): ?action_link {
        return new action_link(
            new moodle_url('/admin/tool/task/scheduledtasks.php', ['action' => 'edit', 'task' => self::TASK]),
            get_string('panel_fix_enable', 'local_tresipuntmarket')
        );
    }

    /**
     * Works out the result.
     *
     * @return result
     */
    protected function compute_result(): result {
        $task = class_exists('\\' . self::TASK) ? manager::get_scheduled_task('\\' . self::TASK) : null;
        if (!$task) {
            return new result(result::NA, get_string('check_cleanup_missing', 'local_tresipuntmarket'));
        }
        $days = error_logger::get_retention_days();
        if ($task->get_disabled()) {
            return new result(result::WARNING, get_string('check_cleanup_disabled', 'local_tresipuntmarket'), $this->get_help());
        }
        return new result(result::OK, get_string('check_cleanup_ok', 'local_tresipuntmarket', $days));
    }

    /**
     * Title of the check when it has a problem.
     *
     * @return string
     */
    public function get_problem_title(): string {
        return get_string('check_cleanup_problem', 'local_tresipuntmarket');
    }

    /**
     * Help to fix the check.
     *
     * @return string
     */
    public function get_help(): string {
        return get_string('check_cleanup_help', 'local_tresipuntmarket');
    }
}
