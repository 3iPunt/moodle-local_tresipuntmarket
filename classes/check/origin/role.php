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

use context_system;
use core\check\result;
use local_tresipuntmarket\check\general\share as share_check;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\local\origin\site_setup;
use moodle_url;

/**
 * Check: the client sites can read the catalogue with their token.
 *
 * - The role "Tresipunt Market · Client site" exists, can be given in the system context and allows its two
 *   permissions (site_setup::ROLE_CAPABILITIES). "Review and repair" puts it back.
 * - Every user with local/tresipuntmarket:consume has webservice/rest:use, also those of tokens created by hand:
 *   without it the web service refuses the token before reaching the catalogue (accessexception).
 * - The service user of each client that is not revoked has both permissions.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class role extends origin_check {
    /**
     * What stops a client site from reading the catalogue.
     *
     * @return array[]
     */
    protected function find_issues(): array {
        $component = 'local_tresipuntmarket';
        $issues = [];
        $rolesurl = new moodle_url('/admin/roles/manage.php');
        $roleslabel = get_string('panel_fix_roles', $component);

        if (!$this->is_role_ready()) {
            [$url, $label] = self::setup_link();
            $message = get_string('check_origin_role_missing', $component, (object)[
                'role' => $this->get_role_name(),
                'capabilities' => implode(', ', site_setup::ROLE_CAPABILITIES),
            ]);
            if (!$url) {
                $message .= ' ' . get_string('check_origin_noconfig', $component);
            }
            $issues[] = self::issue(result::ERROR, $message, $url, $label);
        }

        $users = share_check::count_consumers();
        if ($users->total && !$users->withrest) {
            $issues[] = self::issue(
                result::ERROR,
                get_string('check_origin_role_restuse', $component, share::CAPABILITY),
                $rolesurl,
                $roleslabel
            );
        } else if ($users->withrest < $users->total) {
            $issues[] = self::issue(result::WARNING, get_string('check_origin_role_restuse_some', $component, (object)[
                'capability' => share::CAPABILITY,
                'count' => $users->total - $users->withrest,
                'total' => $users->total,
            ]), $rolesurl, $roleslabel);
        }

        $clients = $this->count_clients_without_permission();
        if ($clients) {
            $issues[] = self::issue(
                result::ERROR,
                get_string('check_origin_role_clients', $component, (object)[
                    'count' => $clients,
                    'role' => $this->get_role_name(),
                ]),
                self::panel_url('origin_clients.php'),
                get_string('check_origin_fix_clients', $component)
            );
        }
        return $issues;
    }

    /**
     * Summary when the client sites can read the catalogue.
     *
     * @return string
     */
    protected function get_ok_summary(): string {
        return get_string('check_origin_role_ok', 'local_tresipuntmarket', $this->get_role_name());
    }

    /**
     * Whether the role is ready: the step "role" of "Prepare this site".
     *
     * @return bool
     */
    private function is_role_ready(): bool {
        foreach (site_setup::get_steps() as $step) {
            if ($step->get_id() === 'role') {
                return $step->is_ok();
            }
        }
        return false;
    }

    /**
     * Name of the role, as Moodle shows it, or the one it gets when it is created.
     *
     * @return string
     */
    private function get_role_name(): string {
        $role = site_setup::get_role();
        return $role ? role_get_name($role, context_system::instance()) : get_string('origin_role_name', 'local_tresipuntmarket');
    }

    /**
     * Clients that are not revoked whose service user lacks one of the two permissions in the system context.
     *
     * @return int
     */
    private function count_clients_without_permission(): int {
        global $DB;
        if (!self::has_clients_table()) {
            return 0;
        }
        $system = context_system::instance();
        [$consumesql, $consumeparams] = get_with_capability_sql($system, share::CAPABILITY);
        [$restsql, $restparams] = get_with_capability_sql($system, share_check::REST_CAPABILITY);
        return (int)$DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {" . client::TABLE . "} cl
              WHERE cl.status <> :revoked AND cl.userid > 0
                AND (cl.userid NOT IN ({$consumesql}) OR cl.userid NOT IN ({$restsql}))",
            array_merge(['revoked' => client::STATUS_REVOKED], $consumeparams, $restparams)
        );
    }
}
