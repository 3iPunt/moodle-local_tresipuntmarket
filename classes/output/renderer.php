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

use core\exception\moodle_exception;

/**
 * renderers
 *
 * @package    local_tresipuntmarket
 * @copyright  2025 3ipunt  {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends \plugin_renderer_base {
    /**
     * Render
     *
     * @param index_page $page
     * @return bool|string
     * @throws moodle_exception
     */
    public function render_index_page(index_page $page) {
        $data = $page->export_for_template($this);
        return parent::render_from_template("local_tresipuntmarket/index_page", $data);
    }
    /**
     * Search
     *
     * @param search_page $page
     * @return bool|string
     * @throws moodle_exception
     */
    public function render_search_page(search_page $page) {
        $data = $page->export_for_template($this);
        return parent::render_from_template("local_tresipuntmarket/search_page", $data);
    }
    /**
     * Deploy
     *
     * @param deploy_page $page
     * @return bool|string
     * @throws moodle_exception
     */
    public function render_deploy_page(deploy_page $page) {
        $data = $page->export_for_template($this);
        return parent::render_from_template("local_tresipuntmarket/deploy_page", $data);
    }
}
