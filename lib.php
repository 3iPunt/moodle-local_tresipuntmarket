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
 * Callbacks of local_tresipuntmarket.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Status checks of tresipuntmarket, listed in Reports > System status and in the Health tab of the panel.
 *
 * @return \core\check\check[]
 */
function local_tresipuntmarket_status_checks(): array {
    return \local_tresipuntmarket\check\manager::get_status_checks();
}

/**
 * Adds the panel to the settings of the category of a tenant, for its administrator (Moodle Workplace).
 *
 * The site administrator reaches the panel from the site administration; a tenant administrator, who cannot,
 * from the category of their tenant, where the panel shows the catalogues open to it and their usage.
 *
 * @param navigation_node $navigation Settings node of the category
 * @param context $context Context of the category
 */
function local_tresipuntmarket_extend_navigation_category_settings($navigation, $context) {
    if (
        !\local_tresipuntmarket\local\catalog\catalog_manager::is_tenancy_available()
        || has_capability('local/tresipuntmarket:managecatalogs', context_system::instance())
    ) {
        return;
    }
    $tenant = \local_tresipuntmarket\output\panel\catalog_source::get_user_tenant();
    if (!$tenant || (int)$tenant[2]->id !== (int)$context->id || !has_capability('local/tresipuntmarket:view', $context)) {
        return;
    }
    $navigation->add(
        get_string('panel_nav_tenant', 'local_tresipuntmarket'),
        new moodle_url('/local/tresipuntmarket/panel/index.php'),
        navigation_node::TYPE_SETTING,
        null,
        'local_tresipuntmarket_panel',
        new pix_icon('i/report', '')
    );
}

/**
 * Adds "Offer in the catalogue" to the menu More of a course, for whoever manages the catalogue provider and can
 * change the course.
 *
 * It runs on every course page: the permission in the course goes first, so most users leave before anything about the
 * provider is read. Nothing before the upgrade that installs the provider: has_capability() with its capability would
 * warn on every course page. In 4.5, 5.1 and 5.3 this callback has no hook that replaces it.
 *
 * @param navigation_node $navigation Settings node of the course
 * @param stdClass $course Course
 * @param context $context Context of the course
 */
function local_tresipuntmarket_extend_navigation_course($navigation, $course, $context) {
    if (
        (int)$course->id === SITEID
        || !has_capability('moodle/course:update', $context)
        || !\local_tresipuntmarket\output\panel\access::can_manage_origin()
    ) {
        return;
    }
    $navigation->add(
        get_string('origin_course_title', 'local_tresipuntmarket'),
        new moodle_url('/local/tresipuntmarket/origin_course.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_tresipuntmarket_offer',
        new pix_icon('i/publish', '')
    );
}

/**
 * Serves the files of the plugin: the logo of each catalogue.
 *
 * The logo is shown on the pages of the catalogue and in the panel, so any logged-in user can get it.
 *
 * @param stdClass $course Course object (the site)
 * @param stdClass|null $cm Course module (not used)
 * @param context $context Context of the file
 * @param string $filearea File area
 * @param array $args Item id and path of the file
 * @param bool $forcedownload Whether the file must be downloaded
 * @param array $options Extra options for send_stored_file()
 * @return bool False if the file is not found; otherwise the file is sent and the script ends
 */
function local_tresipuntmarket_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if ($context->contextlevel !== CONTEXT_SYSTEM || $filearea !== 'cataloglogo') {
        return false;
    }
    require_login(null, false);
    return \local_tresipuntmarket\local\catalog\catalog_manager::serve_logo($args, (bool)$forcedownload, $options);
}
