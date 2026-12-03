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

namespace local_tresipuntmarket\output\panel;

use core\check\check;
use core\check\result;
use local_tresipuntmarket\check\manager;

/**
 * Health of tresipuntmarket in short: the worst state overall and per catalogue.
 *
 * The Health tab works it out on every visit; the other tabs (icon of the Health tab, state of each catalogue)
 * read the last one from the session for a few minutes, so they do not run every check on each page.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class health_summary {
    /** @var string Everything works. */
    public const OK = 'ok';

    /** @var string Something to review. */
    public const WARNING = 'warning';

    /** @var string Something does not work. */
    public const ERROR = 'error';

    /** @var string Not checked yet. */
    public const UNKNOWN = 'unknown';

    /** @var int Seconds the summary is reused by the other tabs. */
    private const TTL = 300;

    /**
     * State of the panel for a check result.
     *
     * @param string $status Status of a \core\check\result
     * @return string One of the constants of this class
     */
    public static function state_of(string $status): string {
        switch ($status) {
            case result::ERROR:
            case result::CRITICAL:
                return self::ERROR;
            case result::WARNING:
                return self::WARNING;
            case result::UNKNOWN:
                return self::UNKNOWN;
            default:
                return self::OK;
        }
    }

    /**
     * The worst of two states.
     *
     * @param string $a State
     * @param string $b State
     * @return string
     */
    public static function worst(string $a, string $b): string {
        $order = [self::OK => 0, self::UNKNOWN => 1, self::WARNING => 2, self::ERROR => 3];
        return $order[$b] > $order[$a] ? $b : $a;
    }

    /**
     * Summary of a set of checks.
     *
     * @param check[] $general General checks
     * @param check[][] $catalogs Checks of each active catalogue, keyed by catalogue id
     * @return array state, problems and, per catalogue, its state and problems
     */
    public static function from_checks(array $general, array $catalogs): array {
        $summary = ['state' => self::OK, 'problems' => 0, 'catalogs' => [], 'time' => time()];
        $groups = ['general' => $general] + $catalogs;
        foreach ($groups as $key => $checks) {
            $state = self::OK;
            $problems = 0;
            foreach ($checks as $check) {
                $checkstate = self::state_of($check->get_result()->get_status());
                if ($checkstate !== self::OK) {
                    $problems++;
                }
                $state = self::worst($state, $checkstate);
            }
            $summary['state'] = self::worst($summary['state'], $state);
            $summary['problems'] += $problems;
            if ($key !== 'general') {
                $summary['catalogs'][(int)$key] = ['state' => $state, 'problems' => $problems];
            }
        }
        self::store($summary);
        return $summary;
    }

    /**
     * Last summary, worked out again when it is old.
     *
     * @return array
     */
    public static function get(): array {
        global $SESSION;
        $stored = $SESSION->local_tresipuntmarket_health ?? null;
        if (is_array($stored) && ($stored['time'] ?? 0) > time() - self::TTL) {
            return $stored;
        }
        $catalogs = [];
        foreach (catalog_source::get_all() as $id => $catalog) {
            if ($catalog->get('enabled')) {
                $catalogs[$id] = manager::get_catalog_checks($catalog);
            }
        }
        return self::from_checks(manager::get_general_checks(), $catalogs);
    }

    /**
     * Forgets the stored summary, after a change that may alter it.
     */
    public static function reset(): void {
        global $SESSION;
        unset($SESSION->local_tresipuntmarket_health);
    }

    /**
     * Stores the summary in the session.
     *
     * @param array $summary Summary
     */
    private static function store(array $summary): void {
        global $SESSION;
        $SESSION->local_tresipuntmarket_health = $summary;
    }
}
