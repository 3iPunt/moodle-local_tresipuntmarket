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
 * Provider search result.
 *
 * This object represents the raw result returned by a provider.
 *
 * IMPORTANT:
 * - Providers MUST NOT apply UI pagination.
 * - Providers MAY return already-paginated results if their API supports it.
 * - The core search layer decides whether local pagination is needed.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 3ipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider_result {
    /**
     * @var content[] List of content items.
     */
    protected array $items;

    /**
     * @var int|null Total items available in the provider (if known).
     */
    protected ?int $total;

    /**
     * @var bool Whether the provider has already applied pagination.
     */
    protected bool $alreadypaginated;

    /**
     * Constructor.
     *
     * @param content[] $items
     * @param int|null $total
     * @param bool $alreadypaginated
     */
    public function __construct(
        array $items,
        ?int $total = null,
        bool $alreadypaginated = false
    ) {
        $this->items = $items;
        $this->total = $total;
        $this->alreadypaginated = $alreadypaginated;
    }

    /**
     * Factory for non-paginated providers.
     *
     * @param content[] $items
     * @return self
     */
    public static function from_items(array $items): self {
        return new self($items, count($items), false);
    }

    /**
     * Factory for already paginated providers.
     *
     * @param content[] $items
     * @param int $total
     * @return self
     */
    public static function from_paginated_items(array $items, int $total): self {
        return new self($items, $total, true);
    }

    /**
     * Get Items.
     *
     * @return content[]
     */
    public function get_items(): array {
        return $this->items;
    }

    /**
     * Get Total.
     *
     * @return int|null
     */
    public function get_total(): ?int {
        return $this->total;
    }

    /**
     * Is Already Paginated?
     *
     * @return bool
     */
    public function is_already_paginated(): bool {
        return $this->alreadypaginated;
    }
}
