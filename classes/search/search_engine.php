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

use local_tresipuntmarket\provider;
use moodle_exception;

/**
 * Search engine.
 *
 * Coordinates:
 * - Provider search execution
 * - Pagination normalization
 *
 * IMPORTANT:
 * - This engine DOES NOT cache results.
 * - Providers may return paginated or non-paginated results.
 * - Cache (if any) must only be applied to unfiltered catalogs.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 3ipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_engine {
    /** @var provider */
    protected provider $provider;

    /** @var paginator */
    protected paginator $paginator;

    /**
     * Constructor.
     *
     * @param provider $provider
     * @param paginator|null $paginator
     */
    public function __construct(
        provider $provider,
        ?paginator $paginator = null
    ) {
        $this->provider  = $provider;
        $this->paginator = $paginator ?? new paginator();
    }

    /**
     * Execute a search.
     *
     * Flow:
     * 1. Delegate search to provider (may be paginated or not)
     * 2. Normalize pagination via core paginator
     *
     * Past the last page the result is the last page, whose number the pagination gives (get_page()).
     *
     * @param search_filter $filter
     * @return search_result
     */
    public function search(search_filter $filter): search_result {

        // 1. Provider owns filtering and/or API-side pagination.
        $providerresult = $this->provider->search($filter);

        // A provider that paginates returns nothing past its last page. With its total, ask once for the last page
        // instead of showing "no results" for a search that has them; once only, so a total that keeps changing
        // cannot make it loop. Without results there is nothing to ask for: the first page. Without a total the
        // last page is unknown: the empty page stays, with its link to the previous one.
        $total = $providerresult->get_total();
        if ($providerresult->is_already_paginated() && $total !== null && !$providerresult->get_items()) {
            $lastpage = paginator::last_page($total, $filter->get_perpage());
            if ($filter->get_page() > $lastpage) {
                $filter = $filter->with_page($lastpage);
                if ($total > 0) {
                    $providerresult = $this->provider->search($filter);
                }
            }
        }

        // 2. Core normalizes pagination consistently.
        return $this->paginator->to_search_result(
            $providerresult,
            $filter
        );
    }
}
