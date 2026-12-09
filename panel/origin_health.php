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
 * Catalogue provider › Health: the settings of the site and the checks of the provider, each with its fix.
 *
 * The checks run on each visit: "Check now" (POST, with the session key) only loads the page again and says so.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\check\result;
use core\output\notification;
use local_tresipuntmarket\check\manager;
use local_tresipuntmarket\check\origin\site;
use local_tresipuntmarket\local\origin\site_setup;
use local_tresipuntmarket\output\origin\health;
use local_tresipuntmarket\output\origin\page;
use local_tresipuntmarket\output\panel\access;

require_once(__DIR__ . '/../../../config.php');

require_login(null, false);

$component = 'local_tresipuntmarket';
$url = access::get_origin_url('health');
$access = page::setup($url, 'health');

if (optional_param('action', '', PARAM_ALPHA) === 'checknow' && data_submitted()) {
    require_sesskey();
    redirect($url, get_string('origin_health_checked', $component), null, notification::NOTIFY_SUCCESS);
}

// The states of the Check API, in the four of the page.
$states = [
    result::OK => 'ok',
    result::NA => 'ok',
    result::INFO => 'info',
    result::UNKNOWN => 'warning',
    result::WARNING => 'warning',
    result::ERROR => 'error',
    result::CRITICAL => 'error',
];
$siteparts = [];
$sitesummary = '';
$groups = [];
foreach (manager::get_origin_checks() as $check) {
    $result = $check->get_result();
    $state = $states[$result->get_status()] ?? 'info';
    if ($check instanceof site) {
        foreach ($check->get_parts() as $part) {
            $siteparts[] = ['label' => $part['label'], 'ok' => $part['ok']];
        }
        $sitesummary = $state === 'ok' ? '' : $result->get_summary();
        continue;
    }
    $problem = $state === 'error' || $state === 'warning';
    $action = $check->get_action_link();
    $secondary = $check->get_secondary_link();
    $groups[$check->get_group()]['id'] = $check->get_group();
    $groups[$check->get_group()]['checks'][] = [
        'state' => $state,
        'title' => $problem ? $check->get_problem_title() : $check->get_name(),
        'summary' => $result->get_summary(),
        'actionurl' => $action ? $action->url : '',
        'actionlabel' => $action ? (string)$action->text : '',
        'secondaryurl' => $secondary ? $secondary->url : '',
        'secondarylabel' => $secondary ? (string)$secondary->text : '',
        'help' => $problem ? $check->get_help() : '',
    ];
}

$content = new health([
    'checked' => \core\di::get(\core\clock::class)->time(),
    'canchecknow' => true,
    'checknowurl' => $url,
    'sesskey' => sesskey(),
    // Which fix the site offers: "Prepare" the first time, "Review and repair" after.
    'prepared' => site_setup::get_prepared() !== null,
    'cansetup' => page::can_configure(),
    'site' => $siteparts,
    'sitesummary' => $sitesummary,
    'groups' => array_values($groups),
    'urls' => [
        'setup' => new moodle_url('/local/tresipuntmarket/panel/origin_setup.php', ['mode' => 'prepare']),
        'repair' => new moodle_url('/local/tresipuntmarket/panel/origin_setup.php', ['mode' => 'repair']),
        'statusreport' => new moodle_url('/report/status/index.php'),
    ],
]);

echo page::start($access, 'health');
echo $PAGE->get_renderer($component)->render($content);
echo page::end();
