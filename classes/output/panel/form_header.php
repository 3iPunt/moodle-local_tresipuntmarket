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

namespace local_tresipuntmarket\output\panel;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use local_tresipuntmarket\local\catalog\catalog;
use moodle_url;
use stdClass;

/**
 * Title of the catalogue form: back to the list, logo, name and, for a new one, the step (Panel-Form).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class form_header implements named_templatable, renderable {
    /** @var stdClass Provider. */
    private stdClass $provider;

    /** @var catalog|null Catalogue being edited, null for a new one. */
    private ?catalog $catalog;

    /**
     * Constructor.
     *
     * @param stdClass $provider Provider, from catalog_source::get_providers()
     * @param catalog|null $catalog Catalogue being edited, null for a new one
     */
    public function __construct(stdClass $provider, ?catalog $catalog) {
        $this->provider = $provider;
        $this->catalog = $catalog;
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/panel_form_header';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_tresipuntmarket';
        $new = $this->catalog === null;
        return [
            'backurl' => (new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'catalogs']))->out(false),
            // The icon of the kind of provider, as in the canvas (Panel-Form): the logo of the catalogue is a field below.
            'iconurl' => ($this->provider->iconurl ?? '') ?: $output->image_url('icon', $component)->out(false),
            'title' => $new ? get_string('panel_form_title_new', $component, $this->provider->label) :
                get_string('panel_form_title_edit', $component, format_string($this->catalog->get('name'))),
            'isnew' => $new,
            'providerlabel' => $this->provider->label,
            'changeurl' => (new moodle_url('/local/tresipuntmarket/panel/catalog.php'))->out(false),
        ];
    }
}
