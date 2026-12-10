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

namespace local_tresipuntmarket\check\origin;

use core\check\result;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_filter;
use local_tresipuntmarket\local\origin\client_manager;

/**
 * Check: the clients of the provider.
 *
 * Warnings: accesses expired or about to expire, LTI registrations pending (not completed, or deleted in Moodle), active
 * clients without activity, and clients with a selection and no category or course included (they see nothing).
 * Information: tokens of the web service "Tresipunt Market" that belong to no client (created by hand: they see the
 * whole offer).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clients extends origin_check {
    /** @var int[]|null Clients in each state, once (client_manager::count_by_state()). */
    private ?array $states = null;

    /**
     * What needs attention in the clients.
     *
     * @return array[]
     */
    protected function find_issues(): array {
        $component = 'local_tresipuntmarket';
        $issues = [];
        $list = self::panel_url('origin_clients.php');
        $label = get_string('check_origin_fix_clients', $component);
        $states = $this->get_states();

        if (!$this->count_not_revoked()) {
            $issues[] = self::issue(result::INFO, get_string('check_origin_clients_none', $component));
        }
        if ($states[client::STATE_EXPIRED]) {
            $issues[] = self::issue(
                result::WARNING,
                self::get_count_string('check_origin_clients_expired', $states[client::STATE_EXPIRED]),
                self::panel_url('origin_clients.php', ['state' => client::STATE_EXPIRED]),
                $label
            );
        }
        if (self::has_clients_table()) {
            $days = client_manager::get_expiry_warn_days() ?: client_manager::EXPIRYWARN_DEFAULT;
            $expiring = count(client_manager::get_expiring($days));
            if ($expiring) {
                $message = self::get_count_string('check_origin_clients_expiring', $expiring, (object)[
                    'count' => $expiring,
                    'days' => $days,
                ]);
                $issues[] = self::issue(result::WARNING, $message, $list, $label);
            }
        }
        if ($states[client::STATE_PENDING]) {
            $issues[] = self::issue(
                result::WARNING,
                self::get_count_string('check_origin_clients_pending', $states[client::STATE_PENDING]),
                self::panel_url('origin_clients.php', ['state' => client::STATE_PENDING]),
                $label
            );
        }
        if (self::has_clients_table()) {
            $days = client_manager::get_inactive_days();
            $inactive = count(client_manager::get_inactive($days));
            if ($inactive) {
                $message = self::get_count_string('check_origin_clients_inactive', $inactive, (object)[
                    'count' => $inactive,
                    'days' => $days,
                ]);
                $issues[] = self::issue(result::WARNING, $message, $list, $label);
            }
            $noscope = $this->count_without_scope();
            if ($noscope) {
                $issues[] = self::issue(
                    result::WARNING,
                    self::get_count_string('check_origin_clients_noscope', $noscope),
                    $list,
                    $label
                );
            }
            $unlinked = client_manager::count_unlinked_tokens();
            if ($unlinked) {
                $issues[] = self::issue(result::INFO, get_string('check_origin_clients_unlinked', $component, $unlinked));
            }
        }
        return $issues;
    }

    /**
     * Summary when no client needs attention.
     *
     * @return string
     */
    protected function get_ok_summary(): string {
        if (!$this->count_not_revoked()) {
            return '';
        }
        return self::get_count_string('check_origin_clients_ok', $this->get_states()[client::STATE_ACTIVE]);
    }

    /**
     * Clients that are not revoked.
     *
     * @return int
     */
    private function count_not_revoked(): int {
        $states = $this->get_states();
        return array_sum($states) - $states[client::STATE_REVOKED];
    }

    /**
     * Clients in each state, none until the site is upgraded.
     *
     * @return int[] Keyed by every state of client::STATES
     */
    private function get_states(): array {
        if ($this->states === null) {
            $this->states = self::has_clients_table() ? client_manager::count_by_state() :
                array_fill_keys(client::STATES, 0);
        }
        return $this->states;
    }

    /**
     * Clients that are not revoked, with a selection and no rule that includes a category or a course: they see
     * nothing (client_filter).
     *
     * @return int
     */
    private function count_without_scope(): int {
        global $DB;
        return (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {" . client::TABLE . "} cl
              WHERE cl.status <> :revoked AND cl.scope = :selection
                AND NOT EXISTS (SELECT 1
                                  FROM {" . client_filter::TABLE . "} r
                                 WHERE r.clientid = cl.id AND r.included = :include)",
            ['revoked' => client::STATUS_REVOKED, 'selection' => client::SCOPE_SELECTION, 'include' => client_filter::INCLUDED]
        );
    }
}
