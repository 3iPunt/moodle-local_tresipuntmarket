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

/**
 * Catalogue provider › Clients: the list, with its filters, its search and the actions of each client.
 *
 * The actions post to the record of the client (origin_client.php?returnto=clients), so "Renew" draws the new kit in
 * the response of its POST and the others come back here.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\course_readiness;
use local_tresipuntmarket\output\origin\clients;
use local_tresipuntmarket\output\origin\page;
use local_tresipuntmarket\output\origin\single_use;
use local_tresipuntmarket\output\panel\access;

require_once(__DIR__ . '/../../../config.php');

require_login(null, false);

$state = optional_param('state', '', PARAM_ALPHA);
$search = trim(optional_param('q', '', PARAM_TEXT));
$pagenum = optional_param('page', 0, PARAM_INT);
$perpage = 20;
if (!in_array($state, client::STATES, true)) {
    $state = '';
}

$url = access::get_origin_url('clients', array_filter(['state' => $state, 'q' => $search]));
$access = page::setup($url, 'clients');

$list = client_manager::get_list(
    ['state' => $state, 'search' => $search, 'hiderevoked' => true],
    $pagenum,
    $perpage
);
$rows = [];
foreach ($list['clients'] as $item) {
    /** @var client $client */
    $client = $item->client;
    $rows[] = [
        'id' => (int)$client->get('id'),
        'name' => $client->get_plain_name(),
        'url' => $client->get('url'),
        'state' => $item->state,
        'scope' => $client->get('scope'),
        'visiblecount' => (int)$item->sees,
        'lastaccess' => (int)$item->lastaccess,
        'expires' => (int)$item->timeexpires,
        'launches30' => $item->launches,
    ];
}

$content = new clients([
    'clients' => $rows,
    'counts' => client_manager::count_by_state(),
    'filter' => $state,
    'search' => $search,
    'offercount' => $list['clients'] ? (int)$list['clients'][0]->offer : count(course_readiness::get_offered_course_ids()),
    'urls' => [
        'page' => $url,
        'client' => new moodle_url('/local/tresipuntmarket/panel/origin_client.php'),
        'new' => new moodle_url('/local/tresipuntmarket/panel/origin_client_new.php'),
        'action' => new moodle_url('/local/tresipuntmarket/panel/origin_client.php', ['returnto' => 'clients']),
    ],
    'sesskey' => sesskey(),
    'pagination' => $OUTPUT->paging_bar($list['total'], $pagenum, $perpage, $url),
    'graceoptions' => array_values(array_filter(client_manager::RENEW_GRACE_OPTIONS)),
    'gracedefault' => client_manager::RENEW_GRACE_DEFAULT,
    // One for the "Renew" of every client of the page: each one can be sent once (single_use).
    'formid' => $rows ? single_use::issue(single_use::RENEW) : '',
]);

echo page::start($access, 'clients');
echo $PAGE->get_renderer('local_tresipuntmarket')->render($content);
echo page::end();
