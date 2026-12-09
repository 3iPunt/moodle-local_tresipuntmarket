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
 * Provider › Clients (Prov-Clientes, -vacio, Prov-Movil-clientes): the list, the empty state, the filters and the
 * actions of each client. A table that turns into cards below 992px (tpm-panel-reflow).
 *
 * The filters are links and a GET form, so they work with the pagination of the server (client_manager::get_list()).
 * Shape of $data:
 * - clients (array[]): the page, each with id (int), name (string), url (?string), state (client::get_state()),
 *   scope (all or selection), visiblecount (int, courses it sees), lastaccess (int, 0 for never), expires (int, 0 for
 *   none) and launches30 (?int, null when the standard log is off);
 * - counts (array): clients by state, active, pending, suspended, expired and revoked (all pages);
 * - filter (string): the state chosen, '' for all; search (string): the text searched;
 * - offercount (int): courses of the whole offer, for "Whole offer (24)";
 * - urls (array): page (this page, for the filters), client (record, with ?id=), new (wizard) and action (where
 *   "Suspend" and "Reactivate" post: suspend=<id> or reactivate=<id>, and sesskey);
 * - sesskey (string);
 * - pagination (string): HTML of the paging bar, '' for none;
 * - graceoptions and gracedefault (optional): for the confirmation of "Renew", see confirm;
 * - formid (string, optional): id of single use of the forms of "Renew" (single_use::issue()), see confirm.
 *
 * Renew and Revoke open origin_confirm in a modal (data-confirm); without JavaScript they go to the record with
 * confirm=renew or confirm=revoke, which shows the same form as a page.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clients implements named_templatable, renderable {
    /** @var string[] Filter chips, in order ('' is "All"). Revoked clients only show with their filter. */
    public const FILTERS = ['', 'active', 'pending', 'suspended', 'expired', 'revoked'];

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
        return 'local_tresipuntmarket/origin_clients';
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
        $urls = array_map(fn($u) => $u instanceof moodle_url ? $u : new moodle_url((string) $u), $d['urls'] ?? []);
        $counts = ($d['counts'] ?? []) + ['active' => 0, 'pending' => 0, 'suspended' => 0, 'expired' => 0,
            'revoked' => 0];
        $total = (int) $counts['active'] + (int) $counts['pending'] + (int) $counts['suspended']
            + (int) $counts['expired'];
        $filter = (string) ($d['filter'] ?? '');
        $search = trim((string) ($d['search'] ?? ''));
        $sesskey = (string) ($d['sesskey'] ?? '');
        $offercount = (int) ($d['offercount'] ?? 0);

        $chips = [];
        foreach (self::FILTERS as $state) {
            $count = $state === '' ? $total : (int) $counts[$state];
            if ($state === 'revoked' && !$count) {
                continue;
            }
            $params = array_filter(['state' => $state, 'q' => $search]);
            $page = isset($urls['page']) ? new moodle_url($urls['page'], $params) : null;
            $page?->remove_params('page');
            $chips[] = [
                'state' => $state,
                'label' => get_string('origin_clients_filter_' . ($state ?: 'all'), $c),
                'count' => $count,
                'url' => $page ? $page->out(false) : '',
                'active' => $state === $filter,
            ];
        }

        $rows = [];
        foreach ($d['clients'] ?? [] as $client) {
            $client = (array) $client;
            $rows[] = $this->row($client, $urls, $sesskey, $offercount);
        }

        $empty = $total === 0 && !(int) $counts['revoked'] && $search === '' && $filter === '';
        return [
            'empty' => $empty,
            'haslist' => !$empty,
            'hasrows' => !empty($rows),
            'rows' => $rows,
            'chips' => $chips,
            'search' => $search,
            'filter' => $filter,
            'pageurl' => isset($urls['page']) ? $urls['page']->out_omit_querystring() : '',
            'newurl' => isset($urls['new']) ? $urls['new']->out(false) : '',
            'actionurl' => isset($urls['action']) ? $urls['action']->out(false) : '',
            'sesskey' => $sesskey,
            'pagination' => (string) ($d['pagination'] ?? ''),
            'emptysteps' => [
                ['n' => 1, 'text' => get_string('origin_clients_empty_step1', $c)],
                ['n' => 2, 'text' => get_string('origin_clients_empty_step2', $c)],
                ['n' => 3, 'text' => get_string('origin_clients_empty_step3', $c)],
            ],
        ];
    }

    /**
     * One client of the list, with its actions.
     *
     * @param array $client Client, see the class comment
     * @param moodle_url[] $urls URLs
     * @param string $sesskey Session key
     * @param int $offercount Courses of the whole offer
     * @return array
     */
    private function row(array $client, array $urls, string $sesskey, int $offercount): array {
        $c = helper::COMPONENT;
        $id = (int) $client['id'];
        $name = (string) $client['name'];
        $state = in_array($client['state'] ?? '', helper::CLIENT_STATES) ? $client['state'] : 'active';
        $record = isset($urls['client']) ? new moodle_url($urls['client'], ['id' => $id]) : null;
        $expiry = helper::expiry((int) ($client['expires'] ?? 0));
        $selection = ($client['scope'] ?? 'all') === 'selection';
        $actions = $this->actions($client, $state, $record, $urls, $sesskey);

        return [
            'id' => $id,
            'name' => $name,
            'domain' => helper::domain($client['url'] ?? ''),
            'recordurl' => $record ? $record->out(false) : '',
            'badge' => helper::badge($state),
            'state' => $state,
            'sees' => $selection
                ? get_string('origin_clients_sees_selection', $c, (int) ($client['visiblecount'] ?? 0))
                : get_string('origin_clients_sees_all', $c, $offercount),
            'lastaccess' => helper::ago((int) ($client['lastaccess'] ?? 0)),
            'expiry' => $expiry,
            'launches' => helper::figure(isset($client['launches30']) ? (int) $client['launches30'] : null),
            'actions' => $actions,
            'hasactions' => !empty($actions),
            'morelabel' => get_string('origin_clients_more', $c, $name),
            'viewlabel' => get_string('origin_clients_view', $c, $name),
        ];
    }

    /**
     * Actions of a client in the menu "More": renew, suspend or reactivate, and revoke.
     *
     * @param array $client Client
     * @param string $state State
     * @param moodle_url|null $record URL of the record
     * @param moodle_url[] $urls URLs
     * @param string $sesskey Session key
     * @return array
     */
    private function actions(array $client, string $state, ?moodle_url $record, array $urls, string $sesskey): array {
        $c = helper::COMPONENT;
        if ($state === 'revoked') {
            return [];
        }
        $id = (int) $client['id'];
        $name = (string) $client['name'];
        $action = isset($urls['action']) ? $urls['action']->out(false) : '';
        $confirm = function (string $type) use ($id, $name, $action, $record, $sesskey): array {
            $context = new confirm([
                'type' => $type,
                'clientid' => $id,
                'clientname' => $name,
                'actionurl' => $action,
                'cancelurl' => $record ?? '',
                'sesskey' => $sesskey,
                'graceoptions' => $this->data['graceoptions'] ?? confirm::GRACE_OPTIONS,
                'gracedefault' => $this->data['gracedefault'] ?? confirm::GRACE_DEFAULT,
                'formid' => (string) ($this->data['formid'] ?? ''),
            ]);
            return [
                'confirm' => $context->get_json(),
                'url' => $record ? (new moodle_url($record, ['confirm' => $type]))->out(false) : '',
            ];
        };

        $list = [];
        $list[] = ['label' => get_string('origin_client_renew', $c), 'icon' => 'i/reload', 'isconfirm' => true]
            + $confirm('renew');
        if ($state === 'suspended') {
            $list[] = ['label' => get_string('origin_client_reactivate', $c), 'icon' => 'i/checkedcircle',
                'issubmit' => true, 'name' => 'reactivate', 'value' => $id];
        } else if ($state !== 'expired') {
            $list[] = ['label' => get_string('origin_client_suspend', $c), 'icon' => 'i/lock', 'issubmit' => true,
                'name' => 'suspend', 'value' => $id, 'ask' => [
                    'title' => get_string('origin_client_suspend_title', $c, $name),
                    'question' => get_string('origin_client_suspend_question', $c),
                    'label' => get_string('origin_client_suspend', $c),
                ]];
        }
        $list[] = ['label' => get_string('origin_client_revoke', $c), 'icon' => 't/block', 'isconfirm' => true,
            'danger' => true, 'divider' => true] + $confirm('revoke');
        return $list;
    }
}
