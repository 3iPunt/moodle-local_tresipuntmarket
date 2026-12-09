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
 * Catalogue provider › Settings: the admin settings page local_tresipuntmarket_origin_settings, saved as Moodle saves
 * it in the site administration, with the warning when the shared category changes and the preview of the identity.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\course_readiness;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\local\origin\site_setup;
use local_tresipuntmarket\output\origin\page;
use local_tresipuntmarket\output\origin\settings;
use local_tresipuntmarket\output\panel\access;

require_once(__DIR__ . '/../../../config.php');

require_login(null, false);

$component = 'local_tresipuntmarket';
$url = access::get_origin_url('settings');
$access = page::setup($url, 'settings');

$adminroot = admin_get_root();
$settingspage = $adminroot->locate('local_tresipuntmarket_origin_settings', true);
if (!$settingspage || !$settingspage->check_access()) {
    throw new required_capability_exception(context_system::instance(), 'moodle/site:config', 'nopermissions', '');
}
$errormsg = '';
$data = data_submitted();
if ($data && confirm_sesskey() && ($data->action ?? '') === 'save-settings') {
    $count = admin_write_settings($data);
    if (empty($adminroot->errors)) {
        redirect($url, $count ? get_string('changessaved') : null, null, notification::NOTIFY_SUCCESS);
    }
    $errormsg = get_string('errorwithsettings', 'admin');
    $settingspage = $adminroot->locate('local_tresipuntmarket_origin_settings', true);
}

$categoryid = (int)get_config($component, share::SETTING_CATEGORY);
$category = share::get_category();
$states = client_manager::count_by_state();
$logo = $OUTPUT->get_compact_logo_url();

$content = new settings([
    'settingshtml' => $OUTPUT->render_from_template('core_admin/settings', [
        'actionurl' => $url->out(false),
        // The template of Moodle only posts action=save-settings along with some parameter of the page.
        'params' => [['name' => 'save', 'value' => 1]],
        'sesskey' => sesskey(),
        'return' => '',
        'title' => null,
        'settings' => $settingspage->output_html(),
        'showsave' => $settingspage->show_save(),
    ]),
    'identity' => (array)site_setup::get_identity(),
    'logourl' => $logo ? $logo->out(false) : $OUTPUT->image_url('icon', $component)->out(false),
    'impact' => [
        'categoryid' => $categoryid,
        'categoryname' => $category ? page::plain($category->name, context_coursecat::instance((int)$category->id)) : '',
        'activeclients' => (int)$states[client::STATE_ACTIVE],
        'offered' => count(course_readiness::get_offered_course_ids()),
        // Asked only when the web service is installed: until the upgrade registers it, there is no warning.
        'enabled' => $DB->record_exists('external_functions', ['name' => 'local_tresipuntmarket_origin_category_impact']),
    ],
]);

$PAGE->requires->js_call_amd('core_form/changechecker', 'watchFormById', ['adminsettings']);
if ($settingspage->has_dependencies()) {
    $PAGE->requires->js_call_amd(
        'core/showhidesettings',
        'init',
        [['dependencies' => $settingspage->get_dependencies_for_javascript()]]
    );
}

echo page::start($access, 'settings');
if ($errormsg !== '') {
    echo $OUTPUT->notification($errormsg);
}
echo $PAGE->get_renderer($component)->render($content);
echo page::end();
