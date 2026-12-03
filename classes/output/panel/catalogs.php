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
use moodle_url;

/**
 * Catalogues tab: list with state, usage and actions (Panel-Catalogos), read-only for a tenant (Panel-Inquilino).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalogs implements named_templatable, renderable {
    /** @var access Access of the user. */
    private access $access;

    /**
     * Constructor.
     *
     * @param access $access Access of the user
     */
    public function __construct(access $access) {
        $this->access = $access;
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/panel_catalogs';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_tresipuntmarket';
        $site = $this->access->is_site();
        $catalogs = $this->access->get_catalogs();
        $providers = catalog_source::get_providers();
        $tenants = catalog_source::get_tenants();
        $usage = catalog_source::get_usage_by_catalog(0, $this->access->categoryids);
        $health = $site ? health_summary::get() : null;
        $dateformat = get_string('strftimedatetimeshort', 'core_langconfig');
        $counts = ['all' => 0, 'ok' => 0, 'error' => 0, 'off' => 0];
        // The list shows the icon of the kind of provider (Panel-Logo), not the logo of each catalogue: no logo is
        // read. A catalogue whose connector is no longer installed gets the icon of the plugin.
        $fallbackicon = $output->image_url('icon', $component)->out(false);
        // For the scope of the site view, tenants: one query for the whole list, not one per row.
        if ($site) {
            catalog_source::preload_tenants($catalogs);
        }

        $rows = [];
        foreach ($catalogs as $id => $catalog) {
            $providername = (string)$catalog->get('provider');
            $provider = $providers[$providername] ?? null;
            $enabled = (bool)$catalog->get('enabled');
            $catalogstate = $health['catalogs'][$id]['state'] ?? health_summary::OK;
            $problems = $health['catalogs'][$id]['problems'] ?? 0;
            if (!$enabled) {
                $status = 'off';
            } else if (in_array($catalogstate, [health_summary::ERROR, health_summary::WARNING], true)) {
                $status = 'error';
            } else {
                $status = 'ok';
            }
            $counts['all']++;
            $counts[$status]++;

            $use = $usage[$id] ?? null;
            $timetested = (int)$catalog->get('timelasttest');
            $name = format_string($catalog->get('name'));
            $rows[] = [
                'id' => $id,
                'name' => $name,
                // As the catalogue shows it (HTML with {limit}, {name} and {site} replaced), in plain text.
                'description' => trim(preg_replace('/\s+/u', ' ', html_entity_decode(
                    strip_tags(str_replace('<', ' <', $catalog->get_formatted_description())),
                    ENT_QUOTES | ENT_HTML5,
                    'UTF-8'
                ))),
                'iconurl' => ($provider->iconurl ?? '') ?: $fallbackicon,
                'providerlabel' => $provider->label ?? $providername,
                'account' => catalog_source::get_account($catalog, $provider),
                'scope' => $site ? catalog_source::get_scope_text($catalog, $tenants) :
                    ((string)$catalog->get('scope') === 'tenants' ? get_string('panel_scope_yours', $component) :
                        get_string('panel_scope_all', $component)),
                'status' => $status,
                'isok' => $status === 'ok',
                'iserror' => $status === 'error',
                'isoff' => $status === 'off',
                'statuslabel' => get_string('panel_status_' . ($status === 'error' ? 'errors' : ($status === 'off' ? 'disabled' :
                    'enabled')), $component),
                'healthtext' => $status === 'error' ? ($site ? get_string(
                    $problems === 1 ? 'panel_catalogs_health_problems_one' : 'panel_catalogs_health_problems',
                    $component,
                    $problems
                ) : get_string('panel_catalogs_health_tenant', $component)) : '',
                'healthurl' => $site && $status === 'error' ?
                    (new moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'health']))->out(false) : '',
                'courses' => $use->total ?? 0,
                'lastimport' => $use && $use->lasttime ? userdate($use->lasttime, $dateformat) : '',
                'lastcourse' => $use->lastcoursename ?? '',
                'lastcourseurl' => $use && $use->lastcourseid ?
                    (new moodle_url('/course/view.php', ['id' => $use->lastcourseid]))->out(false) : '',
                'tested' => $timetested > 0,
                'lasttest' => $timetested ? userdate($timetested, $dateformat) : '',
                'lasttestok' => $timetested && $catalog->get('lasttestok'),
                'lasttestfailed' => $timetested && !$catalog->get('lasttestok'),
                'editurl' => (new moodle_url('/local/tresipuntmarket/panel/catalog.php', ['id' => $id]))->out(false),
                'searchurl' => (new moodle_url('/local/tresipuntmarket/catalog.php', ['id' => $id]))->out(false),
                'toggleurl' => (new moodle_url(
                    '/local/tresipuntmarket/panel/catalog.php',
                    ['id' => $id, 'action' => $enabled ? 'disable' : 'enable', 'sesskey' => sesskey()]
                ))->out(false),
                'togglelabel' => get_string($enabled ? 'panel_catalogs_disable' : 'panel_catalogs_enable', $component),
                'deleteurl' => (new moodle_url(
                    '/local/tresipuntmarket/panel/catalog.php',
                    ['id' => $id, 'action' => 'delete']
                ))->out(false),
                // For the warning before deleting, which only the site view offers: there the usage has no category
                // filter, so its total is every import of the catalogue and no other query is needed.
                'imports' => $site ? ($use->total ?? 0) : 0,
            ];
        }

        $chips = [];
        foreach (
            ['all' => 'panel_catalogs_filter_all', 'ok' => 'panel_catalogs_filter_ok',
                'error' => 'panel_catalogs_filter_error', 'off' => 'panel_catalogs_filter_off'] as $key => $string
        ) {
            $chips[] = ['key' => $key, 'label' => get_string($string, $component), 'count' => $counts[$key],
                'active' => $key === 'all'];
        }

        return [
            'site' => $site,
            'tenant' => !$site,
            'workplace' => !empty($tenants) || !$site,
            'intro' => $site ? get_string('panel_catalogs_intro', $component) :
                get_string('panel_catalogs_intro_tenant', $component, $this->access->tenantname),
            'scopelabel' => get_string($site ? 'panel_catalogs_scope' : 'panel_catalogs_scope_tenant', $component),
            'courseslabel' => get_string($site ? 'panel_catalogs_courses' : 'panel_catalogs_courses_tenant', $component),
            'createurl' => (new moodle_url('/local/tresipuntmarket/panel/catalog.php'))->out(false),
            'cancreate' => $site && !empty($providers),
            'hascatalogs' => !empty($rows),
            // With no catalogue the site administrator gets the guide instead of the list (Panel-Catalogos-vacio);
            // with some, the guide opens from "How does it work?" (Panel-Catalogos-ayuda). A tenant cannot create.
            'nocatalogs' => empty($rows) && !$site,
            'showguide' => empty($rows) && $site,
            'hashelp' => !empty($rows) && $site,
            'guide' => $site ? (new guide())->export_for_template($output) : null,
            'catalogs' => $rows,
            'chips' => $chips,
        ];
    }
}
