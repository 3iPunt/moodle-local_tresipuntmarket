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
 * Core paginator.
 *
 * Applies local pagination when providers do not paginate themselves.
 *
 * Responsibilities:
 * - Decide whether pagination is needed
 * - Slice items locally if required
 * - Create a Pagination value object for the UI
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 3ipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class paginator {
    /**
     * Convert a provider result into a normalized search result.
     *
     * @param provider_result $providerresult
     * @param search_filter $filter
     * @return search_result
     */
    public function to_search_result(
        provider_result $providerresult,
        search_filter $filter
    ): search_result {

        $page    = max(1, $filter->get_page());
        $perpage = max(1, $filter->get_perpage());

        // The provider already returned one page of items (paginated by its API).
        if ($providerresult->is_already_paginated()) {
            $total = $providerresult->get_total();

            // Inferencia: solo es fiable si total es conocido.
            $hasprev = $page > 1;
            $hasnext = $total !== null && ($page * $perpage) < $total;

            $pagination = new pagination(
                $page,
                $perpage,
                $hasprev,
                $hasnext,
                $total
            );

            return new search_result(
                $providerresult->get_items(),
                $pagination
            );
        }

        // The provider returned every item: the page is cut here.
        $items = $providerresult->get_items();
        $total = $providerresult->get_total() ?? count($items);

        // Past the last page (a page of a search that had more results, or one typed by hand) the last one is shown,
        // not "no results" with no active page; with no results, the first. So the offset is always within the items.
        $page = min($page, self::last_page(count($items), $perpage));
        $offset = ($page - 1) * $perpage;

        $slice = array_slice($items, $offset, $perpage);

        $hasprev = $page > 1;
        // Without adding to $perpage, which may be as big as an integer gets.
        $hasnext = count($items) - $offset > $perpage;

        $pagination = new pagination(
            $page,
            $perpage,
            $hasprev,
            $hasnext,
            $total
        );

        return new search_result($slice, $pagination);
    }

    /**
     * Last page of a number of items.
     *
     * @param int $total Items
     * @param int $perpage Items per page
     * @return int From 1: a search without results has one, empty, page
     */
    public static function last_page(int $total, int $perpage): int {
        return max(1, (int)ceil(max(0, $total) / max(1, $perpage)));
    }
}
