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

namespace local_tresipuntmarket\local\origin;

/**
 * The figures of the Summary of the provider and its "Needs attention" warnings, with a few queries whatever the size
 * of the site.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summary {
    /** @var string Warning: tokens that expire soon («Renew»). */
    public const ATTENTION_EXPIRING = 'expiring';

    /** @var string Warning: active clients that do not read the catalogue («See client»). */
    public const ATTENTION_INACTIVE = 'inactive';

    /** @var string Warning: offered courses that are not ready («See courses»). */
    public const ATTENTION_NOTREADY = 'notready';

    /** @var string Warning: clients whose LTI registration is pending («See kit»). */
    public const ATTENTION_PENDING = 'pending';

    /** @var int Items listed by each warning; the rest only count. */
    public const ATTENTION_ITEMS = 5;

    /**
     * Figures of the Summary.
     *
     * "Active clients" only counts the active ones; the pending ones are counted apart (Decision 7).
     *
     * @return array clients (count by state, see client_manager::count_by_state()), active, pending, offered (courses
     *               offered), notready (offered and not ready), launches (ACTIVITY_DAYS of every client, null without
     *               the standard log) and learners (that came by LTI, every client)
     */
    public static function get_counts(): array {
        $states = client_manager::count_by_state();
        [$offered, $notready] = self::get_offer_counts();
        $clients = client::get_records_select('ltiregistrationid IS NOT NULL', []);
        $launches = client_manager::count_launches($clients);
        return [
            'clients' => $states,
            'active' => $states[client::STATE_ACTIVE],
            'pending' => $states[client::STATE_PENDING],
            'offered' => count($offered),
            'notready' => count($notready),
            'launches' => $launches === null ? null : array_sum($launches),
            'learners' => client_manager::count_learners($clients),
        ];
    }

    /**
     * What needs attention, by kind: only the kinds with something.
     *
     * @return array[] Each one type (ATTENTION_*), count and items (the first ATTENTION_ITEMS: id and name, of a
     *                 client or a course, as plain text that must be escaped, share::format_plain(); with timeexpires
     *                 for ATTENTION_EXPIRING)
     */
    public static function get_attention(): array {
        global $DB;
        $attention = [];

        $expiring = client_manager::get_expiring(client_manager::get_expiry_warn_days() ?: client_manager::EXPIRYWARN_DEFAULT);
        if ($expiring) {
            $attention[] = self::item(self::ATTENTION_EXPIRING, $expiring, static fn(client $c) => [
                'id' => (int)$c->get('id'),
                'name' => $c->get_plain_name(),
                'timeexpires' => (int)$c->get('timeexpires'),
            ]);
        }

        $inactive = client_manager::get_inactive(client_manager::get_inactive_days());
        if ($inactive) {
            $attention[] = self::item(self::ATTENTION_INACTIVE, $inactive, static fn(client $c) => [
                'id' => (int)$c->get('id'),
                'name' => $c->get_plain_name(),
            ]);
        }

        [, $notready] = self::get_offer_counts();
        if ($notready) {
            $names = $DB->get_records_list(
                'course',
                'id',
                array_slice($notready, 0, self::ATTENTION_ITEMS),
                '',
                'id, fullname'
            );
            $attention[] = self::item(self::ATTENTION_NOTREADY, $notready, static fn(int $id) => [
                'id' => $id,
                'name' => isset($names[$id]) ?
                    share::format_plain($names[$id]->fullname, \context_course::instance($id)) : '',
            ]);
        }

        $clients = client::get_records_select('status = :status', ['status' => client::STATUS_ACTIVE], 'name, id');
        client_manager::preload_registrations($clients);
        $pending = array_values(array_filter($clients, static fn(client $c) => $c->get_state() === client::STATE_PENDING));
        if ($pending) {
            $attention[] = self::item(self::ATTENTION_PENDING, $pending, static fn(client $c) => [
                'id' => (int)$c->get('id'),
                'name' => $c->get_plain_name(),
            ]);
        }
        return $attention;
    }

    /**
     * Courses offered, and those of them that are not ready.
     *
     * @return array [int[] offered, int[] not ready], course ids
     */
    private static function get_offer_counts(): array {
        $offered = [];
        $notready = [];
        $courseids = course_preparer::get_shared_course_ids();
        foreach (course_readiness::for_courses($courseids) as $courseid => $readiness) {
            if ($readiness->get_offer_state() !== readiness::OFFER_OFFERED) {
                continue;
            }
            $offered[] = $courseid;
            if ($readiness->get_level() !== readiness::LEVEL_READY) {
                $notready[] = $courseid;
            }
        }
        return [$offered, $notready];
    }

    /**
     * One warning.
     *
     * @param string $type ATTENTION_*
     * @param array $all Everything it warns about
     * @param callable $describe What to say of each of the first ATTENTION_ITEMS
     * @return array type, count and items
     */
    private static function item(string $type, array $all, callable $describe): array {
        return [
            'type' => $type,
            'count' => count($all),
            'items' => array_map($describe, array_slice(array_values($all), 0, self::ATTENTION_ITEMS)),
        ];
    }
}
