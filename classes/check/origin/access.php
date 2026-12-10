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
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_access;
use local_tresipuntmarket\local\origin\site_setup;
use moodle_url;

/**
 * Check: the access of each client that is not revoked, link by link (client_access): its user, its profile, the role
 * and its permissions, the token and the web service.
 *
 * One problem per client, with every link that fails: an error, or a warning for a suspended client (it reads
 * nothing until it is reactivated). Its link is "Review and repair the settings" when the first link that fails is
 * put back on its own, or the page that fixes it by hand: the record of the client (renew its access), the user or
 * its permissions. Up to MAX_CLIENTS clients are listed; the rest are counted.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access extends origin_check {
    /** @var int Clients listed, at most: the summary of the check is one paragraph. */
    public const MAX_CLIENTS = 10;

    /**
     * Each client whose token is refused, and why.
     *
     * @return array[]
     */
    protected function find_issues(): array {
        $component = 'local_tresipuntmarket';
        $items = client_access::find_problems();
        $issues = [];
        foreach (array_slice($items, 0, self::MAX_CLIENTS) as $item) {
            $client = $item['client'];
            $suspended = (int)$client->get('status') === client::STATUS_SUSPENDED;
            [$url, $label] = $this->get_fix($client, $item['problems']);
            $message = s(client_access::describe($client, $item['problems']));
            if (!$url) {
                $message .= ' ' . get_string('check_origin_noconfig', $component);
            }
            $issues[] = self::issue($suspended ? result::WARNING : result::ERROR, $message, $url, $label);
        }
        $more = count($items) - self::MAX_CLIENTS;
        if ($more > 0) {
            $issues[] = self::issue(
                result::ERROR,
                self::get_count_string('check_origin_access_more', $more),
                self::panel_url('origin_clients.php'),
                get_string('check_origin_fix_clients', $component)
            );
        }
        return $issues;
    }

    /**
     * Summary when every client goes through: how many, or that there is none yet.
     *
     * @return string
     */
    protected function get_ok_summary(): string {
        $count = self::has_clients_table() ? client::count_records_select(
            'status <> :revoked',
            ['revoked' => client::STATUS_REVOKED]
        ) : 0;
        return $count ? self::get_count_string('check_origin_access_ok', $count) :
            get_string('check_origin_access_none', 'local_tresipuntmarket');
    }

    /**
     * The page that fixes the first link that fails for a client.
     *
     * @param client $client The client
     * @param array[] $problems What client_access::get_problems() returns for it
     * @return array [moodle_url|null, string label]: no page when "Review and repair" fixes it and the user cannot
     *               configure the site
     */
    private function get_fix(client $client, array $problems): array {
        $component = 'local_tresipuntmarket';
        $link = (string)array_key_first($problems);
        $problem = $problems[$link];
        if (!empty($problem['fixable'])) {
            return self::setup_link();
        }
        $userid = (int)$client->get('userid');
        $clienturl = self::panel_url('origin_client.php', ['id' => $client->get('id')]);
        switch ($link) {
            case 'suspended':
            case 'auth':
            case 'profile':
                return [
                    new moodle_url('/user/editadvanced.php', ['id' => $userid, 'course' => SITEID]),
                    get_string('check_origin_access_fix_user', $component),
                ];
            case 'capabilities':
                return [
                    new moodle_url('/admin/roles/check.php', [
                        'contextid' => context_system::instance()->id,
                        'reportuser' => $userid,
                    ]),
                    get_string('check_origin_access_fix_permissions', $component),
                ];
            case 'token':
            case 'ip':
                return [$clienturl, get_string('check_origin_access_fix_renew', $component)];
            case 'service':
            case 'authorised':
                $service = site_setup::get_service();
                $url = !$service ? new moodle_url('/admin/index.php') : ($link === 'service' ?
                    new moodle_url('/admin/webservice/service.php', ['id' => $service->id]) :
                    new moodle_url('/admin/webservice/service_users.php', ['id' => $service->id]));
                return [$url, get_string('check_origin_fix_byhand', $component)];
            default:
                // The user does not exist, is deleted or is not confirmed: revoke the client and create it again.
                return [$clienturl, get_string('check_origin_access_fix_client', $component)];
        }
    }
}
