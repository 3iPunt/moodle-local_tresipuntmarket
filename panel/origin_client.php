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
 * Catalogue provider › record of a client: access, what it can see, LTI connection and activity, and its actions.
 *
 * Every action goes by POST with the session key: suspend=<id>, reactivate=<id>, regenerate=<id>, and action=revoke
 * (with the name typed), action=renew (with the grace and the id of single use of its form) and action=scope. "Renew"
 * draws the new kit in the response of its POST, and reloading it does not renew again (single_use); the others
 * redirect, to the list with returnto=clients. Without JavaScript, ?confirm=renew|revoke draws the confirmation as a
 * page.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\site_setup;
use local_tresipuntmarket\output\origin\client as client_record;
use local_tresipuntmarket\output\origin\confirm;
use local_tresipuntmarket\output\origin\helper;
use local_tresipuntmarket\output\origin\kit;
use local_tresipuntmarket\output\origin\page;
use local_tresipuntmarket\output\origin\single_use;
use local_tresipuntmarket\output\panel\access;

require_once(__DIR__ . '/../../../config.php');

require_login(null, false);

$component = 'local_tresipuntmarket';
$suspend = optional_param('suspend', 0, PARAM_INT);
$reactivate = optional_param('reactivate', 0, PARAM_INT);
$regenerate = optional_param('regenerate', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$id = $suspend ?: ($reactivate ?: ($regenerate ?: required_param('id', PARAM_INT)));
$section = optional_param('section', 'access', PARAM_ALPHA);
$confirmtype = optional_param('confirm', '', PARAM_ALPHA);
$returnto = optional_param('returnto', '', PARAM_ALPHA);
if (!in_array($section, client_record::SECTIONS, true)) {
    $section = 'access';
}

$url = new moodle_url('/local/tresipuntmarket/panel/origin_client.php', ['id' => $id, 'section' => $section]);
$access = page::setup(new moodle_url($url), 'clients');
$client = client_manager::get($id);
// Plain text for the templates, which escape it; escaped for the notices and the HTML written here.
$name = $client->get_plain_name();
$namehtml = s($name);
$PAGE->set_title($name . moodle_page::TITLE_SEPARATOR . $PAGE->title);
$output = $PAGE->get_renderer($component);
$listurl = access::get_origin_url('clients');
$back = $returnto === 'clients' ? $listurl : $url;

// Short actions: they change the state and go back.
$short = ['suspend' => $suspend, 'reactivate' => $reactivate, 'regenerate' => $regenerate];
foreach ($short as $verb => $value) {
    if (!$value) {
        continue;
    }
    require_sesskey();
    $target = $back;
    try {
        if ($verb === 'suspend') {
            client_manager::suspend($client);
        } else if ($verb === 'reactivate') {
            client_manager::reactivate($client);
        } else {
            client_manager::regenerate_registration($client);
            $target = new moodle_url($url, ['section' => 'lti']);
        }
    } catch (moodle_exception $e) {
        redirect($target, s($e->getMessage()), null, notification::NOTIFY_ERROR);
    }
    redirect($target, get_string('origin_client_done_' . $verb, $component, $namehtml), null, notification::NOTIFY_SUCCESS);
}

// Revoke, only with the name of the client typed, as the confirmation asks for it.
if ($action === 'revoke') {
    require_sesskey();
    $typed = trim(optional_param('confirmname', '', PARAM_TEXT));
    if ($typed === '' || ($typed !== $name && $typed !== trim((string)$client->get('name')))) {
        redirect(
            new moodle_url($url, ['confirm' => 'revoke']),
            get_string('origin_confirm_revoke_mismatch', $component),
            null,
            notification::NOTIFY_ERROR
        );
    }
    client_manager::revoke($client);
    redirect($back, get_string('origin_client_done_revoke', $component, $namehtml), null, notification::NOTIFY_SUCCESS);
}

// What it can see: the boxes of the tree turn into the rules of the selection.
if ($action === 'scope') {
    require_sesskey();
    $scope = optional_param('scope', client::SCOPE_ALL, PARAM_ALPHA) === client::SCOPE_SELECTION ?
        client::SCOPE_SELECTION : client::SCOPE_ALL;
    $rules = $scope === client::SCOPE_SELECTION ? page::get_scope_rules(
        page::get_offer_tree(),
        optional_param_array('cat', [], PARAM_INT),
        optional_param_array('course', [], PARAM_INT)
    ) : [];
    $scopeurl = new moodle_url($url, ['section' => 'scope']);
    try {
        client_manager::set_scope($client, $scope, $rules);
    } catch (moodle_exception $e) {
        redirect($scopeurl, s($e->getMessage()), null, notification::NOTIFY_ERROR);
    }
    redirect($scopeurl, get_string('origin_client_done_scope', $component, $namehtml), null, notification::NOTIFY_SUCCESS);
}

// Renew: the new kit, only in the response of this POST, and once per form: reloading it does not renew again.
if ($action === 'renew') {
    require_sesskey();
    $formid = optional_param('formid', '', PARAM_ALPHANUM);
    if (!single_use::is_pending(single_use::RENEW, $formid, $id)) {
        redirect($url, get_string('origin_client_alreadyrenewed', $component, $namehtml), null, notification::NOTIFY_WARNING);
    }
    $gracedays = optional_param('gracemode', 'later', PARAM_ALPHA) === 'now' ? 0 :
        optional_param('gracedays', client_manager::RENEW_GRACE_DEFAULT, PARAM_INT);
    if (!in_array($gracedays, client_manager::RENEW_GRACE_OPTIONS, true)) {
        $gracedays = client_manager::RENEW_GRACE_DEFAULT;
    }
    try {
        $clientkit = client_manager::renew($client, $gracedays);
    } catch (moodle_exception $e) {
        redirect($back, s($e->getMessage()), null, notification::NOTIFY_ERROR);
    }
    single_use::complete(single_use::RENEW, $formid, $id);
    // Never kept by the browser either: "Back" must not draw the token again.
    $PAGE->set_cacheable(false);
    $client = client_manager::get($id);
    $until = (int)$client->get('prevtokenuntil');
    $kitdata = [
        'clientname' => $name,
        'clienturl' => $url,
    ] + $clientkit->export_for_template($output);

    echo page::start($access, 'clients');
    echo html_writer::start_div('tpm-origin tpm-origin-renewed');
    echo html_writer::link($url, $output->pix_icon('t/left', '') . $namehtml, ['class' => 'tpm-origin-back']);
    echo html_writer::div(
        html_writer::span($output->pix_icon('i/checkedcircle', ''), 'tpm-origin-icon-plate') .
        html_writer::div(
            html_writer::tag('strong', get_string('origin_client_renewed_title', $component, $namehtml), [
                'class' => 'tpm-origin-status-title',
            ]) .
            html_writer::div($client->get('prevtokenid') && $until ?
                get_string('origin_client_renewed_grace', $component, helper::datetime($until)) :
                get_string('origin_client_renewed_now', $component), 'tpm-origin-status-desc'),
            'tpm-origin-status-text'
        ),
        'tpm-origin-status tpm-origin-tone-ok',
        ['role' => 'status']
    );
    echo html_writer::tag('section', $output->render(new kit($kitdata)), ['class' => 'tpm-origin-card']);
    echo html_writer::end_div();
    echo page::end();
    die;
}

// Without JavaScript, "Renew" and "Revoke" open their confirmation as a page.
if (in_array($confirmtype, ['renew', 'revoke'], true) && $client->get_state() !== client::STATE_REVOKED) {
    $content = new confirm([
        'type' => $confirmtype,
        'clientid' => $id,
        'clientname' => $name,
        'actionurl' => new moodle_url('/local/tresipuntmarket/panel/origin_client.php'),
        'cancelurl' => $url,
        'sesskey' => sesskey(),
        'graceoptions' => array_values(array_filter(client_manager::RENEW_GRACE_OPTIONS)),
        'gracedefault' => client_manager::RENEW_GRACE_DEFAULT,
        'formid' => $confirmtype === 'renew' ? single_use::issue(single_use::RENEW) : '',
    ]);
    $title = get_string('origin_confirm_' . $confirmtype . '_title', $component, $name);
    echo page::start($access, 'clients');
    echo html_writer::start_div('tpm-origin tpm-origin-confirm-page');
    echo html_writer::tag('h3', s($title), ['class' => 'tpm-panel-h']);
    echo $output->render($content);
    echo html_writer::end_div();
    echo page::end();
    die;
}

// The record, with only the data of the section shown.
$data = [
    'id' => $id,
    'name' => $name,
    'url' => $client->get('url'),
    'contact' => $client->get('contact'),
    'state' => $client->get_state(),
    'section' => $section,
    'urls' => [
        'back' => $listurl,
        'record' => new moodle_url('/local/tresipuntmarket/panel/origin_client.php'),
        'action' => new moodle_url('/local/tresipuntmarket/panel/origin_client.php'),
        'user' => $client->get('userid') ? new moodle_url('/user/profile.php', ['id' => $client->get('userid')]) : '',
        // The audit is a tab of "Your catalogues": only for whoever sees it.
        'audit' => has_capability('local/tresipuntmarket:managecatalogs', context_system::instance()) ?
            new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'audit', 'clientid' => $id]) : '',
        // Changing the IP has no page in this version: the record shows it, and renewing keeps it.
        'editip' => '',
    ],
    'sesskey' => sesskey(),
    'graceoptions' => array_values(array_filter(client_manager::RENEW_GRACE_OPTIONS)),
    'gracedefault' => client_manager::RENEW_GRACE_DEFAULT,
    'formid' => $client->get_state() !== client::STATE_REVOKED ? single_use::issue(single_use::RENEW) : '',
];

if ($section === 'access') {
    // The last access is the latest of its token and of the previous one, while it is in its grace.
    $tokenids = array_filter([(int)$client->get('tokenid'), (int)$client->get('prevtokenid')]);
    $tokens = $tokenids ? $DB->get_records_list('external_tokens', 'id', $tokenids, '', 'id, lastaccess') : [];
    $lastaccess = $tokens ? max(array_map(static fn($t) => (int)$t->lastaccess, $tokens)) : 0;
    $user = $client->get('userid') ? core_user::get_user($client->get('userid')) : null;
    $role = site_setup::get_role();
    $data['access'] = [
        'tokenhint' => (string)$client->get('tokenhint'),
        'created' => (int)$client->get('timecreated'),
        'createdby' => page::get_created_by($client),
        'lastaccess' => $lastaccess,
        // The core keeps no IP of the last access of a token.
        'lastip' => '',
        'expires' => (int)$client->get('timeexpires'),
        // The one of the client: it stays when the core deletes an expired token, and renewing keeps it.
        'iprestriction' => (string)$client->get('iprestriction'),
        'username' => $user && !$user->deleted ? fullname($user) : '—',
        'rolename' => $role ? role_get_name($role, context_system::instance(), ROLENAME_ALIAS) : '',
        'usercreated' => (bool)$client->get('usercreated'),
    ];
} else if ($section === 'scope') {
    $data['scope'] = [
        'scope' => $client->get('scope'),
        'tree' => page::get_offer_tree(),
        'rules' => client_manager::get_scope_rules($client),
    ];
} else if ($section === 'lti') {
    $registration = $client->get_registration();
    $registrationurl = $client->get_registration_url();
    $data['lti'] = [
        'complete' => $client->is_registration_complete(),
        'since' => (int)($registration->timemodified ?? 0),
        'created' => (int)($registration->timemodified ?? 0),
        'registrationurl' => $registrationurl && !$client->is_registration_complete() ? $registrationurl->out(false) : null,
    ];
} else {
    // The backend names the figures by what they are (client_manager::get_activity()); the record, by their period.
    $activity = client_manager::get_activity($client);
    $data['activity'] = [
        'lastaccess' => (int)$activity['lastaccess'],
        'lastip' => '',
        'launches30' => $activity['launches'],
        'learners30' => (int)$activity['learnersrecent'],
        'learnerstotal' => (int)$activity['learners'],
        'weeks' => array_map(static fn(array $week) => [
            'start' => (int)$week['start'],
            'count' => (int)$week['launches'],
        ], $activity['weeks'] ?? []),
        'top' => array_map(static fn(array $course) => [
            'name' => (string)$course['name'],
            'count' => (int)$course['launches'],
        ], $activity['courses'] ?? []),
    ];
}

echo page::start($access, 'clients');
echo $output->render(new client_record($data));
echo page::end();
