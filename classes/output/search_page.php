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
use local_tresipuntmarket\local\catalog\catalog_manager;
use renderer_base;
use stdClass;

/**
 * Search page of a catalogue.
 *
 * The page arrives with its frame, the selection drawer and placeholder cards: the results, the
 * filter options and the counters come from the search service.
 *
 * @package    local_tresipuntmarket
 * @copyright  2025 3ipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_page implements \renderable, \templatable {
    /** @var int Placeholder cards while the first page loads. */
    private const SKELETONS = 6;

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
        $data->showname = (bool)$this->catalog->get('showname');
        $data->logourl = catalog_theme::logo_url($this->catalog);
        // The header says what the catalogue offers, as its administrator wrote it; the generic text otherwise.
        $data->description = $this->catalog->get_formatted_description();
        if ($data->description === '') {
            $data->description = $limit > 0 ? get_string('catalog_desc', 'local_tresipuntmarket', $limit)
                : get_string('catalog_desc_nolimit', 'local_tresipuntmarket');
        }
        $data->style = catalog_theme::style($this->catalog);
        $data->limit = $limit;
        $data->haslimit = $limit > 0;
        $data->oflimit = $limit > 0 ? get_string('of_limit', 'local_tresipuntmarket', $limit) : '';
        $data->importurl = catalog_pages::import_url($id)->out(false);
        // With one catalogue the portal opens it again: the error of the search would link to itself.
        $data->indexurl = count(catalog_manager::get_visible()) > 1 ? catalog_pages::index_url()->out(false) : '';
        $data->showdetails = catalog_pages::can_manage_catalogs();
        // Administrators fix a broken connection in the catalogue settings.
        $data->reviewurl = $data->showdetails ? catalog_pages::panel_url($id)->out(false) : '';

        // First paint: disabled filters and placeholder cards where the results will go.
        $data->loading = true;
        $data->skeletons = array_fill(0, self::SKELETONS, ['n' => 1]);
        $data->filters = [
            'available' => ['languages' => [], 'categories' => [], 'duration' => ['show' => true]],
            'state' => ['q' => '', 'page' => 1],
        ];
        // The duration filter counts in the browser: "Show 1,804 courses" with the separator of the language.
        $data->thousandssep = get_string('thousandssep', 'langconfig');

        return $data;
    }
}
