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
 * Portal of Tresipunt Market: choose a catalogue, or open the only one.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\output\catalog_pages;
use local_tresipuntmarket\output\index_page;

require_once(__DIR__ . '/../../config.php');

require_login();

$systemcontext = context_system::instance();
// Enabled catalogues this person can use: in Workplace, those of their tenant.
$catalogs = array_values(catalog_manager::get_visible());
$canmanage = catalog_pages::can_manage_catalogs();

if (!$catalogs && !$canmanage) {
    // Nothing to show: only someone allowed to browse catalogues hears that none is connected. In Workplace a
    // tenant administrator holds :view in the category of their tenant, which is the context of a tenants scope.
    $probe = new catalog(0, (object)['scope' => catalog::SCOPE_TENANTS]);
    require_capability('local/tresipuntmarket:view', catalog_manager::get_context($probe));
}

if (count($catalogs) === 1) {
    redirect(catalog_pages::search_url((int)$catalogs[0]->get('id')));
}

$PAGE->set_url(catalog_pages::index_url());
$PAGE->set_context($systemcontext);
$PAGE->set_title(get_string('pluginname', 'local_tresipuntmarket'));

echo $OUTPUT->header();
echo $OUTPUT->render(new index_page($catalogs, $canmanage));
echo $OUTPUT->footer();
