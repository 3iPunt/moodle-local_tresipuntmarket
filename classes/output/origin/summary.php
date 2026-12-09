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

namespace local_tresipuntmarket\output\origin;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use moodle_url;

/**
 * Provider › Summary (Prov-Resumen, -sin-preparar and -sin-clientes): whether the site is ready to share, the figures
 * and what needs attention.
 *
 * Receives the data already worked out (summary::get_counts() and get_attention() of the backend) and only formats it.
 * Shape of $data:
 * - prepared (bool): site_setup::is_prepared();
 * - cansetup (bool): the user has moodle/site:config, so "Prepare this site" and "Review and repair" show;
 * - missing (string[]): what is missing to share, in words, when the site is not prepared;
 * - counts (array): summary::get_counts() as it is (clients by state in clients, offered, notready, launches and
 *   learners, null when the standard log is off), or flat: active, pending, suspended, expired, offered, notready,
 *   launches30 and learners30. Revoked clients are not counted;
 * - checked (int): time of the last check, 0 for none;
 * - attention (array[]): summary::get_attention() as it is (each with type, count and items, each item with id, name
 *   and, for expiring, timeexpires), or flat notices, each with type (expired, expiring, pending, notready, inactive
 *   or noscope), url (string|moodle_url) and, depending on the type, clientname (string), time (int: expiry or last
 *   access), days (int) and count (int). An expiring access already past shows as expired;
 * - inactivedays (int, optional): days without activity of origin_inactivedays, for the inactive notices;
 * - attentionlimit (int, optional): how many to show, 5 by default; the rest is in Health;
 * - urls (array): setup, repair, newclient, courses, health and client (the record, with ?id=), as
 *   string|moodle_url.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summary implements named_templatable, renderable {
    /** @var array Severity of each type of notice. */
    private const SEVERITY = [
        'expired' => 'error',
        'expiring' => 'warning',
        'pending' => 'warning',
        'noscope' => 'warning',
        'notready' => 'warning',
        'inactive' => 'info',
    ];

    /** @var array Action of each type of notice. */
    private const ACTIONS = [
        'expired' => 'renew',
        'expiring' => 'renew',
        'pending' => 'seelti',
        'noscope' => 'choosescope',
        'notready' => 'seecourses',
        'inactive' => 'seeclient',
    ];

    /** @var array Data, see the class comment. */
    private array $data;

    /**
     * Constructor.
     *
     * @param array $data Data, see the class comment
     */
    public function __construct(array $data) {
        $this->data = $data;
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/origin_summary';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $c = helper::COMPONENT;
        $d = $this->data;
        $urls = array_map(fn($u) => $u instanceof moodle_url ? $u->out(false) : (string) $u, $d['urls'] ?? []);
        $counts = self::counts((array) ($d['counts'] ?? []));
        $prepared = !empty($d['prepared']);
        $cansetup = !empty($d['cansetup']);
        $clients = (int) $counts['active'] + (int) $counts['pending'] + (int) $counts['suspended']
            + (int) $counts['expired'];
        $noclients = $prepared && $clients === 0;
        $checked = (int) ($d['checked'] ?? 0);
        $limit = (int) ($d['attentionlimit'] ?? 5);
        $attention = $prepared && !$noclients ? $this->attention(self::notices($d['attention'] ?? [], $d), $urls, $limit) : null;

        if (!$prepared) {
            $intro = get_string('origin_summary_intro_notprepared', $c);
        } else if ($noclients) {
            $intro = get_string('origin_summary_intro_noclients', $c);
        } else {
            $intro = get_string('origin_summary_intro', $c);
        }

        $missing = array_values(array_map('strval', $d['missing'] ?? []));
        $hero = [];
        foreach ([1, 2, 3] as $n) {
            $hero[] = [
                'n' => $n,
                'first' => $n === 1,
                'title' => get_string('origin_summary_hero_step' . $n, $c),
                'text' => get_string('origin_summary_hero_step' . $n . '_desc', $c),
            ];
        }

        $status = null;
        if ($prepared) {
            $time = $checked ? helper::datetime($checked) : get_string('origin_time_never', $c);
            $status = [
                'title' => get_string('origin_summary_ready', $c),
                'text' => $noclients ? get_string('origin_summary_ready_noclients', $c, $time)
                    : get_string('origin_summary_ready_desc', $c, (object) [
                        'clients' => (int) $counts['active'],
                        'courses' => (int) $counts['offered'],
                        'time' => $time,
                    ]),
            ];
        }

        return [
            'prepared' => $prepared,
            'notprepared' => !$prepared,
            'noclients' => $noclients,
            'normal' => $prepared && !$noclients,
            'intro' => $intro,
            'cansetup' => $cansetup,
            'hero' => $hero,
            'missingtitle' => count($missing) === 1 ? get_string('origin_summary_missing_one', $c)
                : get_string('origin_summary_missing', $c, count($missing)),
            'missing' => $missing,
            'hasmissing' => !empty($missing),
            'status' => $status,
            'figures' => $prepared ? $this->figures($counts, $clients, $urls) : [],
            'attention' => $attention,
            'setupurl' => $urls['setup'] ?? '',
            'repairurl' => $urls['repair'] ?? '',
            'newclienturl' => $urls['newclient'] ?? '',
            'coursesurl' => $urls['courses'] ?? '',
        ];
    }

    /**
     * Counts in one shape, from summary::get_counts() or flat.
     *
     * @param array $counts Counts, see the class comment
     * @return array
     */
    private static function counts(array $counts): array {
        $states = (array) ($counts['clients'] ?? []);
        $flat = $states + $counts;
        if (!array_key_exists('launches30', $flat) && array_key_exists('launches', $flat)) {
            $flat['launches30'] = $flat['launches'];
        }
        if (!array_key_exists('learners30', $flat) && array_key_exists('learners', $flat)) {
            $flat['learners30'] = $flat['learners'];
        }
        return $flat + ['active' => 0, 'pending' => 0, 'suspended' => 0, 'expired' => 0, 'offered' => 0,
            'notready' => 0, 'launches30' => null, 'learners30' => null];
    }

    /**
     * Notices in one shape: the groups of summary::get_attention() turn into one notice per client.
     *
     * @param array $attention Notices, see the class comment
     * @param array $data Data of the page
     * @return array
     */
    private static function notices(array $attention, array $data): array {
        $notices = [];
        $client = $data['urls']['client'] ?? '';
        $courses = $data['urls']['courses'] ?? '';
        $now = helper::now();
        foreach ($attention as $entry) {
            $entry = (array) $entry;
            if (!isset($entry['items'])) {
                $notices[] = $entry;
                continue;
            }
            $type = (string) ($entry['type'] ?? '');
            if ($type === 'notready') {
                $notices[] = ['type' => 'notready', 'count' => (int) ($entry['count'] ?? 0), 'url' => $courses];
                continue;
            }
            foreach ($entry['items'] as $item) {
                $item = (array) $item;
                $url = $client !== '' ? new moodle_url($client, ['id' => (int) ($item['id'] ?? 0)]) : '';
                $notice = ['type' => $type, 'clientname' => (string) ($item['name'] ?? ''), 'url' => $url,
                    'days' => (int) ($data['inactivedays'] ?? 0), 'time' => (int) ($item['lastaccess'] ?? 0)];
                if ($type === 'expiring') {
                    $expires = (int) ($item['timeexpires'] ?? 0);
                    $notice['time'] = $expires;
                    $notice['days'] = max(0, helper::days_to($expires));
                    $notice['type'] = $expires && $expires <= $now ? 'expired' : 'expiring';
                }
                $notices[] = $notice;
            }
        }
        return $notices;
    }

    /**
     * The four figures (Prov-Resumen).
     *
     * @param array $counts Counts
     * @param int $clients Clients that are not revoked
     * @param array $urls URLs
     * @return array
     */
    private function figures(array $counts, int $clients, array $urls): array {
        $c = helper::COMPONENT;
        if (!$clients) {
            $clientssub = get_string('origin_summary_fig_noclients', $c);
        } else {
            $parts = [];
            foreach (['pending', 'suspended', 'expired'] as $state) {
                if ((int) $counts[$state] > 0) {
                    $parts[] = get_string('origin_summary_fig_' . $state, $c, (int) $counts[$state]);
                }
            }
            $clientssub = $parts ? get_string('origin_summary_fig_clients_of', $c, (object) [
                'total' => $clients,
                'detail' => implode(', ', $parts),
            ]) : get_string('origin_summary_fig_clients_all', $c);
        }
        $notready = (int) $counts['notready'];
        $last30 = get_string('origin_summary_fig_last30', $c);
        $nolog = get_string('origin_summary_fig_nolog', $c);
        return [
            ['label' => get_string('origin_summary_fig_clients', $c), 'value' => helper::figure((int) $counts['active']),
                'sub' => $clientssub, 'url' => ''],
            ['label' => get_string('origin_summary_fig_courses', $c), 'value' => helper::figure((int) $counts['offered']),
                'sub' => $notready ? get_string('origin_summary_fig_notready', $c, $notready)
                    : get_string('origin_summary_fig_allready', $c),
                'url' => $notready ? ($urls['courses'] ?? '') : ''],
            ['label' => get_string('origin_summary_fig_launches', $c), 'value' => helper::figure($counts['launches30']),
                'sub' => $counts['launches30'] === null ? $nolog : $last30, 'url' => ''],
            ['label' => get_string('origin_summary_fig_learners', $c), 'value' => helper::figure($counts['learners30']),
                'sub' => $counts['learners30'] === null ? $nolog : $last30, 'url' => ''],
        ];
    }

    /**
     * "Needs attention": each notice with its words and its action.
     *
     * @param array $items Notices, see the class comment
     * @param array $urls URLs
     * @param int $limit How many to show
     * @return array|null
     */
    private function attention(array $items, array $urls, int $limit): ?array {
        $c = helper::COMPONENT;
        $list = [];
        foreach ($items as $item) {
            $type = (string) ($item['type'] ?? '');
            if (!isset(self::SEVERITY[$type])) {
                continue;
            }
            $name = (string) ($item['clientname'] ?? '');
            $time = (int) ($item['time'] ?? 0);
            $days = (int) ($item['days'] ?? 0);
            $count = (int) ($item['count'] ?? 0);
            switch ($type) {
                case 'expired':
                    $title = get_string('origin_attention_expired', $c, $name);
                    $detail = get_string('origin_attention_expired_desc', $c, helper::date($time));
                    break;
                case 'expiring':
                    $title = get_string('origin_attention_expiring', $c, (object) ['name' => $name, 'days' => $days]);
                    $detail = get_string('origin_attention_expiring_desc', $c, helper::date($time));
                    break;
                case 'pending':
                case 'noscope':
                    $title = get_string('origin_attention_' . $type, $c, $name);
                    $detail = get_string('origin_attention_' . $type . '_desc', $c);
                    break;
                case 'notready':
                    $title = get_string('origin_attention_notready', $c, $count);
                    $detail = get_string('origin_attention_notready_desc', $c);
                    break;
                default:
                    $title = get_string('origin_attention_inactive', $c, (object) ['name' => $name, 'days' => $days]);
                    $detail = $time ? get_string('origin_attention_inactive_desc', $c, helper::ago($time)) : '';
            }
            $severity = self::SEVERITY[$type];
            $url = $item['url'] ?? '';
            $list[] = [
                'type' => $type,
                'severity' => $severity,
                'iserror' => $severity === 'error',
                'iswarning' => $severity === 'warning',
                'isinfo' => $severity === 'info',
                'severitylabel' => get_string('origin_attention_type_' . $severity, $c),
                'title' => $title,
                'detail' => $detail,
                'actionlabel' => get_string('origin_attention_' . self::ACTIONS[$type], $c),
                'url' => $url instanceof moodle_url ? $url->out(false) : (string) $url,
                'primary' => $severity === 'error',
            ];
        }
        if (!$list) {
            return null;
        }
        // Errors first, then warnings, then information; the order of the backend inside each.
        $rank = ['error' => 0, 'warning' => 1, 'info' => 2];
        usort($list, fn($a, $b) => $rank[$a['severity']] <=> $rank[$b['severity']]);
        $total = count($list);
        return [
            'count' => $total,
            'items' => array_slice($list, 0, max(1, $limit)),
            'hasmore' => $total > $limit,
            'moreurl' => $urls['health'] ?? '',
        ];
    }
}
