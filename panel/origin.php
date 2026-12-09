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
 * Catalogue provider › Summary: whether the site is ready to share, the figures and what needs attention.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\setup_step;
use local_tresipuntmarket\local\origin\site_setup;
use local_tresipuntmarket\local\origin\summary as summary_data;
use local_tresipuntmarket\output\origin\page;
use local_tresipuntmarket\output\origin\summary;
use local_tresipuntmarket\output\panel\access;

require_once(__DIR__ . '/../../../config.php');

require_login(null, false);

$url = access::get_origin_url('summary');
$access = page::setup($url, 'summary');

$prepared = site_setup::is_prepared();
$counts = summary_data::get_counts();
$states = $counts['clients'];
$noclients = !array_sum($states) || array_sum($states) === (int)$states[client::STATE_REVOKED];

$content = new summary([
    'prepared' => $prepared,
    'cansetup' => page::can_configure(),
    'missing' => $prepared ? [] : array_map(static fn(setup_step $step) => $step->get_label(), site_setup::get_broken()),
    // The backend gives the clients by state inside "clients" (summary::get_counts()), and the learners of all time.
    'counts' => [
        'active' => (int)$states[client::STATE_ACTIVE],
        'pending' => (int)$states[client::STATE_PENDING],
        'suspended' => (int)$states[client::STATE_SUSPENDED],
        'expired' => (int)$states[client::STATE_EXPIRED],
        'offered' => (int)$counts['offered'],
        'notready' => (int)$counts['notready'],
        'launches30' => $counts['launches'],
        // The learners come from enrol_lti_users, not from the standard log: there is always a figure.
        'learners30' => page::count_recent_learners(),
    ],
    'checked' => \core\di::get(\core\clock::class)->time(),
    // The warnings are only drawn with the site prepared and some client: not worked out otherwise.
    'attention' => $prepared && !$noclients ? summary_data::get_attention() : [],
    'inactivedays' => client_manager::get_inactive_days(),
    'urls' => [
        'setup' => new moodle_url('/local/tresipuntmarket/panel/origin_setup.php'),
        'repair' => new moodle_url('/local/tresipuntmarket/panel/origin_setup.php', ['mode' => 'repair']),
        'newclient' => new moodle_url('/local/tresipuntmarket/panel/origin_client_new.php'),
        'courses' => access::get_origin_url('courses'),
        'health' => access::get_origin_url('health'),
        'client' => new moodle_url('/local/tresipuntmarket/panel/origin_client.php'),
    ],
]);

echo page::start($access, 'summary');
echo $PAGE->get_renderer('local_tresipuntmarket')->render($content);
echo page::end();
