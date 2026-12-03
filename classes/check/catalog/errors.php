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
 * Check: errors of a catalogue in the last 24 hours.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class errors extends base {
    /** @var int[]|null Errors of the last 24 hours per catalogue, shared by the checks of every catalogue. */
    private static ?array $counts = null;

    /**
     * Link to the error log, filtered by the catalogue.
     *
     * @return action_link|null
     */
    public function get_action_link(): ?action_link {
        return new action_link(
            new moodle_url(
                '/local/tresipuntmarket/panel/index.php',
                ['tab' => 'errors', 'catalogid' => $this->catalog->get('id')]
            ),
            get_string('panel_fix_errors', 'local_tresipuntmarket')
        );
    }

    /**
     * Works out the result.
     *
     * @return result
     */
    protected function compute_result(): result {
        $count = $this->get_count();
        if (!$count) {
            return new result(result::OK, get_string('check_errors_none', 'local_tresipuntmarket'));
        }
        return new result(result::WARNING, get_string('check_errors_some', 'local_tresipuntmarket', $count), $this->get_help());
    }

    /**
     * Title of the check when it has a problem.
     *
     * @return string
     */
    public function get_problem_title(): string {
        $count = $this->get_count();
        return $count === 1 ? get_string('check_errors_problem_one', 'local_tresipuntmarket') :
            get_string('check_errors_problem', 'local_tresipuntmarket', $count);
    }

    /**
     * Under the title, which already says how many: when the last one happened and what it was.
     *
     * @return string HTML
     */
    public function get_problem_summary(): string {
        global $DB;
        $records = $DB->get_records(
            'local_tresipuntmarket_errorlog',
            ['catalogid' => (int)$this->catalog->get('id')],
            'timecreated DESC, id DESC',
            'id, message, timecreated',
            0,
            1
        );
        $last = reset($records);
        if (!$last) {
            return parent::get_problem_summary();
        }
        return s(get_string('check_errors_last', 'local_tresipuntmarket', (object)[
            'time' => userdate($last->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
            'message' => shorten_text((string)$last->message, 160),
        ]));
    }

    /**
     * Errors of the catalogue in the last 24 hours, counted once per request for every catalogue.
     *
     * @return int
     */
    private function get_count(): int {
        if (self::$counts === null || (defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            self::$counts = catalog_source::count_errors_by_catalog(time() - DAYSECS);
        }
        return (int)(self::$counts[(int)$this->catalog->get('id')] ?? 0);
    }

    /**
     * Help to fix the check.
     *
     * @return string
     */
    public function get_help(): string {
        return get_string('check_errors_help', 'local_tresipuntmarket');
    }
}
