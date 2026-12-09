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

namespace local_tresipuntmarket\check\general;

use action_link;
use context_system;
use core\check\result;
use core_course_category;
use html_writer;
use local_tresipuntmarket\check\base;
use local_tresipuntmarket\local\origin\published_courses;
use local_tresipuntmarket\output\panel\guide;
use moodle_url;
use stdClass;

/**
 * Check: with "Share my courses" on, other sites can read this one as a catalogue.
 *
 * They need web services with REST, the origin service enabled, LTI publishing (enrol_lti and auth_lti), the shared
 * category with some course published as an LTI 1.3 tool, and a user with local/tresipuntmarket:consume and
 * webservice/rest:use for their token. Without frame embedding, it warns: the client sites open each course from a
 * link. "Fix" goes to the first thing missing; the help lists each one with its own link.
 *
 * Since the catalogue provider, the Health of "Your catalogues" no longer lists it: the checks of the provider
 * (check\origin, in Provider › Health) take its place and use its static methods.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class share extends base {
    /** @var string Capability of the user of each client site. */
    public const CAPABILITY = 'local/tresipuntmarket:consume';

    /** @var string Capability the web service asks of the user of a REST token before running any function. */
    public const REST_CAPABILITY = 'webservice/rest:use';

    /** @var string Prefix of the functions of the origin service. */
    private const FUNCTION_PREFIX = 'local_tresipuntmarket_origin_';

    /** @var array[]|null What is missing, in order: each one with error (bool), message, url and label. */
    private ?array $problems = null;

    /**
     * Whether "Share my courses" is on.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (bool)get_config('local_tresipuntmarket', 'share_enabled');
    }

    /**
     * Shared category, if it exists.
     *
     * @return core_course_category|null
     */
    public static function get_category(): ?core_course_category {
        $categoryid = (int)get_config('local_tresipuntmarket', 'share_category');
        return $categoryid ? core_course_category::get($categoryid, IGNORE_MISSING, true) : null;
    }

    /**
     * External service of the origin: the one of this plugin with the origin functions, whatever its name.
     *
     * @return stdClass|null Record with id, name, enabled and restrictedusers
     */
    public static function get_service(): ?stdClass {
        global $DB;
        $like = $DB->sql_like('f.functionname', ':prefix');
        $records = $DB->get_records_sql(
            "SELECT s.id, s.name, s.enabled, s.restrictedusers
               FROM {external_services} s
              WHERE s.component = :component
                AND s.id IN (SELECT f.externalserviceid FROM {external_services_functions} f WHERE {$like})
           ORDER BY s.id",
            ['component' => 'local_tresipuntmarket', 'prefix' => $DB->sql_like_escape(self::FUNCTION_PREFIX) . '%'],
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Courses of the category and its subcategories that other sites can use, as the origin service offers them
     * (published_courses): visible, published as an LTI 1.3 tool at course level and open to enrolment now.
     *
     * @param core_course_category $category Shared category
     * @return int
     */
    public static function count_published_courses(core_course_category $category): int {
        global $DB;
        $path = (string)$DB->get_field('course_categories', 'path', ['id' => $category->id]);
        $shared = (object)['id' => (int)$category->id, 'name' => $category->name, 'path' => $path];
        return (new published_courses($shared))->count();
    }

    /**
     * Users with the capability of the client sites in the system context, and how many of them can also use REST.
     *
     * The same queries however many users there are (the roles of each capability, then one count): the second
     * capability goes in a LEFT JOIN, so one count gives both.
     *
     * @return stdClass With total and withrest (int)
     */
    public static function count_consumers(): stdClass {
        global $DB;
        $system = context_system::instance();
        $consume = get_with_capability_join($system, self::CAPABILITY, 'u.id');
        if ($consume->cannotmatchanyrows) {
            return (object)['total' => 0, 'withrest' => 0];
        }
        // Users with webservice/rest:use, each once (SELECT DISTINCT), so the join does not repeat anyone.
        [$restsql, $restparams] = get_with_capability_sql($system, self::REST_CAPABILITY);
        $counts = $DB->get_record_sql(
            "SELECT COUNT(u.id) AS total, COUNT(r.id) AS withrest
               FROM {user} u
                    {$consume->joins}
          LEFT JOIN ({$restsql}) r ON r.id = u.id
              WHERE {$consume->wheres}",
            array_merge($consume->params, $restparams)
        );
        return (object)['total' => (int)$counts->total, 'withrest' => (int)$counts->withrest];
    }

    /**
     * What is missing for other sites to use this one, in the order to fix it.
     *
     * @return array[]
     */
    private function get_problems(): array {
        global $CFG, $DB;
        if ($this->problems !== null) {
            return $this->problems;
        }
        $component = 'local_tresipuntmarket';
        $problems = [];
        $add = function (string $key, bool $error, moodle_url $url, string $label, $a = null) use (&$problems, $component) {
            $problems[] = ['key' => $key, 'error' => $error, 'message' => get_string('check_share_' . $key, $component, $a),
                'url' => $url, 'label' => get_string($label, $component)];
        };

        if (empty($CFG->enablewebservices)) {
            $url = new moodle_url('/admin/settings.php', ['section' => 'optionalsubsystems'], 'admin-enablewebservices');
            $add('webservices', true, $url, 'panel_fix_enable');
        }
        if (!in_array('rest', explode(',', (string)($CFG->webserviceprotocols ?? '')), true)) {
            $add('rest', true, new moodle_url('/admin/settings.php', ['section' => 'webserviceprotocols']), 'panel_fix_enable');
        }
        $service = self::get_service();
        if (!$service) {
            $add('service_missing', true, new moodle_url('/admin/index.php'), 'panel_fix_upgrade');
        } else if (!$service->enabled) {
            $url = new moodle_url('/admin/webservice/service.php', ['id' => $service->id]);
            $add('service', true, $url, 'panel_fix_enable', format_string($service->name));
        }
        if (!enrol_is_enabled('lti')) {
            $add('enrollti', true, new moodle_url('/admin/settings.php', ['section' => 'manageenrols']), 'panel_fix_enable');
        }
        if (!is_enabled_auth('lti')) {
            $add('authlti', true, new moodle_url('/admin/settings.php', ['section' => 'manageauths']), 'panel_fix_enable');
        }
        $category = self::get_category();
        if (!$category) {
            $add('category', true, guide::get_share_url(), 'panel_fix_category');
        } else if (!self::count_published_courses($category)) {
            $url = new moodle_url('/course/management.php', ['categoryid' => $category->id]);
            $add('courses', false, $url, 'panel_fix_courses', $category->get_formatted_name());
        }
        $system = context_system::instance();
        if (!get_capability_info(self::CAPABILITY) || !get_roles_with_capability(self::CAPABILITY, CAP_ALLOW, $system)) {
            $add('norole', false, new moodle_url('/admin/roles/manage.php'), 'panel_fix_roles', self::CAPABILITY);
        } else {
            $users = self::count_consumers();
            if (!$users->total) {
                $url = new moodle_url('/admin/roles/assign.php', ['contextid' => $system->id]);
                $add('nouser', false, $url, 'panel_fix_assignroles', self::CAPABILITY);
            } else if (!$users->withrest) {
                // The web service refuses their tokens (accessexception) before reaching the origin functions.
                $add('restuse', true, new moodle_url('/admin/roles/manage.php'), 'panel_fix_roles', self::CAPABILITY);
            } else if ($users->withrest < $users->total) {
                $add('restuse_some', false, new moodle_url('/admin/roles/manage.php'), 'panel_fix_roles', (object)[
                    'capability' => self::CAPABILITY,
                    'count' => $users->total - $users->withrest,
                    'total' => $users->total,
                ]);
            }
        }
        $restricted = $service && $service->restrictedusers;
        if ($restricted && !$DB->record_exists('external_services_users', ['externalserviceid' => $service->id])) {
            $url = new moodle_url('/admin/webservice/service_users.php', ['id' => $service->id]);
            $add('authorised', false, $url, 'panel_fix_authorise', format_string($service->name));
        }
        if (empty($CFG->allowframembedding)) {
            // Then enrol_lti answers each launch with an "Open tool" link instead of showing the course in the frame.
            $url = new moodle_url('/admin/settings.php', ['section' => 'httpsecurity'], 'admin-allowframembedding');
            $add('framembedding', false, $url, 'panel_fix_enable');
        }
        $this->problems = $problems;
        return $problems;
    }

    /**
     * Link to the first thing missing.
     *
     * @return action_link|null
     */
    public function get_action_link(): ?action_link {
        $problems = $this->get_problems();
        if (!$problems) {
            return null;
        }
        return new action_link($problems[0]['url'], $problems[0]['label']);
    }

    /**
     * Works out the result.
     *
     * @return result
     */
    protected function compute_result(): result {
        $component = 'local_tresipuntmarket';
        $problems = $this->get_problems();
        if (!$problems) {
            $category = self::get_category();
            return new result(result::OK, get_string('check_share_ok', $component, (object)[
                'courses' => self::count_published_courses($category),
                'category' => $category->get_formatted_name(),
            ]));
        }
        $error = (bool)array_filter(array_column($problems, 'error'));
        return new result(
            $error ? result::ERROR : result::WARNING,
            implode(' ', array_column($problems, 'message')),
            $this->get_help()
        );
    }

    /**
     * Title of the check when it has a problem.
     *
     * @return string
     */
    public function get_problem_title(): string {
        $problems = $this->get_problems();
        $blocking = (bool)array_filter(array_column($problems, 'error'));
        return get_string($blocking ? 'check_share_problem' : 'check_share_problem_incomplete', 'local_tresipuntmarket');
    }

    /**
     * Help to fix the check: what other sites need and each thing missing with its link.
     *
     * @return string HTML
     */
    public function get_help(): string {
        $items = '';
        foreach ($this->get_problems() as $problem) {
            $items .= html_writer::tag('li', $problem['message'] . ' ' . html_writer::link($problem['url'], $problem['label']));
        }
        $help = html_writer::tag('p', get_string('check_share_help', 'local_tresipuntmarket'));
        return $items === '' ? $help : $help . html_writer::tag('ul', $items);
    }
}
