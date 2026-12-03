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
 * Search Filter class.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_filter {
    /**
     * Highest page a search asks for.
     *
     * Far beyond any real catalogue, and low enough for the offset of the page (page * perpage) to stay an integer:
     * PHP_INT_MAX made the local pagination fail with a TypeError.
     *
     * @var int
     */
    public const MAX_PAGE = 10000;

    /** @var string */
    protected string $q;
    /** @var duration_range|null Durations asked for, if any. */
    protected ?duration_range $duration = null;
    /** @var string|null */
    protected ?string $language = null;
    /** @var string|null */
    protected ?string $category = null;
    /** @var int */
    protected int $page;
    /** @var int */
    protected int $perpage;

    /**
     * Constructor.
     *
     * @param string $q
     * @param string|null $language
     * @param duration_range|null $duration Durations asked for, if any
     * @param string|null $category
     * @param int $page Page, from 1 to MAX_PAGE (outside, the nearest one)
     * @param int $perpage
     */
    public function __construct(
        string $q = '',
        ?string $language = null,
        ?duration_range $duration = null,
        ?string $category = null,
        int $page = 1,
        int $perpage = 20
    ) {
        $this->q = $q;
        $this->language = $language;
        $this->duration = $duration;
        $this->category = $category;
        $this->page = min(max($page, 1), self::MAX_PAGE);
        $this->perpage = max($perpage, 1);
    }

    /**
     * The same search on another page.
     *
     * @param int $page Page, from 1 to MAX_PAGE (outside, the nearest one)
     * @return self
     */
    public function with_page(int $page): self {
        $filter = clone $this;
        $filter->page = min(max($page, 1), self::MAX_PAGE);
        return $filter;
    }
    /**
     * Get query.
     *
     * @return string
     */
    public function get_query(): string {
        return $this->q;
    }
    /**
     * Get language.
     *
     * @return string|null
     */
    public function get_language(): ?string {
        return $this->language;
    }
    /**
     * The same search with any duration: the bars of the duration filter count its courses.
     *
     * @return self
     */
    public function without_duration(): self {
        $filter = clone $this;
        $filter->duration = null;
        return $filter;
    }

    /**
     * Durations asked for.
     *
     * @return duration_range|null Null when any duration goes
     */
    public function get_duration(): ?duration_range {
        return $this->duration;
    }

    /**
     * Whether a content of this duration matches the duration asked for: always without one; never if the duration of
     * the content is unknown and one is asked for.
     *
     * @param int|null $seconds Duration of the content in seconds, null if unknown
     * @return bool
     */
    public function matches_duration(?int $seconds): bool {
        return $this->duration === null || $this->duration->matches($seconds);
    }
    /**
     * Get category.
     *
     * @return string|null
     */
    public function get_category(): ?string {
        return $this->category;
    }
    /**
     * Get page.
     *
     * @return int
     */
    public function get_page(): int {
        return $this->page;
    }
    /**
     * Get perpage.
     *
     * @return int
     */
    public function get_perpage(): int {
        return $this->perpage;
    }
    /**
     * Convert to array.
     *
     * @return array
     */
    public function to_array(): array {
        return [
            'q' => $this->get_query(),
            'language' => $this->get_language(),
            'durationmin' => $this->duration ? $this->duration->get_min() : null,
            'durationmax' => $this->duration ? $this->duration->get_max() : null,
            'category' => $this->get_category(),
            'page' => $this->get_page(),
            'perpage' => $this->get_perpage(),
        ];
    }
    /**
     * Has Filters.
     *
     * @return bool
     */
    public function has_filters(): bool {
        return !empty($this->q) ||
            !empty($this->language) ||
            $this->duration !== null ||
            !empty($this->category);
    }
}
