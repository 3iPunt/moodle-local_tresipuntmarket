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
 * Catalogue of the panel: new (choose the provider, then the form), edit, enable, disable and delete.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_tresipuntmarket\form\catalog_form;
use local_tresipuntmarket\output\panel\access;
use local_tresipuntmarket\output\panel\catalog_source;
use local_tresipuntmarket\output\panel\form_header;
use local_tresipuntmarket\output\panel\header;
use local_tresipuntmarket\output\panel\health_summary;
use local_tresipuntmarket\output\panel\providers;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = optional_param('id', 0, PARAM_INT);
$providername = optional_param('provider', '', PARAM_PLUGIN);
$action = optional_param('action', '', PARAM_ALPHA);

require_login(null, false);
$context = context_system::instance();
require_capability('local/tresipuntmarket:managecatalogs', $context);

$component = 'local_tresipuntmarket';
$params = array_filter(['id' => $id, 'provider' => $id ? '' : $providername]);
$url = new moodle_url('/local/tresipuntmarket/panel/catalog.php', $params);
admin_externalpage_setup('local_tresipuntmarket_panel', '', null, $url);
// The header of the panel is the title of the page (Panel-Cabecera): Moodle does not print a second one.
$PAGE->set_heading('');
$PAGE->add_body_class('tpm-panel-page');

$listurl = new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'catalogs']);
$catalog = $id ? catalog_source::get($id) : null;
$access = access::get();
$output = $PAGE->get_renderer($component);

// Enable or disable.
if ($catalog && in_array($action, ['enable', 'disable'], true)) {
    require_sesskey();
    catalog_source::set_enabled($catalog, $action === 'enable');
    health_summary::reset();
    redirect(
        $listurl,
        get_string('panel_catalogs_' . $action . 'd', $component, $catalog->get_formatted_name()),
        null,
        notification::NOTIFY_SUCCESS
    );
}

// Delete, after a confirmation that says how many courses were imported from it.
if ($catalog && $action === 'delete') {
    $name = $catalog->get_formatted_name();
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        catalog_source::delete($catalog);
        health_summary::reset();
        redirect($listurl, get_string('panel_catalogs_deleted', $component, $name), null, notification::NOTIFY_SUCCESS);
    }
    $PAGE->set_title(get_string('panel_delete_title', $component, $name));
    echo $OUTPUT->header();
    echo html_writer::start_div('tpm-panel', ['data-region' => 'tpm-panel']);
    echo $output->render(new header($access, 'catalogs'));
    $imports = catalog_source::count_catalog_imports($catalog);
    $message = $OUTPUT->render_from_template('local_tresipuntmarket/panel_delete', [
        'title' => get_string('panel_delete_title', $component, $name),
        'imports' => $imports ? get_string('panel_delete_imports', $component, $imports) : '',
        'hasimports' => $imports > 0,
    ]);
    $confirm = new single_button(
        new moodle_url($url, ['action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]),
        get_string('panel_delete_confirm', $component),
        'post',
        single_button::BUTTON_DANGER
    );
    echo $OUTPUT->confirm($message, $confirm, $listurl);
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    die;
}

$providerslist = catalog_source::get_providers();

// New catalogue, step 1: choose the provider.
if (!$catalog && !isset($providerslist[$providername])) {
    $PAGE->set_title(get_string('panel_providers_title', $component));
    echo $OUTPUT->header();
    echo html_writer::start_div('tpm-panel', ['data-region' => 'tpm-panel']);
    echo $output->render(new header($access, 'catalogs'));
    echo $output->render(new providers());
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    die;
}

// Step 2, or edit: the form.
$provider = $providerslist[$catalog ? (string)$catalog->get('provider') : $providername] ?? null;
if (!$provider) {
    throw new moodle_exception('invalidprovider', $component, $listurl, s($catalog ? $catalog->get('provider') : $providername));
}
if (!$catalog && !$provider->cancreate) {
    redirect($listurl, get_string('panel_providers_unique', $component, $provider->label), null, notification::NOTIFY_WARNING);
}

$form = new catalog_form($url, [
    'provider' => $provider,
    'catalog' => $catalog,
    'tenants' => catalog_source::get_tenants(),
    'ltitools' => catalog_source::get_lti_tools(),
]);
if ($form->is_cancelled()) {
    redirect($listurl);
}
if ($data = $form->get_catalog_data()) {
    $saved = catalog_source::save($catalog, $data);
    health_summary::reset();
    redirect($listurl, get_string(
        $catalog ? 'panel_catalogs_saved' : 'panel_catalogs_created',
        $component,
        $saved->get_formatted_name()
    ), null, notification::NOTIFY_SUCCESS);
}
if ($catalog && !$form->is_submitted()) {
    $form->set_catalog($catalog);
}

$title = $catalog ? get_string('panel_form_title_edit', $component, $catalog->get_formatted_name()) :
    get_string('panel_form_title_new', $component, $provider->label);
$PAGE->set_title($title);
$PAGE->requires->js_call_amd('local_tresipuntmarket/panel_form', 'init');

echo $OUTPUT->header();
echo html_writer::start_div('tpm-panel', ['data-region' => 'tpm-panel']);
echo $output->render(new header($access, 'catalogs'));
echo $output->render(new form_header($provider, $catalog));
echo html_writer::start_div('tpm-panel-form', ['data-region' => 'tpm-panel-catalog-form']);
$form->display();
echo html_writer::end_div();
echo html_writer::end_div();
echo $OUTPUT->footer();
