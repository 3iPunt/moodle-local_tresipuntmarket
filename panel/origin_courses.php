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
 * Catalogue provider › Offered courses: the courses of the shared category with their traffic light, and Prepare,
 * Offer and Withdraw, one by one or on a selection.
 *
 * Every action goes by POST with the session key: offer=<id>, withdraw=<id>, batch=offer|withdraw with courseids[],
 * and action=prepare with courseids[] and what "Prepare" asks for each course. Only courses of the shared category
 * and its subcategories are touched; each one asks for its own permissions (course_preparer). Without JavaScript,
 * ?prepare=1&id= draws "Prepare" as a page.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_filter;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\course_preparer;
use local_tresipuntmarket\local\origin\course_readiness;
use local_tresipuntmarket\local\origin\readiness;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\output\origin\course_prepare;
use local_tresipuntmarket\output\origin\courses;
use local_tresipuntmarket\output\origin\page;
use local_tresipuntmarket\output\panel\access;

require_once(__DIR__ . '/../../../config.php');

require_login(null, false);

$component = 'local_tresipuntmarket';
$filter = optional_param('filter', '', PARAM_ALPHA);
$search = trim(optional_param('q', '', PARAM_TEXT));
$pagenum = optional_param('page', 0, PARAM_INT);
$prepare = optional_param('prepare', 0, PARAM_BOOL);
$perpage = 20;
if (!in_array($filter, courses::FILTERS, true)) {
    $filter = '';
}

$url = access::get_origin_url('courses', array_filter(['filter' => $filter, 'q' => $search, 'page' => $pagenum]));
$access = page::setup($url, 'courses');
$output = $PAGE->get_renderer($component);
$shared = share::get_category();
$sharedids = course_preparer::get_shared_course_ids();
$inshared = array_flip($sharedids);
$listurl = new moodle_url($url);

// The courses of a POST, only those of the shared category.
$postedids = static fn(array $ids): array => array_values(array_filter(
    array_unique(array_map('intval', $ids)),
    static fn(int $id) => isset($inshared[$id])
));

if (data_submitted()) {
    require_sesskey();
    $offer = optional_param('offer', 0, PARAM_INT);
    $withdraw = optional_param('withdraw', 0, PARAM_INT);
    $batch = optional_param('batch', '', PARAM_ALPHA);
    $courseids = $postedids(optional_param_array('courseids', [], PARAM_INT));

    if (optional_param('action', '', PARAM_ALPHA) === 'prepare') {
        if (!$courseids) {
            redirect($listurl, get_string('origin_courses_selectnone', $component), null, notification::NOTIFY_WARNING);
        }
        [$message, $type] = page::get_results_notice(
            course_preparer::prepare_many(page::get_prepare_items($courseids)),
            'origin_courses_done_prepared'
        );
        redirect($listurl, $message, null, $type);
    }
    if ($offer || $withdraw) {
        $courseid = $offer ?: $withdraw;
        if (!isset($inshared[$courseid])) {
            throw new moodle_exception('origin_course_outside_title', $component);
        }
        try {
            if ($offer) {
                course_preparer::offer($courseid);
            } else {
                course_preparer::withdraw($courseid);
            }
        } catch (moodle_exception $e) {
            // Offering a course that is not published opens "Prepare" (contract of course_preparer::offer()).
            if ($e->errorcode === 'origin_course_notpublished') {
                redirect(
                    new moodle_url($listurl, ['prepare' => 1, 'id' => $courseid]),
                    s($e->getMessage()),
                    null,
                    notification::NOTIFY_INFO
                );
            }
            redirect($listurl, s($e->getMessage()), null, notification::NOTIFY_ERROR);
        }
        $key = $offer ? 'origin_courses_done_offered' : 'origin_courses_done_withdrawn';
        redirect($listurl, get_string($key, $component, 1), null, notification::NOTIFY_SUCCESS);
    }
    if (in_array($batch, ['offer', 'withdraw'], true)) {
        if (!$courseids) {
            redirect($listurl, get_string('origin_courses_selectnone', $component), null, notification::NOTIFY_WARNING);
        }
        $results = $batch === 'offer' ? course_preparer::offer_many($courseids) : course_preparer::withdraw_many($courseids);
        [$message, $type] = page::get_results_notice(
            $results,
            $batch === 'offer' ? 'origin_courses_done_offered' : 'origin_courses_done_withdrawn'
        );
        redirect($listurl, $message, null, $type);
    }
    redirect($listurl);
}

// Prepare one course on a page of its own, for the browsers without JavaScript.
if ($prepare) {
    $courseid = required_param('id', PARAM_INT);
    if (!isset($inshared[$courseid])) {
        throw new moodle_exception('origin_course_outside_title', $component);
    }
    $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname, category, lang', MUST_EXIST);
    $item = page::get_course_items([$courseid => $course], course_readiness::for_courses([$courseid]))[$courseid];
    $content = new course_prepare([
        'courses' => [$item],
        'langs' => page::get_langs(),
        'actionurl' => $listurl,
        'sesskey' => sesskey(),
    ]);
    echo page::start($access, 'courses');
    echo html_writer::start_div('tpm-origin tpm-origin-prepare-page');
    echo html_writer::link(
        $listurl,
        $output->pix_icon('t/left', '') . get_string('origin_tab_courses', $component),
        ['class' => 'tpm-origin-back']
    );
    echo html_writer::tag('h3', s($content->export()['title']), ['class' => 'tpm-panel-h']);
    echo $output->render($content);
    echo html_writer::end_div();
    echo page::end();
    die;
}

// The list: the traffic light of every course of the category, for the counts of the filters.
$readiness = course_readiness::for_courses($sharedids);
$counts = ['all' => count($sharedids), 'offered' => 0, 'notready' => 0, 'withdrawn' => 0];
$matches = [];
foreach ($sharedids as $courseid) {
    $state = $readiness[$courseid] ?? null;
    $offerstate = $state ? $state->get_offer_state() : readiness::OFFER_NOTOFFERED;
    $notready = !$state || $state->get_level() !== readiness::LEVEL_READY;
    $counts['offered'] += $offerstate === readiness::OFFER_OFFERED ? 1 : 0;
    $counts['withdrawn'] += $offerstate === readiness::OFFER_WITHDRAWN ? 1 : 0;
    $counts['notready'] += $notready ? 1 : 0;
    if (
        $filter === '' ||
        ($filter === 'offered' && $offerstate === readiness::OFFER_OFFERED) ||
        ($filter === 'withdrawn' && $offerstate === readiness::OFFER_WITHDRAWN) ||
        ($filter === 'notready' && $notready)
    ) {
        $matches[] = $courseid;
    }
}
if ($search !== '' && $matches) {
    $needle = core_text::strtolower($search);
    $names = $DB->get_records_list('course', 'id', $matches, '', 'id, fullname, shortname');
    $matches = array_values(array_filter($matches, static fn(int $id) => isset($names[$id]) && (
        core_text::strpos(core_text::strtolower($names[$id]->fullname), $needle) !== false ||
        core_text::strpos(core_text::strtolower($names[$id]->shortname), $needle) !== false
    )));
}
$total = count($matches);
$pagenum = max(0, min($pagenum, $total ? intdiv($total - 1, $perpage) : 0));
$pageids = array_slice($matches, $pagenum * $perpage, $perpage);

$items = [];
if ($pageids) {
    $records = $DB->get_records_list('course', 'id', $pageids, '', 'id, fullname, category, lang');
    $ordered = [];
    foreach ($pageids as $courseid) {
        if (isset($records[$courseid])) {
            $ordered[$courseid] = $records[$courseid];
        }
    }
    $items = page::get_course_items($ordered, $readiness);
    foreach (client_filter::count_clients_for_courses($pageids) as $courseid => $seen) {
        if (isset($items[$courseid])) {
            $items[$courseid]['visibleto'] = (int)$seen['visible'];
        }
    }
}

$category = null;
if ($shared) {
    $like = $DB->sql_like('path', ':path');
    $category = [
        'name' => page::plain($shared->name, context_coursecat::instance((int)$shared->id)),
        'subcount' => $DB->count_records_select('course_categories', $like, [
            'path' => $DB->sql_like_escape((string)$shared->path) . '/%',
        ]),
    ];
}
$states = client_manager::count_by_state();
$pageurl = access::get_origin_url('courses', array_filter(['filter' => $filter, 'q' => $search]));

$content = new courses([
    'category' => $category,
    'courses' => array_values($items),
    'activeclients' => (int)$states[client::STATE_ACTIVE],
    'counts' => $counts,
    'filter' => $filter,
    'search' => $search,
    'from' => $total ? $pagenum * $perpage + 1 : 0,
    'to' => $pagenum * $perpage + count($pageids),
    'total' => $total,
    'langs' => page::get_langs(),
    'cansetup' => page::can_configure(),
    'urls' => [
        'page' => $pageurl,
        'action' => $listurl,
        'coursepage' => new moodle_url('/local/tresipuntmarket/origin_course.php'),
        'prepare' => new moodle_url($listurl, ['prepare' => 1]),
        'setup' => new moodle_url('/local/tresipuntmarket/panel/origin_setup.php'),
        'settings' => page::can_configure() ? access::get_origin_url('settings') : '',
    ],
    'sesskey' => sesskey(),
    'pagination' => $OUTPUT->paging_bar($total, $pagenum, $perpage, $pageurl),
]);

echo page::start($access, 'courses');
echo $output->render($content);
echo page::end();
