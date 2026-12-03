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
 * Bars of the duration filter: how the courses of a search spread from the shortest to the longest.
 *
 * The connector only says how many courses last each number of seconds, for the search without its duration (the
 * other filters apply), so the bars do not change while the duration is chosen. The host cuts that span into up to
 * BINS bars of whole minutes, the same for every connector, and the thumbs of the filter stop at their edges: the
 * browser adds up the bars between the thumbs and that is what the search finds (duration_range).
 *
 * A bar holds the courses longer than its start and up to its end; the first one also holds its start.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class duration_histogram {
    /** @var int Most bars: enough to see the groups of a catalogue, few enough to pick one with a finger. */
    public const BINS = 20;

    /** @var int Shortest span worth filtering, in seconds: below it the courses last about the same. */
    public const MIN_SPAN = 5 * MINSECS;

    /** @var bool Whether the connector can filter by duration. */
    private bool $supported = false;

    /** @var int Courses with a duration. */
    private int $total = 0;

    /** @var int Courses without a duration: they are left out when a duration is chosen. */
    private int $unknown = 0;

    /** @var array[] Bars: from, to (seconds) and count. */
    private array $bins = [];

    /** @var duration_range|null Duration chosen, if any. */
    private ?duration_range $selected;

    /**
     * Constructor.
     *
     * @param duration_range|null $selected Duration chosen, if any
     */
    private function __construct(?duration_range $selected) {
        $this->selected = $selected;
    }

    /**
     * Bars from the courses a connector found.
     *
     * @param array|null $counts Number of courses keyed by their duration in seconds, 0 for the ones without it; null
     *                           if the connector cannot filter by duration. Other values (labels of an older contract)
     *                           are ignored.
     * @param duration_range|null $selected Duration chosen, if any
     * @return self
     */
    public static function from_counts(?array $counts, ?duration_range $selected = null): self {
        $histogram = new self($selected);
        if ($counts === null) {
            return $histogram;
        }
        $histogram->supported = true;

        $known = [];
        foreach ($counts as $seconds => $count) {
            if (!is_numeric($seconds) || !is_numeric($count) || (int)$count <= 0) {
                continue;
            }
            if ((int)$seconds <= 0) {
                $histogram->unknown += (int)$count;
                continue;
            }
            $known[(int)$seconds] = ($known[(int)$seconds] ?? 0) + (int)$count;
            $histogram->total += (int)$count;
        }
        if (!$known) {
            return $histogram;
        }

        // Whole minutes at both ends, so every edge reads exactly ("23 min", never "22 min 40 s").
        $low = intdiv(min(array_keys($known)), MINSECS) * MINSECS;
        $high = (int)ceil(max(array_keys($known)) / MINSECS) * MINSECS;
        $span = $high - $low;
        if ($span < self::MIN_SPAN) {
            return $histogram;
        }

        $step = max(MINSECS, (int)ceil($span / self::BINS / MINSECS) * MINSECS);
        $count = (int)ceil($span / $step);
        for ($i = 0; $i < $count; $i++) {
            $histogram->bins[] = ['from' => $low + $i * $step, 'to' => min($high, $low + ($i + 1) * $step), 'count' => 0];
        }
        foreach ($known as $seconds => $courses) {
            $index = min($count - 1, max(0, (int)ceil(($seconds - $low) / $step) - 1));
            $histogram->bins[$index]['count'] += $courses;
        }

        return $histogram;
    }

    /**
     * Whether the connector can filter by duration.
     *
     * @return bool
     */
    public function is_supported(): bool {
        return $this->supported;
    }

    /**
     * Whether the page shows the filter: when the courses spread enough to choose, or a duration is chosen (to remove
     * it).
     *
     * @return bool
     */
    public function is_shown(): bool {
        return $this->supported && ($this->bins || $this->selected !== null);
    }

    /**
     * Bars, from the shortest courses to the longest.
     *
     * @return array[] from, to (seconds) and count
     */
    public function get_bins(): array {
        return $this->bins;
    }

    /**
     * Courses with a duration.
     *
     * @return int
     */
    public function get_total(): int {
        return $this->total;
    }

    /**
     * Courses without a duration.
     *
     * @return int
     */
    public function get_unknown(): int {
        return $this->unknown;
    }

    /**
     * Plain array for the web service and the templates.
     *
     * @return array
     */
    public function to_array(): array {
        return [
            'supported' => $this->supported,
            'show' => $this->is_shown(),
            'total' => $this->total,
            'unknown' => $this->unknown,
            'bins' => $this->bins,
        ];
    }
}
