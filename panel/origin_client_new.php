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
 * Catalogue provider › New client: who it is, its access and, in the response of the POST that creates it, its kit.
 *
 * The token only exists in that response: it is never kept in the session, a cache or a URL, and reloading the page
 * does not show it again nor create another client (the form can be sent once, single_use). Using an existing user as
 * the service user asks for moodle/site:config as well.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_tresipuntmarket\form\origin_client_form;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\course_readiness;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\local\origin\site_setup;
use local_tresipuntmarket\output\origin\client_wizard;
use local_tresipuntmarket\output\origin\page;
use local_tresipuntmarket\output\origin\single_use;
use local_tresipuntmarket\output\panel\access;

require_once(__DIR__ . '/../../../config.php');

require_login(null, false);

$component = 'local_tresipuntmarket';
$url = new moodle_url('/local/tresipuntmarket/panel/origin_client_new.php');
$access = page::setup($url, 'clients', get_string('origin_wizard_title', $component));
$listurl = access::get_origin_url('clients');
$output = $PAGE->get_renderer($component);
$warndays = client_manager::get_expiry_warn_days() ?: client_manager::EXPIRYWARN_DEFAULT;

$form = new origin_client_form($url, [
    'offercount' => count(course_readiness::get_offered_course_ids()),
    'defaultexpiry' => client_manager::get_default_expiry(),
    'expirywarn' => $warndays,
    // An existing user asks for moodle/site:config (client_manager::create()), and the search of users of Moodle for
    // moodle/user:viewalldetails (core_user_search_identity).
    'canpickuser' => has_capability('moodle/site:config', context_system::instance()) &&
        has_capability('moodle/user:viewalldetails', context_system::instance()),
]);
if ($form->is_cancelled()) {
    redirect($listurl);
}
if (!$form->is_submitted()) {
    $form->set_data(['formid' => single_use::issue(single_use::NEW_CLIENT)]);
}

$step = 1;
$kit = null;
$error = '';
$data = $form->get_data();
if ($data && !single_use::is_pending(single_use::NEW_CLIENT, (string)($data->formid ?? ''))) {
    // Sent again, by reloading the page that drew the kit: the client exists, and its token is never shown again.
    redirect($listurl, get_string('origin_client_alreadycreated', $component), null, notification::NOTIFY_WARNING);
}
if ($data) {
    try {
        $clientkit = client_manager::create((object)[
            'name' => $data->name,
            'url' => $data->url ?? '',
            'contact' => $data->contact ?? '',
            'usermode' => $data->usermode ?? client_manager::USERMODE_NEW,
            'userid' => (int)($data->userid ?? 0),
            'expirymonths' => (int)$data->expirymonths,
            'iprestriction' => !empty($data->iprestrict) ? (string)$data->iprestriction : '',
            'scope' => $data->scope ?? client::SCOPE_ALL,
        ]);
        single_use::complete(single_use::NEW_CLIENT, (string)$data->formid);
        // Never kept by the browser either: "Back" must not draw the token again.
        $PAGE->set_cacheable(false);
        // The client just created by this user with this name: the kit does not carry its id.
        $created = client::get_records_select(
            'name = :name AND usermodified = :userid',
            ['name' => trim((string)$data->name), 'userid' => $USER->id],
            'id DESC',
            '*',
            0,
            1
        );
        $created = reset($created);
        $kit = [
            'clientname' => $created ? $created->get_plain_name() :
                share::format_plain(trim((string)$data->name), context_system::instance()),
            'clienturl' => $created ? new moodle_url('/local/tresipuntmarket/panel/origin_client.php', [
                'id' => $created->get('id'),
            ]) : '',
        ] + $clientkit->export_for_template($output);
        $step = 3;
    } catch (moodle_exception $e) {
        // Nothing was created (client_manager::create() runs in a transaction): the form again, on its second step.
        $error = $e->getMessage();
        $step = 2;
    }
}

$content = new client_wizard([
    'step' => $step,
    'formhtml' => $step < 3 ? $form->render() : '',
    'expiryoptions' => client_wizard::EXPIRY_OPTIONS,
    'expirywarn' => $warndays,
    'urls' => ['back' => $listurl],
    'kit' => $kit,
]);

echo page::start($access, 'clients');
if ($step < 3 && !site_setup::get_role()) {
    $setuplink = html_writer::link(
        new moodle_url('/local/tresipuntmarket/panel/origin_setup.php'),
        get_string('origin_setup_prepare', $component)
    );
    echo $OUTPUT->notification(get_string('origin_client_norole', $component) . ' ' . $setuplink, notification::NOTIFY_WARNING);
}
if ($error !== '') {
    echo $OUTPUT->notification(s($error), notification::NOTIFY_ERROR);
}
echo $output->render($content);
echo page::end();
