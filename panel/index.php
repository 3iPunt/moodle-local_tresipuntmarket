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
 * Management panel of tresipuntmarket: health, catalogues, usage, error log, audit and settings.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_reportbuilder\system_report_factory;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\output\panel\access;
use local_tresipuntmarket\output\panel\catalog_source;
use local_tresipuntmarket\output\panel\health_summary;
use local_tresipuntmarket\reportbuilder\local\systemreports;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$tab = optional_param('tab', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHANUMEXT);

require_login(null, false);
// Whoever only manages the catalogue provider has no catalogues to see: the panel opens on the provider.
if (!access::find() && access::can_manage_origin()) {
    redirect(access::get_origin_url('summary'));
}
$access = access::get();
if (!in_array($tab, $access->get_tabs(), true)) {
    $tab = $access->get_default_tab();
}

$component = 'local_tresipuntmarket';
$url = new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => $tab]);
if ($access->is_site()) {
    admin_externalpage_setup('local_tresipuntmarket_panel', '', ['tab' => $tab], $url);
} else {
    $PAGE->set_context($access->context);
    $PAGE->set_url($url);
    $PAGE->set_pagelayout('standard');
}
$PAGE->set_title(get_string('panel_tab_' . $tab, $component) . moodle_page::TITLE_SEPARATOR .
    get_string('panel_title', $component));
// The header of the panel is the title of the page (Panel-Cabecera): Moodle does not print a second one.
$PAGE->set_heading('');
$PAGE->add_body_class('tpm-panel-page');

// Health, "Check now" without JavaScript: test the connection of every active catalogue again, here, one after
// another. With JavaScript the browser tests them through the service, one request per catalogue (panel_health), and
// comes back to "checked" below. The tests may take long: the session is released first, so the other pages of the
// administrator do not wait for them. From then on nothing can be stored in the session, not even the notice, so the
// next request ("checked") gives it.
if ($tab === 'health' && $action === 'checknow' && confirm_sesskey()) {
    \core\session\manager::write_close();
    foreach (catalog_source::get_all() as $catalog) {
        if ($catalog->get('enabled')) {
            catalog_manager::test_connection($catalog);
        }
    }
    redirect(new moodle_url($url, ['action' => 'checked']));
}

// Health, after "Check now": each test saved its result in its catalogue, and the notice counts those results.
if ($tab === 'health' && $action === 'checked') {
    $ok = 0;
    $failed = 0;
    foreach (catalog_source::get_all() as $catalog) {
        if (!$catalog->get('enabled')) {
            continue;
        }
        if ($catalog->get('lasttestok')) {
            $ok++;
        } else {
            $failed++;
        }
    }
    health_summary::reset();
    redirect(
        $url,
        get_string('panel_health_checked', $component, (object)['ok' => $ok, 'failed' => $failed]),
        null,
        $failed ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS
    );
}

// Settings: the settings page of the plugin, saved as Moodle saves it in the site administration.
$errormsg = '';
if ($tab === 'settings') {
    $adminroot = admin_get_root();
    $settingspage = $adminroot->locate('local_tresipuntmarket_settings', true);
    if (!$settingspage || !$settingspage->check_access()) {
        throw new required_capability_exception(context_system::instance(), 'moodle/site:config', 'nopermissions', '');
    }
    $data = data_submitted();
    if ($data && confirm_sesskey() && ($data->action ?? '') === 'save-settings') {
        $count = admin_write_settings($data);
        if (empty($adminroot->errors)) {
            redirect($url, $count ? get_string('changessaved') : null, null, \core\output\notification::NOTIFY_SUCCESS);
        }
        $errormsg = get_string('errorwithsettings', 'admin');
        $settingspage = $adminroot->locate('local_tresipuntmarket_settings', true);
    }
}

// Error log, "Empty the log": the rows its filters show, or all of them without filters. A page asks first; the
// deletion goes by POST with the session key and stays in the audit (errorlog_cleared).
if ($tab === 'errors' && $action === 'clearerrors') {
    $filters = \local_tresipuntmarket\output\panel\errors::get_filters();
    $filtered = (bool)\local_tresipuntmarket\output\panel\errors::get_report_parameters($filters);
    $listurl = new moodle_url($url, \local_tresipuntmarket\output\panel\errors::get_url_parameters($filters));
    if (optional_param('confirm', 0, PARAM_BOOL) && data_submitted() && confirm_sesskey()) {
        $deleted = \local_tresipuntmarket\local\log\error_logger::delete($filters);
        \local_tresipuntmarket\event\errorlog_cleared::create_from_count($deleted, $filtered)->trigger();
        health_summary::reset();
        redirect(
            $url,
            get_string('panel_errors_cleared', $component, $deleted),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    [$where, $params] = \local_tresipuntmarket\local\log\error_logger::get_filter_sql($filters);
    $count = $DB->count_records_select(\local_tresipuntmarket\local\log\error_logger::TABLE, $where, $params);
    $confirmurl = new moodle_url($listurl, ['action' => 'clearerrors', 'confirm' => 1, 'sesskey' => sesskey()]);
    echo $OUTPUT->header();
    echo html_writer::start_div('tpm-panel', ['data-region' => 'tpm-panel', 'data-tab' => $tab]);
    echo $PAGE->get_renderer($component)->render(new \local_tresipuntmarket\output\panel\header($access, $tab));
    echo $OUTPUT->confirm(
        get_string($filtered ? 'panel_errors_clear_confirm_shown' : 'panel_errors_clear_confirm', $component, $count),
        new single_button($confirmurl, get_string('delete'), 'post', single_button::BUTTON_DANGER),
        $listurl
    );
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    die;
}

$output = $PAGE->get_renderer($component);

// Reports go through Report builder; they are built before the header so they can require their JavaScript.
switch ($tab) {
    case 'health':
        $content = new \local_tresipuntmarket\output\panel\health();
        $PAGE->requires->js_call_amd('local_tresipuntmarket/panel_health', 'init');
        break;
    case 'catalogs':
        $content = new \local_tresipuntmarket\output\panel\catalogs($access);
        $PAGE->requires->js_call_amd('local_tresipuntmarket/panel_catalogs', 'init');
        break;
    case 'usage':
        $period = optional_param('period', 'all', PARAM_ALPHANUM);
        $parameters = ['since' => \local_tresipuntmarket\output\panel\usage::get_period_start($period)];
        if (!$access->is_site()) {
            $parameters['tenantcategory'] = (int)$access->context->instanceid;
        }
        $report = system_report_factory::create(systemreports\usage::class, $access->context, '', '', 0, $parameters);
        $content = new \local_tresipuntmarket\output\panel\usage($access, $period, $report->output());
        $PAGE->requires->js_call_amd('local_tresipuntmarket/panel_usage', 'init');
        break;
    case 'errors':
        $filters = \local_tresipuntmarket\output\panel\errors::get_filters();
        $report = system_report_factory::create(
            systemreports\errors::class,
            context_system::instance(),
            '',
            '',
            0,
            \local_tresipuntmarket\output\panel\errors::get_report_parameters($filters)
        );
        $content = new \local_tresipuntmarket\output\panel\errors($report, $filters);
        $PAGE->requires->js_call_amd('local_tresipuntmarket/panel_errors', 'init');
        break;
    case 'audit':
        $filters = \local_tresipuntmarket\output\panel\audit::get_filters();
        $report = system_report_factory::create(
            systemreports\audit::class,
            context_system::instance(),
            '',
            '',
            0,
            \local_tresipuntmarket\output\panel\audit::get_report_parameters($filters)
        );
        $content = new \local_tresipuntmarket\output\panel\audit($report, $filters);
        break;
    case 'settings':
        $content = null;
        break;
}

echo $OUTPUT->header();
echo html_writer::start_div('tpm-panel', ['data-region' => 'tpm-panel', 'data-tab' => $tab]);
echo $output->render(new \local_tresipuntmarket\output\panel\header($access, $tab));

if ($tab === 'settings') {
    if ($errormsg !== '') {
        echo $OUTPUT->notification($errormsg);
    }
    $pageparams = $PAGE->url->params();
    echo $OUTPUT->render_from_template('local_tresipuntmarket/panel_settings', [
        'settingsform' => $OUTPUT->render_from_template('core_admin/settings', [
            'actionurl' => $PAGE->url->out(false),
            'params' => array_map(fn($name) => ['name' => $name, 'value' => $pageparams[$name]], array_keys($pageparams)),
            'sesskey' => sesskey(),
            'return' => '',
            'title' => null,
            'settings' => $settingspage->output_html(),
            'showsave' => $settingspage->show_save(),
        ]),
        'catalogsurl' => (new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'catalogs']))->out(false),
        'brandurl' => $OUTPUT->image_url('tresipunt_logo', $component)->out(false),
        // Contact of the copyright notice and the documentation of the plugin: the README of its public repository.
        'supporturl' => 'mailto:contacte@tresipunt.com',
        'docsurl' => 'https://github.com/3iPunt/moodle-local_tresipuntmarket#readme',
    ]);
    $PAGE->requires->js_call_amd('core_form/changechecker', 'watchFormById', ['adminsettings']);
    if ($settingspage->has_dependencies()) {
        $PAGE->requires->js_call_amd(
            'core/showhidesettings',
            'init',
            [['dependencies' => $settingspage->get_dependencies_for_javascript()]]
        );
    }
} else {
    echo $output->render($content);
}

echo html_writer::end_div();
echo $OUTPUT->footer();
