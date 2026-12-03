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

namespace local_tresipuntmarket\search;

/**
 * Durations a search asks for: longer than a minimum and up to a maximum, in seconds.
 *
 * The minimum is left out and the maximum is kept, as the bars of duration_histogram count them: a course of exactly
 * 1 h is "up to 1 h" and not "over 1 h", so the number the filter shows before it is applied is the number of courses
 * the search finds. A course without a duration matches no range.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class duration_range {
    /** @var int|null Courses must last longer than this, in seconds. */
    private ?int $min;

    /** @var int|null Courses must last this or less, in seconds. */
    private ?int $max;

    /**
     * Constructor.
     *
     * @param int|null $min Seconds a course must exceed, or null
     * @param int|null $max Seconds a course may last at most, or null
     */
    private function __construct(?int $min, ?int $max) {
        $this->min = $min;
        $this->max = $max;
    }

    /**
     * A range from the values of a request: 0, negative or empty means no bound on that side.
     *
     * @param int|null $min Seconds a course must exceed
     * @param int|null $max Seconds a course may last at most
     * @return self|null Null when there is no bound at all: no filter
     */
    public static function create(?int $min, ?int $max): ?self {
        $min = $min !== null && $min > 0 ? $min : null;
        $max = $max !== null && $max > 0 ? $max : null;
        if ($min === null && $max === null) {
            return null;
        }
        return new self($min, $max);
    }

    /**
     * Seconds a course must exceed.
     *
     * @return int|null
     */
    public function get_min(): ?int {
        return $this->min;
    }

    /**
     * Seconds a course may last at most.
     *
     * @return int|null
     */
    public function get_max(): ?int {
        return $this->max;
    }

    /**
     * Whether a course of this duration is in the range.
     *
     * @param int|null $seconds Duration of the course, null or 0 if unknown
     * @return bool
     */
    public function matches(?int $seconds): bool {
        if ($seconds === null || $seconds <= 0) {
            return false;
        }
        if ($this->min !== null && $seconds <= $this->min) {
            return false;
        }
        return $this->max === null || $seconds <= $this->max;
    }
}
