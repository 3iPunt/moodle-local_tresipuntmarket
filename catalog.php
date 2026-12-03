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
 * Search page of a catalogue: filters, results and the selection of courses to import.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\output\catalog_pages;
use local_tresipuntmarket\output\search_page;

require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);

require_login();
$catalog = catalog_pages::require_catalog($id);
$name = $catalog->get_formatted_name();

$PAGE->set_url(catalog_pages::search_url($id));
$PAGE->set_context(catalog_manager::get_context($catalog));
$PAGE->set_title($name);
$PAGE->navbar->add(get_string('pluginname', 'local_tresipuntmarket'), catalog_pages::index_url());
$PAGE->navbar->add($name);

echo $OUTPUT->header();
echo $OUTPUT->render(new search_page($catalog));
echo $OUTPUT->footer();
