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
 * Catalogue provider: "Prepare this site" and "Review and repair the settings", on their own page (Decision 7), and
 * their result.
 *
 * Without ?mode, the page prepares a site never prepared and repairs one prepared before. The result is drawn in the
 * response of the POST that runs it. Running needs moodle/site:config as well: it changes settings of the whole site.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_tresipuntmarket\form\origin_setup_form;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\course_preparer;
use local_tresipuntmarket\local\origin\course_readiness;
use local_tresipuntmarket\local\origin\setup_options;
use local_tresipuntmarket\local\origin\setup_step;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\local\origin\site_setup;
use local_tresipuntmarket\output\origin\page;
use local_tresipuntmarket\output\origin\setup;
use local_tresipuntmarket\output\origin\setup_result;
use local_tresipuntmarket\output\panel\access;

require_once(__DIR__ . '/../../../config.php');

require_login(null, false);

$mode = optional_param('mode', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);

$prepared = site_setup::get_prepared();
if (!in_array($mode, ['prepare', 'repair'], true)) {
    $mode = $prepared ? 'repair' : 'prepare';
}
$component = 'local_tresipuntmarket';
$url = new moodle_url('/local/tresipuntmarket/panel/origin_setup.php', ['mode' => $mode]);
$access = page::setup($url, 'summary', get_string($mode === 'repair' ? 'origin_setup_repair' : 'origin_setup_prepare', $component));
$output = $PAGE->get_renderer($component);
$cansetup = page::can_configure();
$summaryurl = access::get_origin_url('summary');
$category = share::get_category();
// What was chosen the last time: "Repair" and "Retry what failed" run with it.
$chosen = $prepared->options ?? null;
$result = null;

// Prepare: the category, if none is set yet, and the optional steps, unticked.
$form = null;
if ($mode === 'prepare' && $cansetup) {
    $unpublished = null;
    if ($category) {
        $visible = course_preparer::get_shared_course_ids(true);
        $unpublished = count(array_diff($visible, array_keys(course_readiness::get_instances($visible))));
    }
    $form = new origin_setup_form($url, [
        'category' => $category ? format_string($category->name, true, [
            'context' => context_coursecat::instance((int)$category->id),
        ]) : null,
        'preselect' => (int)get_config($component, share::SETTING_CATEGORY),
        'frameembedding' => empty($CFG->allowframembedding),
        'unpublished' => $unpublished,
    ]);
    if ($form->is_cancelled()) {
        redirect($summaryurl);
    }
    $data = $form->get_data();
    if ($data) {
        $new = ($data->categorymode ?? '') === origin_setup_form::CATEGORY_NEW;
        $result = site_setup::run(new setup_options(
            $new ? 0 : (int)($data->categoryid ?? 0),
            $new ? (string)($data->newcategoryname ?? '') : '',
            !empty($data->frameembedding),
            !empty($data->publishcourses)
        ));
    }
}

// Repair, or "Retry what failed": the steps again, with what was chosen the last time. Publishing the courses is only
// retried after a preparation that asked for it, never in a repair.
if (!$result && in_array($action, ['prepare', 'repair'], true) && data_submitted()) {
    require_sesskey();
    require_capability('moodle/site:config', context_system::instance());
    $result = site_setup::run(new setup_options(
        (int)($category->id ?? ($chosen->categoryid ?? 0)),
        '',
        !empty($chosen->frameembedding),
        $action === 'prepare' && !empty($chosen->publishcourses)
    ));
    $mode = $action;
}

if ($result) {
    $content = new setup_result([
        'mode' => $mode,
        'steps' => array_map(static fn(setup_step $step) => $step->export_for_template($output), $result->get_steps()),
        'hasclients' => client::count_records() > 0,
        'urls' => [
            'summary' => $summaryurl,
            'newclient' => new moodle_url('/local/tresipuntmarket/panel/origin_client_new.php'),
            'retry' => new moodle_url('/local/tresipuntmarket/panel/origin_setup.php'),
        ],
        'sesskey' => sesskey(),
    ]);
} else {
    $steps = site_setup::get_steps();
    if ($mode === 'repair') {
        // The optional steps only count if they were chosen: frame embedding, never the courses to publish.
        $steps = array_filter($steps, static fn(setup_step $step) => !$step->is_optional() ||
            ($step->get_id() === 'frameembedding' && !empty($chosen->frameembedding)));
    }
    $content = new setup([
        'mode' => $mode,
        'cansetup' => $cansetup,
        'steps' => array_values(array_map(static fn(setup_step $step) => $step->export_for_template($output), $steps)),
        'formhtml' => $form ? $form->render() : '',
        'preparedon' => (int)($prepared->time ?? 0),
        'urls' => ['cancel' => $summaryurl, 'action' => $url],
        'sesskey' => sesskey(),
    ]);
}

echo page::start($access, 'summary');
echo $output->render($content);
echo page::end();
