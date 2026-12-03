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

use local_tresipuntmarket\content;

/**
 * Search result value object.
 *
 * Stable contract between providers and the marketplace UI.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 3ipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_result {
    /** @var content[] */
    protected array $items;

    /** @var pagination */
    protected pagination $pagination;

    /**
     * Constructor.
     *
     * @param content[]  $items
     * @param pagination $pagination
     */
    public function __construct(array $items, pagination $pagination) {
        $this->items = $items;
        $this->pagination = $pagination;
    }

    /**
     * Get items.
     *
     * @return content[]
     */
    public function get_items(): array {
        return $this->items;
    }

    /**
     * Get pagination object.
     *
     * @return pagination
     */
    public function get_pagination(): pagination {
        return $this->pagination;
    }
}
