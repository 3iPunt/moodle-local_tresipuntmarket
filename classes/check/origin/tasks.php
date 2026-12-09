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
use core\task\manager as task_manager;
use moodle_url;

/**
 * Check: the scheduled tasks of enrol_lti that send the grades to the client sites and sync their members (LTI
 * Advantage) are on, when they last ran, and, in Provider › Health, the cron (\tool_task\check\cronrunning).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tasks extends origin_check {
    /** @var string[] Tasks of enrol_lti for LTI 1.3, keyed by what they do. */
    public const TASKS = [
        'grades' => '\enrol_lti\local\ltiadvantage\task\sync_grades',
        'members' => '\enrol_lti\local\ltiadvantage\task\sync_members',
    ];

    /** @var bool Whether the cron is checked too: not in Reports › System status, which has its own check. */
    private bool $withcron;

    /**
     * Constructor.
     *
     * @param bool $withcron Check the cron too
     */
    public function __construct(bool $withcron = true) {
        parent::__construct();
        $this->withcron = $withcron;
    }

    /**
     * Tasks disabled, and the cron if it does not run as it should.
     *
     * @return array[]
     */
    protected function find_issues(): array {
        $component = 'local_tresipuntmarket';
        $issues = [];
        $url = self::can_configure() ? new moodle_url('/admin/tool/task/scheduledtasks.php') : null;
        $label = $url ? get_string('check_origin_fix_tasks', $component) : '';
        foreach (self::TASKS as $classname) {
            $task = task_manager::get_scheduled_task($classname);
            if ($task && $task->get_disabled()) {
                $issues[] = self::issue(
                    result::WARNING,
                    get_string('check_origin_tasks_disabled', $component, $task->get_name()),
                    $url,
                    $label
                );
            }
        }
        if ($this->withcron && class_exists('\tool_task\check\cronrunning')) {
            $cron = (new \tool_task\check\cronrunning())->get_result();
            $status = $cron->get_status();
            if ($status !== result::OK) {
                // Critical (a day without cron) is an error for the health of the provider.
                $issues[] = self::issue(
                    $status === result::CRITICAL ? result::ERROR : $status,
                    get_string('check_origin_tasks_cron', $component, (string)$cron->get_summary()),
                    $url ? new moodle_url('/admin/tool/task/scheduledtasks.php') : null,
                    $label
                );
            }
        }
        return $issues;
    }

    /**
     * Summary with the tasks on: when each one ran last.
     *
     * @return string
     */
    protected function get_ok_summary(): string {
        $component = 'local_tresipuntmarket';
        $lastrun = [];
        foreach (self::TASKS as $key => $classname) {
            $task = task_manager::get_scheduled_task($classname);
            $time = $task ? (int)$task->get_last_run_time() : 0;
            $lastrun[$key] = $time ? userdate($time, get_string('strftimedatetimeshort', 'core_langconfig')) :
                get_string('never');
        }
        return get_string('check_origin_tasks_ok', $component, (object)$lastrun);
    }
}
