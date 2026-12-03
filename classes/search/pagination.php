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

use core\exception\moodle_exception;
use local_tresipuntmarket\local\numbers;
use local_tresipuntmarket\provider;
use moodle_url;

/**
 * Pagination value object.
 *
 * Providers can return pagination info without knowing routing.
 * The UI layer can render it consistently.
 *
 * @package    local_tresipuntmarket
 * @copyright  2025 3ipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pagination {
    /** @var int Current page (1-based). */
    protected int $page;

    /** @var int Items per page. */
    protected int $perpage;

    /** @var int|null Total items, if known. */
    protected ?int $total;

    /** @var bool Whether a previous page exists. */
    protected bool $hasprev;

    /** @var bool Whether a next page exists. */
    protected bool $hasnext;

    /** @var string|null Cursor token for next page, if provider uses cursor pagination. */
    protected ?string $nextcursor;

    /** @var string|null Cursor token for previous page, if provider uses cursor pagination. */
    protected ?string $prevcursor;

    /**
     * Constructor.
     *
     * @param int $page
     * @param int $perpage
     * @param bool $hasprev
     * @param bool $hasnext
     * @param int|null $total
     * @param string|null $nextcursor
     * @param string|null $prevcursor
     */
    public function __construct(
        int $page,
        int $perpage,
        bool $hasprev,
        bool $hasnext,
        ?int $total = null,
        ?string $nextcursor = null,
        ?string $prevcursor = null
    ) {
        $this->page = max(1, $page);
        $this->perpage = max(1, $perpage);
        $this->hasprev = $hasprev;
        $this->hasnext = $hasnext;
        $this->total = $total;
        $this->nextcursor = $nextcursor;
        $this->prevcursor = $prevcursor;
    }

    /**
     * Results of the whole search, when the connector knows them.
     *
     * @return int|null
     */
    public function get_total(): ?int {
        return $this->total;
    }

    /**
     * Page shown, which may not be the one asked for: past the last page, the last one.
     *
     * @return int From 1
     */
    public function get_page(): int {
        return $this->page;
    }

    /**
     * Whether it should be rendered.
     *
     * @return bool
     */
    public function is_visible(): bool {
        return $this->hasprev || $this->hasnext || ($this->total !== null && $this->total > $this->perpage);
    }

    /**
     * Export pagination for mustache template (AJAX-only).
     *
     * IMPORTANT:
     * - This export does NOT build URLs.
     * - Templates must render buttons with data-page, and JS handles the request.
     *
     * @param provider $provider Unused (kept for interface compatibility).
     * @param array $filterstate Unused for URL building (kept for interface compatibility).
     * @return array
     * @throws moodle_exception
     */
    public function export_for_template(provider $provider, array $filterstate): array {
        $out = [
            'page'    => $this->page,
            'perpage' => $this->perpage,
            'pages'   => [],
        ];

        // Total-related fields.
        if ($this->total !== null) {
            $out['total'] = $this->total;
            $out['has_total'] = true;

            $from = (($this->page - 1) * $this->perpage) + 1;
            $to = min($this->page * $this->perpage, $this->total);

            $out['from'] = $from;
            $out['to'] = $to;
            // As the language of the user writes numbers: "3.147" in Spanish, "3,147" in English.
            $out['totaltext'] = numbers::format($this->total);
            $out['fromtext'] = numbers::format($from);
            $out['totext'] = numbers::format($to);
        } else {
            $out['has_total'] = false;
        }

        // Prev.
        if ($this->hasprev) {
            $out['prev'] = ['page' => max(1, $this->page - 1)];
        }

        // Next.
        if ($this->hasnext) {
            $out['next'] = ['page' => $this->page + 1];
        }

        // Numbered pages (only if total is known).
        if ($this->total !== null) {
            $window = 2;
            $lastpage = (int)ceil($this->total / $this->perpage);

            $start = max(1, $this->page - $window);
            $end = min($lastpage, $this->page + $window);

            if ($start > 1) {
                $out['pages'][] = [
                    'ellipsis' => false,
                    'number'   => 1,
                    'page'     => 1,
                    'active'   => $this->page === 1,
                ];

                if ($start > 2) {
                    $out['pages'][] = ['ellipsis' => true];
                }
            }

            for ($p = $start; $p <= $end; $p++) {
                $out['pages'][] = [
                    'ellipsis' => false,
                    'number'   => $p,
                    'page'     => $p,
                    'active'   => $p === $this->page,
                ];
            }

            if ($end < $lastpage) {
                if ($end < $lastpage - 1) {
                    $out['pages'][] = ['ellipsis' => true];
                }

                $out['pages'][] = [
                    'ellipsis' => false,
                    'number'   => $lastpage,
                    'page'     => $lastpage,
                    'active'   => $this->page === $lastpage,
                ];
            }

            $out['has_pages'] = !empty($out['pages']);
        } else {
            $out['has_pages'] = false;
        }

        return $out;
    }
}
