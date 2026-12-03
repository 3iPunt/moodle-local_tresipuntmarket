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

use local_tresipuntmarket\local\catalog\catalog;
use renderer_base;
use stdClass;

/**
 * Deploy page renderable.
 *
 * @package    local_tresipuntmarket
 * @copyright  2025 3ipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deploy_page implements \renderable, \templatable {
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
        $data->steptext = get_string('step_of', 'local_tresipuntmarket', ['step' => 3, 'total' => 3]);
        // The selection is used up once the deploy starts: going back means going back to the catalogue.
        $data->backurl = catalog_pages::search_url($id)->out(false);
        // A failed course points administrators to the catalogue settings, where a broken connection is fixed.
        $data->reviewurl = catalog_pages::can_manage_catalogs() ? catalog_pages::panel_url($id)->out(false) : '';

        return $data;
    }
}
