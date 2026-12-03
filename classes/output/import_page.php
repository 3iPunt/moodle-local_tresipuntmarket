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

namespace local_tresipuntmarket\output;

use core_course_category;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\manager;
use renderer_base;
use stdClass;

/**
 * Import page renderable: step 1 for every course, step 2 course by course.
 *
 * Step 1 is plain markup driven by the page JS, not a moodleform: nothing is submitted, the
 * choices travel to the deploy page in browser storage.
 *
 * @package    local_tresipuntmarket
 * @copyright  2025 3ipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_page implements \renderable, \templatable {
    /** @var catalog */
    private catalog $catalog;

    /**
     * Constructor.
     *
     * @param catalog $catalog
     */
    public function __construct(catalog $catalog) {
        $this->catalog = $catalog;
    }

    /**
     * Export data for mustache template.
     *
     * @param renderer_base $output
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        $id = (int)$this->catalog->get('id');
        $limit = max(0, (int)get_config('local_tresipuntmarket', 'limit'));

        $data = new stdClass();
        $data->catalogid = $id;
        $data->name = $this->catalog->get_formatted_name();
        $data->tresipuntlogo = $output->image_url('tresipunt_logo', 'local_tresipuntmarket')->out(false);
        // The same header as the catalogue: its logo, its name (if it shows it) and its description.
        $data->instep = true;
        $data->showname = (bool)$this->catalog->get('showname');
        $data->logourl = catalog_theme::logo_url($this->catalog);
        $data->description = $this->catalog->get_formatted_description();
        $data->style = catalog_theme::style($this->catalog);
        $data->backurl = catalog_pages::search_url($id)->out(false);
        $data->deployurl = catalog_pages::deploy_url($id)->out(false);
        $data->steptext = get_string('step_of', 'local_tresipuntmarket', ['step' => 2, 'total' => 3]);
        $data->emptydesc = $limit > 0
            ? get_string('import_empty_desc', 'local_tresipuntmarket', $limit)
            : get_string('import_empty_desc_nolimit', 'local_tresipuntmarket');

        // Only categories where the person can create courses: in Workplace, those of their tenant.
        $data->categories = [];
        foreach (core_course_category::make_categories_list('moodle/course:create') as $categoryid => $name) {
            $data->categories[] = ['value' => (int)$categoryid, 'label' => $name];
        }

        // A connector that only creates single activity courses (one remote course, one activity) has no type or
        // format to choose: the rows stay in the page for its script, hidden.
        $classname = catalog_manager::get_provider_class((string)$this->catalog->get('provider'));
        $data->singleonly = !in_array('multi', $classname::get_import_types(), true);

        // Already limited to the formats the deploy accepts.
        $data->formats = manager::get_available_formats();
        $data->hasformats = !empty($data->formats);
        $data->formats_json = json_encode($data->formats, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $data;
    }
}
