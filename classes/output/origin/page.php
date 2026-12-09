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

namespace local_tresipuntmarket\output\origin;

use context;
use context_course;
use context_system;
use core\clock;
use core\di;
use core\output\notification;
use core_course\customfield\course_handler;
use core_course_category;
use core_user;
use html_writer;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_filter;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\course_readiness;
use local_tresipuntmarket\local\origin\course_result;
use local_tresipuntmarket\local\origin\published_courses;
use local_tresipuntmarket\local\origin\readiness;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\output\panel\access;
use local_tresipuntmarket\output\panel\header;
use moodle_page;
use moodle_url;
use stdClass;

/**
 * What the pages of the catalogue provider share: how they start and end inside the panel, and the data they hand to
 * the renderables of output/origin in the shape each one documents.
 *
 * Joins the backend (local/origin) and the presentation (output/origin): it reads through the backend, and only adds
 * the little the pages need that no class of the backend gives in that shape.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page {
    /** @var string Component of the strings. */
    public const COMPONENT = 'local_tresipuntmarket';

    /** @var string Page of the site administration every page of the provider hangs from (settings.php). */
    public const ADMIN_PAGE = 'local_tresipuntmarket_origin';

    /** @var string Event of a new client, to say who created it. */
    private const EVENT_CLIENT_CREATED = '\\local_tresipuntmarket\\event\\client_created';

    /**
     * Start a page of the provider: login, permission, its page of the site administration and its title.
     *
     * @param moodle_url $url URL of the page
     * @param string $tab Tab of the provider it belongs to (access::ORIGIN_PAGES)
     * @param string $title Title of the page, '' for the name of the tab
     * @return access
     */
    public static function setup(moodle_url $url, string $tab, string $title = ''): access {
        global $CFG, $PAGE;
        require_once($CFG->libdir . '/adminlib.php');

        require_login(null, false);
        // Before admin_externalpage_setup(), so a user without the capability gets "nopermissions" with its name.
        $access = access::get_origin();
        admin_externalpage_setup(self::ADMIN_PAGE, '', null, $url);
        $label = get_string('origin_tab_' . $tab, self::COMPONENT);
        $PAGE->set_title(($title !== '' ? $title . moodle_page::TITLE_SEPARATOR : '') . $label .
            moodle_page::TITLE_SEPARATOR . get_string('origin_nav_origin', self::COMPONENT));
        // The header of the panel is the title of the page (Panel-Cabecera): Moodle does not print a second one.
        $PAGE->set_heading('');
        $PAGE->add_body_class('tpm-panel-page');
        return $access;
    }

    /**
     * Header of Moodle, the start of the panel and its header with the tabs of the provider.
     *
     * @param access $access Access of the user
     * @param string $tab Active tab
     * @return string HTML
     */
    public static function start(access $access, string $tab): string {
        global $OUTPUT, $PAGE;
        return $OUTPUT->header() .
            html_writer::start_div('tpm-panel', ['data-region' => 'tpm-panel', 'data-tab' => 'origin-' . $tab]) .
            $PAGE->get_renderer(self::COMPONENT)->render(new header($access, $tab, access::ROLE_ORIGIN));
    }

    /**
     * End of the panel and footer of Moodle.
     *
     * @return string HTML
     */
    public static function end(): string {
        global $OUTPUT;
        return html_writer::end_div() . $OUTPUT->footer();
    }

    /**
     * Whether the user can change the settings of the whole site: "Prepare", "Repair" and Provider › Settings.
     *
     * @return bool
     */
    public static function can_configure(): bool {
        return has_capability('moodle/site:config', context_system::instance());
    }

    /**
     * A name as plain text for the templates, which escape it (share::format_plain()).
     *
     * Formatted but never decoded: an entity typed in the name ("&lt;img …&gt;") stays as typed, so it does not turn
     * into markup where JavaScript takes the text as HTML (the titles of core/modal). It is also what the user sees and
     * types, to compare them (the name asked for by "Revoke").
     *
     * @param string $text Text as stored, not formatted
     * @param context|null $context Context of the filters; the system one by default
     * @return string
     */
    public static function plain(string $text, ?context $context = null): string {
        return share::format_plain($text, $context ?? context_system::instance());
    }

    /**
     * Learners that came through any client in the last client_manager::ACTIVITY_DAYS days, for the Summary.
     *
     * summary::get_counts() gives the learners of all time; the figure of the Summary says "Last 30 days".
     *
     * @return int
     */
    public static function count_recent_learners(): int {
        global $DB;
        $ids = [];
        foreach (client::get_records_select('ltiregistrationid IS NOT NULL', []) as $client) {
            $ids[] = (int)$client->get('ltiregistrationid');
        }
        if (!$ids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_unique($ids), SQL_PARAMS_NAMED, 'rlreg');
        return (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT lu.userid)
               FROM {enrol_lti_users} lu
               JOIN {enrol_lti_deployment} d ON d.id = lu.ltideploymentid
              WHERE d.platformid {$insql} AND lu.lastaccess >= :since",
            $params + ['since' => di::get(clock::class)->time() - client_manager::ACTIVITY_DAYS * DAYSECS]
        );
    }

    /**
     * Who created a client: the user of its event client_created, or the last one who changed it while nobody has
     * changed it since.
     *
     * @param client $client The client
     * @return string Full name, or "—" when it is not known
     */
    public static function get_created_by(client $client): string {
        global $DB;
        $created = (int)$client->get('timecreated');
        $userid = 0;
        if (client_manager::is_logstore_enabled()) {
            // By the index on the time of the log, around the creation: never a scan of the whole log.
            $userid = (int)$DB->get_field_select(
                'logstore_standard_log',
                'userid',
                'timecreated >= :from AND timecreated <= :to AND eventname = :eventname AND objectid = :objectid',
                [
                    'from' => $created - MINSECS,
                    'to' => $created + MINSECS,
                    'eventname' => self::EVENT_CLIENT_CREATED,
                    'objectid' => (int)$client->get('id'),
                ],
                IGNORE_MULTIPLE
            );
        }
        if (!$userid && (int)$client->get('timemodified') === $created) {
            $userid = (int)$client->get('usermodified');
        }
        $user = $userid ? core_user::get_user($userid) : null;
        return $user && !$user->deleted ? fullname($user) : '—';
    }

    /**
     * Duration of some courses, in minutes, read through the course handler as course_preparer writes it.
     *
     * @param int[] $courseids Courses
     * @return int[] Minutes keyed by course id, for those with a duration above 0
     */
    public static function get_durations(array $courseids): array {
        $courseids = array_values(array_unique(array_filter(array_map('intval', $courseids))));
        if (!$courseids) {
            return [];
        }
        $durations = [];
        foreach (course_handler::create()->get_instances_data($courseids, true) as $courseid => $fields) {
            foreach ($fields as $data) {
                if ($data->get_field()->get('shortname') === published_courses::DURATION_FIELD) {
                    $minutes = (int)round((float)$data->get_value());
                    if ($minutes > 0) {
                        $durations[(int)$courseid] = $minutes;
                    }
                }
            }
        }
        return $durations;
    }

    /**
     * Courses as output/origin/courses and course_page take them.
     *
     * @param stdClass[] $courses Course records (id, fullname, category, lang), keyed by id
     * @param readiness[] $readiness Traffic light of each course (course_readiness::for_courses())
     * @return array[] Keyed by course id
     */
    public static function get_course_items(array $courses, array $readiness): array {
        $durations = self::get_durations(array_keys($courses));
        $items = [];
        foreach ($courses as $courseid => $course) {
            $courseid = (int)$courseid;
            $context = context_course::instance($courseid);
            $state = $readiness[$courseid] ?? null;
            $category = core_course_category::get((int)$course->category, IGNORE_MISSING, true);
            $image = \core_course\external\course_summary_exporter::get_course_image($course);
            $items[$courseid] = [
                'id' => $courseid,
                // Plain text: the templates escape it.
                'fullname' => self::plain($course->fullname, $context),
                'categoryname' => $category ? self::plain($category->name, $category->get_context()) : '',
                'imageurl' => $image ? (string)$image : null,
                'viewurl' => new moodle_url('/course/view.php', ['id' => $courseid]),
                'editurl' => new moodle_url('/course/edit.php', ['id' => $courseid]),
                'blockers' => $state ? $state->get_blockers() : [],
                'warnings' => $state ? $state->get_warnings() : [],
                'offerstate' => $state ? $state->get_offer_state() : readiness::OFFER_NOTOFFERED,
                'visibleto' => 0,
                // The backend counts launches by client, not by course: "—" until it does.
                'launches30' => null,
                'durationminutes' => $durations[$courseid] ?? null,
                'lang' => (string)($course->lang ?? ''),
                // What publishing, offering and withdrawing ask for in the course (course_preparer).
                'canprepare' => has_capability('moodle/course:enrolconfig', $context) &&
                    has_capability('enrol/lti:config', $context),
            ];
        }
        return $items;
    }

    /**
     * Installed languages, for "Prepare".
     *
     * @return string[] Code => name
     */
    public static function get_langs(): array {
        return get_string_manager()->get_list_of_translations();
    }

    /**
     * What "Prepare" posted for some courses, as course_preparer::prepare_many() takes it.
     *
     * The duration and the language that do not change are left out, so preparing a course never asks for the
     * permissions of a change nobody made.
     *
     * @param int[] $courseids Courses
     * @return stdClass[] Keyed by course id
     */
    public static function get_prepare_items(array $courseids): array {
        global $DB;
        $makevisible = optional_param_array('makevisible', [], PARAM_BOOL);
        $hours = optional_param_array('hours', [], PARAM_RAW_TRIMMED);
        $minutes = optional_param_array('minutes', [], PARAM_RAW_TRIMMED);
        $langs = optional_param_array('lang', [], PARAM_SAFEDIR);
        $durations = self::get_durations($courseids);
        $current = $courseids ? $DB->get_records_list('course', 'id', $courseids, '', 'id, lang') : [];

        $items = [];
        foreach ($courseids as $courseid) {
            $data = (object)['publish' => true, 'makevisible' => !empty($makevisible[$courseid])];
            $h = (string)($hours[$courseid] ?? '');
            $m = (string)($minutes[$courseid] ?? '');
            if (($h !== '' || $m !== '') && ($h === '' || ctype_digit($h)) && ($m === '' || ctype_digit($m))) {
                $total = (int)$h * 60 + (int)$m;
                if ($total > 0 && $total !== ($durations[$courseid] ?? null)) {
                    $data->durationminutes = $total;
                }
            }
            if (
                array_key_exists($courseid, $langs) && isset($current[$courseid]) &&
                (string)$langs[$courseid] !== (string)$current[$courseid]->lang
            ) {
                $data->lang = (string)$langs[$courseid];
            }
            $items[$courseid] = $data;
        }
        return $items;
    }

    /**
     * Notice after an action on several courses: how many went well and, of the others, why.
     *
     * @param course_result[] $results Keyed by course id
     * @param string $donekey String of what went well, with the count
     * @return array [message (HTML), type of notification]
     */
    public static function get_results_notice(array $results, string $donekey): array {
        global $DB;
        $done = 0;
        $failed = [];
        foreach ($results as $courseid => $result) {
            if ($result->is_success()) {
                $done++;
            } else {
                $failed[(int)$courseid] = $result->get_error();
            }
        }
        $message = get_string($donekey, self::COMPONENT, $done);
        if (!$failed) {
            return [$message, notification::NOTIFY_SUCCESS];
        }
        $names = $DB->get_records_list('course', 'id', array_keys($failed), '', 'id, fullname');
        $list = [];
        foreach ($failed as $courseid => $error) {
            $name = isset($names[$courseid]) ?
                format_string($names[$courseid]->fullname, true, ['context' => context_course::instance($courseid)]) :
                (string)$courseid;
            $list[] = get_string('origin_courses_failed_item', self::COMPONENT, (object)['name' => $name, 'error' => s($error)]);
        }
        $message .= ' ' . get_string('origin_courses_failed', self::COMPONENT, implode(' ', $list));
        return [$message, $done ? notification::NOTIFY_WARNING : notification::NOTIFY_ERROR];
    }

    /**
     * The shared category with the categories below it that hold courses of the offer, and those courses, as
     * output/origin/client_scope takes it.
     *
     * Names are formatted in the system context (one context per category and course would be a query each), as plain
     * text: the templates escape it.
     *
     * @return array id, name, courses (id and name) and children (the same); empty without a shared category
     */
    public static function get_offer_tree(): array {
        global $DB;
        $shared = share::get_category();
        if (!$shared) {
            return [];
        }
        $system = context_system::instance();
        $like = $DB->sql_like('path', ':sharedpath');
        $categories = $DB->get_records_select(
            'course_categories',
            "id = :sharedid OR {$like}",
            ['sharedid' => (int)$shared->id, 'sharedpath' => $DB->sql_like_escape((string)$shared->path) . '/%'],
            'sortorder',
            'id, name, parent'
        );
        $children = [];
        foreach ($categories as $category) {
            $children[(int)$category->parent][] = (int)$category->id;
        }
        $offered = course_readiness::get_offered_course_ids();
        $courses = [];
        if ($offered) {
            $records = $DB->get_records_list('course', 'id', $offered, 'sortorder', 'id, fullname, category');
            foreach ($records as $course) {
                $courses[(int)$course->category][] = [
                    'id' => (int)$course->id,
                    'name' => self::plain($course->fullname, $system),
                ];
            }
        }
        $build = static function (int $id) use (&$build, $categories, $children, $courses, $system): ?array {
            $nodes = [];
            foreach ($children[$id] ?? [] as $childid) {
                $node = $build($childid);
                if ($node) {
                    $nodes[] = $node;
                }
            }
            $own = $courses[$id] ?? [];
            if (!$own && !$nodes) {
                return null;
            }
            return [
                'id' => $id,
                'name' => self::plain($categories[$id]->name, $system),
                'courses' => $own,
                'children' => $nodes,
            ];
        };
        return $build((int)$shared->id) ?? [
            'id' => (int)$shared->id,
            'name' => self::plain($shared->name, $system),
            'courses' => [],
            'children' => [],
        ];
    }

    /**
     * Rules of a selection from the boxes of "What it can see" (output/origin/client_scope):
     * - a ticked category whose parent is not ticked is included; an unticked one whose parent is ticked, excluded;
     * - a ticked course whose category is not ticked is included; an unticked one whose category is ticked, excluded.
     *
     * The shared category has no box: it counts as ticked when everything right below it is, so a client that sees
     * all of it keeps seeing what is added to it later.
     *
     * @param array $tree get_offer_tree()
     * @param int[] $categoryids Categories ticked (cat[])
     * @param int[] $courseids Courses ticked (course[])
     * @return array[] itemtype, itemid and included, for client_manager::set_scope()
     */
    public static function get_scope_rules(array $tree, array $categoryids, array $courseids): array {
        if (!$tree) {
            return [];
        }
        $cats = array_flip(array_map('intval', $categoryids));
        $courses = array_flip(array_map('intval', $courseids));
        $rules = [];
        $walk = static function (array $node, bool $ticked, bool $parentticked) use (&$walk, &$rules, $cats, $courses): void {
            if ($ticked !== $parentticked) {
                $rules[] = [
                    'itemtype' => client_filter::ITEM_CATEGORY,
                    'itemid' => (int)$node['id'],
                    'included' => $ticked ? client_filter::INCLUDED : client_filter::EXCLUDED,
                ];
            }
            foreach ($node['courses'] as $course) {
                $seen = isset($courses[(int)$course['id']]);
                if ($seen !== $ticked) {
                    $rules[] = [
                        'itemtype' => client_filter::ITEM_COURSE,
                        'itemid' => (int)$course['id'],
                        'included' => $seen ? client_filter::INCLUDED : client_filter::EXCLUDED,
                    ];
                }
            }
            foreach ($node['children'] as $child) {
                $walk($child, isset($cats[(int)$child['id']]), $ticked);
            }
        };
        $roottick = (bool)($tree['children'] || $tree['courses']);
        foreach ($tree['children'] as $child) {
            $roottick = $roottick && isset($cats[(int)$child['id']]);
        }
        foreach ($tree['courses'] as $course) {
            $roottick = $roottick && isset($courses[(int)$course['id']]);
        }
        $walk($tree, $roottick, false);
        return $rules;
    }
}
