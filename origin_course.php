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
 * "Offer in the catalogue", in the menu More of a course: its traffic light, Prepare, Offer or Withdraw, and which
 * clients see it. A course outside the shared category says where it is and how to offer it.
 *
 * In the context of the course, outside the panel. It asks for local/tresipuntmarket:manageprovider in the system
 * and moodle/course:update in the course, as the entry of the menu; each action, besides, for its own permissions in
 * the course (course_preparer). Actions by POST with the session key: offer=<id>, withdraw=<id> and action=prepare.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_filter;
use local_tresipuntmarket\local\origin\course_preparer;
use local_tresipuntmarket\local\origin\course_readiness;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\output\origin\course_page;
use local_tresipuntmarket\output\origin\course_prepare;
use local_tresipuntmarket\output\origin\page;
use local_tresipuntmarket\output\panel\access;

require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$prepare = optional_param('prepare', 0, PARAM_BOOL);
$component = 'local_tresipuntmarket';

$course = get_course($id);
require_login($course, false);
$context = context_course::instance($course->id);
if (!access::is_origin_available()) {
    throw new moodle_exception('origin_unavailable', $component);
}
require_capability(access::ORIGIN_CAPABILITY, context_system::instance());
require_capability('moodle/course:update', $context);

$url = new moodle_url('/local/tresipuntmarket/origin_course.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$coursename = format_string($course->fullname, true, ['context' => $context]);
$PAGE->set_title(get_string('origin_course_title', $component) . moodle_page::TITLE_SEPARATOR . $coursename);
$PAGE->set_heading($coursename);
$output = $PAGE->get_renderer($component);
$incategory = course_preparer::is_in_shared_tree($course->id);

if ($incategory && data_submitted()) {
    require_sesskey();
    $offer = optional_param('offer', 0, PARAM_INT);
    $withdraw = optional_param('withdraw', 0, PARAM_INT);
    if (optional_param('action', '', PARAM_ALPHA) === 'prepare') {
        [$message, $type] = page::get_results_notice(
            course_preparer::prepare_many(page::get_prepare_items([(int)$course->id])),
            'origin_courses_done_prepared'
        );
        redirect($url, $message, null, $type);
    }
    if ($offer === (int)$course->id || $withdraw === (int)$course->id) {
        try {
            if ($offer) {
                course_preparer::offer($course->id);
            } else {
                course_preparer::withdraw($course->id);
            }
        } catch (moodle_exception $e) {
            if ($e->errorcode === 'origin_course_notpublished') {
                redirect(new moodle_url($url, ['prepare' => 1]), s($e->getMessage()), null, notification::NOTIFY_INFO);
            }
            redirect($url, s($e->getMessage()), null, notification::NOTIFY_ERROR);
        }
        $key = $offer ? 'origin_courses_done_offered' : 'origin_courses_done_withdrawn';
        redirect($url, get_string($key, $component, 1), null, notification::NOTIFY_SUCCESS);
    }
    redirect($url);
}

$readiness = course_readiness::for_courses([(int)$course->id]);
$item = page::get_course_items([(int)$course->id => $course], $readiness)[(int)$course->id];

// Prepare the course on a page of its own, for the browsers without JavaScript.
if ($incategory && $prepare) {
    $content = new course_prepare([
        'courses' => [$item],
        'langs' => page::get_langs(),
        'actionurl' => $url,
        'sesskey' => sesskey(),
    ]);
    echo $OUTPUT->header();
    echo html_writer::start_div('tpm-panel tpm-origin tpm-origin-prepare-page');
    echo html_writer::tag('h3', s($content->export()['title']), ['class' => 'tpm-panel-h']);
    echo $output->render($content);
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    die;
}

// Since when it is offered: the last change of its publication, the closest the core keeps.
$since = 0;
$instance = isset($readiness[$course->id]) ? $readiness[$course->id]->get_instance() : null;
if ($instance) {
    $enrol = $DB->get_record('enrol', ['id' => $instance->id], 'id, timecreated, timemodified');
    $since = $enrol ? (int)($enrol->timemodified ?: $enrol->timecreated) : 0;
}
$clients = [];
if ($incategory) {
    foreach (client_filter::get_clients_for_course($course->id) as $entry) {
        /** @var client $client */
        $client = $entry->client;
        $clients[] = [
            'name' => $client->get_plain_name(),
            'state' => $entry->state,
            // In its scope: the presentation decides, by the state, whether it sees it now.
            'sees' => $entry->inscope,
            'scope' => $client->get('scope'),
            'url' => new moodle_url('/local/tresipuntmarket/panel/origin_client.php', [
                'id' => $client->get('id'),
                'section' => 'scope',
            ]),
        ];
    }
}
$shared = share::get_category();

$content = new course_page([
    'course' => $item,
    'incategory' => $incategory,
    'sharedname' => $shared ? page::plain($shared->name, context_coursecat::instance((int)$shared->id)) : '',
    'since' => $since,
    'launches30' => null,
    'clients' => $clients,
    'langs' => page::get_langs(),
    'urls' => [
        'action' => $url,
        'courses' => access::get_origin_url('courses'),
        'settings' => page::can_configure() ? access::get_origin_url('settings') : '',
        'prepare' => new moodle_url($url, ['prepare' => 1]),
    ],
    'sesskey' => sesskey(),
]);

echo $OUTPUT->header();
echo $output->render($content);
echo $OUTPUT->footer();
