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

namespace local_tresipuntmarket\local;

/**
 * Durations as the language of the user writes them: "45 min", "1 h 20 min", "6 h".
 *
 * The card and the duration filter say them the same way; the filter builds its texts in the browser with the same
 * strings (amd/src/duration_filter.js).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class durations {
    /**
     * A duration rounded to the minute, never below one minute.
     *
     * @param int $seconds Duration in seconds
     * @return string
     */
    public static function format(int $seconds): string {
        $minutes = max(1, (int)round($seconds / MINSECS));
        $hours = intdiv($minutes, 60);
        $minutes %= 60;

        if ($hours === 0) {
            return get_string('duration_minutes', 'local_tresipuntmarket', $minutes);
        }
        if ($minutes === 0) {
            return get_string('duration_hours', 'local_tresipuntmarket', $hours);
        }
        return get_string('duration_hoursminutes', 'local_tresipuntmarket', (object)['hours' => $hours, 'minutes' => $minutes]);
    }
}
