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

namespace local_tresipuntmarket\local\origin;

use context_system;
use core\clock;
use core\di;
use core_course\customfield\course_handler;
use core_course_category;
use core_customfield\category_controller;
use core_customfield\field_controller;
use local_tresipuntmarket\event\site_prepared;
use local_tresipuntmarket\event\site_repaired;
use moodle_exception;
use moodle_url;
use stdClass;

/**
 * "Prepare this site" and "Review and repair the configuration": what a site needs to offer its courses to other
 * Moodle sites, checked and, when the administrator asks, done.
 *
 * Nothing is done on install: the administrator runs it from the provider, with moodle/site:config. Each step is done
 * only if it is missing, a failure does not stop the others, and the settings of the core are changed through their
 * own API, which logs them in the config changes report of Moodle.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site_setup {
    /** @var string Short name of the role of the client sites. */
    public const ROLE_SHORTNAME = 'tresipuntmarket_client';

    /** @var string[] What the role allows: read the catalogue, and call it by REST (the web service asks for both). */
    public const ROLE_CAPABILITIES = [share::CAPABILITY, 'webservice/rest:use'];

    /** @var string Setting: JSON with when the site was last prepared or repaired, by whom and with which options. */
    public const SETTING_PREPARED = 'origin_prepared';

    /** @var string Setting: name of the provider, for the client sites. */
    public const SETTING_NAME = 'origin_name';

    /** @var string Setting: short description of the provider. */
    public const SETTING_DESCRIPTION = 'origin_description';

    /** @var string Setting: colour of the provider (#rrggbb). */
    public const SETTING_COLOR = 'origin_color';

    /** @var int Longest description of the provider, in characters. */
    public const DESCRIPTION_MAX = 160;

    /**
     * @var string[] Steps the site needs, in order. "clients" goes after "service" and "role": it gives the role to the
     * service users and authorises them in the service (client_access).
     */
    public const STEPS = [
        'webservices', 'rest', 'service', 'enrollti', 'authlti', 'role', 'clients', 'category', 'durationfield',
    ];

    /** @var string[] Steps the administrator may choose, in order. */
    public const OPTIONAL_STEPS = ['frameembedding', 'publishcourses'];

    /** @var string[] Steps that change a setting of the whole site, not only of Tresipunt Market. */
    private const SITEWIDE = ['webservices', 'rest', 'enrollti', 'authlti', 'frameembedding'];

    /**
     * Every step, with whether it is fine now. It only reads.
     *
     * @return setup_step[] The needed ones, then the optional ones
     */
    public static function get_steps(): array {
        $steps = [];
        foreach (array_merge(self::STEPS, self::OPTIONAL_STEPS) as $id) {
            $steps[] = self::get_step($id);
        }
        return $steps;
    }

    /**
     * One step, with whether it is fine now.
     *
     * @param string $id Step, of STEPS or OPTIONAL_STEPS
     * @return setup_step
     */
    private static function get_step(string $id): setup_step {
        global $CFG;
        $service = self::get_service();
        $category = share::get_category();
        switch ($id) {
            case 'webservices':
                $ok = !empty($CFG->enablewebservices);
                break;
            case 'rest':
                $ok = in_array('rest', explode(',', (string)($CFG->webserviceprotocols ?? '')), true);
                break;
            case 'service':
                $ok = $service && $service->enabled && !$service->restrictedusers;
                break;
            case 'enrollti':
                $ok = enrol_is_enabled('lti');
                break;
            case 'authlti':
                $ok = is_enabled_auth('lti');
                break;
            case 'role':
                $ok = self::is_role_ready();
                break;
            case 'clients':
                // Only what "Review and repair" puts back on its own: the rest needs a decision, and the step says it.
                $ok = !client_access::has_fixable();
                break;
            case 'category':
                $ok = $category && share::is_enabled();
                break;
            case 'durationfield':
                $ok = course_preparer::get_duration_field() !== null;
                break;
            case 'frameembedding':
                $ok = !empty($CFG->allowframembedding);
                break;
            case 'publishcourses':
                // Without a shared category there is nothing to publish yet.
                $ok = !$category || !self::get_unpublished_courses();
                break;
            default:
                throw new \coding_exception('Unknown step: ' . $id);
        }
        return new setup_step(
            $id,
            (bool)$ok,
            in_array($id, self::SITEWIDE, true),
            in_array($id, self::OPTIONAL_STEPS, true),
            self::get_fix_url($id, $service, $category)
        );
    }

    /**
     * Whether the site was prepared and every needed step is still fine.
     *
     * @return bool
     */
    public static function is_prepared(): bool {
        return self::get_prepared() !== null && !self::get_broken();
    }

    /**
     * Needed steps that are not fine: what "Review and repair" shows.
     *
     * @return setup_step[]
     */
    public static function get_broken(): array {
        return array_values(array_filter(
            self::get_steps(),
            static fn(setup_step $step) => !$step->is_optional() && !$step->is_ok()
        ));
    }

    /**
     * The last preparation or repair, so "Review and repair" can say how it was left.
     *
     * @return stdClass|null time and options (see setup_options::to_array()); null if the site was never prepared.
     *                       Who did it is in the event site_prepared or site_repaired, not here
     */
    public static function get_prepared(): ?stdClass {
        $json = get_config(share::COMPONENT, self::SETTING_PREPARED);
        $data = $json ? json_decode((string)$json) : null;
        return is_object($data) ? $data : null;
    }

    /**
     * Do what is missing.
     *
     * Each needed step, and each optional one chosen, ends done, already (it was fine) or failed with the reason; a
     * failure does not stop the others. The step "clients", done or already, also says what it left for a decision of
     * the administrator (client_access::describe_pending()). Then origin_prepared is saved and site_prepared (the
     * first time) or site_repaired is triggered.
     *
     * @param setup_options $options What the administrator chose
     * @return setup_result
     */
    public static function run(setup_options $options): setup_result {
        $first = self::get_prepared() === null;
        $results = [];
        foreach (array_merge(self::STEPS, self::OPTIONAL_STEPS) as $id) {
            if (in_array($id, self::OPTIONAL_STEPS, true) && empty($options->$id)) {
                continue;
            }
            // Checked right before, as an earlier step may have changed it (the category, for publishcourses).
            $step = self::get_step($id);
            if ($step->is_ok()) {
                $results[] = $step->with_result(setup_step::STATUS_ALREADY, self::get_pending($id));
                continue;
            }
            try {
                self::fix($id, $options);
                $results[] = $step->with_result(setup_step::STATUS_DONE, self::get_pending($id));
            } catch (moodle_exception $e) {
                $results[] = $step->with_result(setup_step::STATUS_FAILED, $e->getMessage());
            }
        }

        $chosen = $options->to_array();
        $chosen['categoryid'] = (int)(share::get_category()->id ?? 0);
        set_config(self::SETTING_PREPARED, json_encode([
            'time' => di::get(clock::class)->time(),
            'options' => $chosen,
        ]), share::COMPONENT);

        $result = new setup_result($results, $first);
        $event = $first ? site_prepared::create_from_result($result) : site_repaired::create_from_result($result);
        $event->trigger();
        return $result;
    }

    /**
     * The role of the client sites.
     *
     * @return stdClass|null Its record
     */
    public static function get_role(): ?stdClass {
        global $DB;
        return $DB->get_record('role', ['shortname' => self::ROLE_SHORTNAME]) ?: null;
    }

    /**
     * The external service the client sites call ("Tresipunt Market", db/services.php).
     *
     * @return stdClass|null Its record
     */
    public static function get_service(): ?stdClass {
        global $DB;
        return $DB->get_record('external_services', ['shortname' => share::SERVICE_SHORTNAME]) ?: null;
    }

    /**
     * What the client sites get about this provider when they create its catalogue (Provider › Settings › Identity).
     *
     * @return stdClass name, description and color (#rrggbb), each empty if not set
     */
    public static function get_identity(): stdClass {
        $config = get_config(share::COMPONENT);
        $color = (string)($config->{self::SETTING_COLOR} ?? '');
        return (object)[
            'name' => trim((string)($config->{self::SETTING_NAME} ?? '')),
            'description' => trim((string)($config->{self::SETTING_DESCRIPTION} ?? '')),
            'color' => preg_match('/^#[0-9a-f]{6}$/i', $color) ? strtolower($color) : '',
        ];
    }

    /**
     * Whether the role exists, can be given in the system context and allows both of its capabilities there.
     *
     * @return bool
     */
    private static function is_role_ready(): bool {
        global $DB;
        $role = self::get_role();
        if (!$role || !in_array(CONTEXT_SYSTEM, array_map('intval', get_role_contextlevels($role->id)), true)) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal(self::ROLE_CAPABILITIES, SQL_PARAMS_NAMED, 'cap');
        $allowed = $DB->count_records_select(
            'role_capabilities',
            "roleid = :roleid AND contextid = :contextid AND permission = :permission AND capability {$insql}",
            $params + ['roleid' => $role->id, 'contextid' => context_system::instance()->id, 'permission' => CAP_ALLOW]
        );
        return $allowed === count(self::ROLE_CAPABILITIES);
    }

    /**
     * Visible courses of the shared category and its subcategories without an LTI 1.3 publication at course level.
     *
     * @return int[] Course ids
     */
    private static function get_unpublished_courses(): array {
        $courseids = course_preparer::get_shared_course_ids(true);
        $instances = course_readiness::get_instances($courseids);
        return array_values(array_diff($courseids, array_keys($instances)));
    }

    /**
     * Page of Moodle where a step is done by hand.
     *
     * @param string $id Step
     * @param stdClass|null $service The external service, if it exists
     * @param stdClass|null $category The shared category, if any
     * @return moodle_url
     */
    private static function get_fix_url(string $id, ?stdClass $service, ?stdClass $category): moodle_url {
        switch ($id) {
            case 'webservices':
                return new moodle_url('/admin/settings.php', ['section' => 'optionalsubsystems'], 'admin-enablewebservices');
            case 'rest':
                return new moodle_url('/admin/settings.php', ['section' => 'webserviceprotocols']);
            case 'service':
                return $service ? new moodle_url('/admin/webservice/service.php', ['id' => $service->id]) :
                    new moodle_url('/admin/index.php');
            case 'enrollti':
                return new moodle_url('/admin/settings.php', ['section' => 'manageenrols']);
            case 'authlti':
                return new moodle_url('/admin/settings.php', ['section' => 'manageauths']);
            case 'role':
                $role = self::get_role();
                return $role ? new moodle_url('/admin/roles/define.php', ['action' => 'view', 'roleid' => $role->id]) :
                    new moodle_url('/admin/roles/manage.php');
            case 'clients':
                // Provider › Health: each client with the link that fails and its fix.
                return new moodle_url('/local/tresipuntmarket/panel/origin_health.php');
            case 'category':
                return new moodle_url('/admin/settings.php', ['section' => 'local_tresipuntmarket_origin_settings']);
            case 'durationfield':
                return new moodle_url('/course/customfield.php');
            case 'frameembedding':
                return new moodle_url('/admin/settings.php', ['section' => 'httpsecurity'], 'admin-allowframembedding');
            default:
                return $category ? new moodle_url('/course/management.php', ['categoryid' => $category->id]) :
                    new moodle_url('/course/management.php');
        }
    }

    /**
     * Do one step.
     *
     * @param string $id Step
     * @param setup_options $options What the administrator chose
     * @return void
     * @throws moodle_exception If it cannot be done, with the reason
     */
    private static function fix(string $id, setup_options $options): void {
        switch ($id) {
            case 'webservices':
                self::set_core_config('enablewebservices', '1');
                break;
            case 'rest':
                \core\plugininfo\webservice::enable_plugin('rest', 1);
                break;
            case 'service':
                self::fix_service();
                break;
            case 'enrollti':
                \core\plugininfo\enrol::enable_plugin('lti', 1);
                break;
            case 'authlti':
                \core\plugininfo\auth::enable_plugin('lti', 1);
                break;
            case 'role':
                self::fix_role();
                break;
            case 'clients':
                client_access::repair();
                break;
            case 'category':
                self::fix_category($options);
                break;
            case 'durationfield':
                self::fix_duration_field();
                break;
            case 'frameembedding':
                self::set_core_config('allowframembedding', '1');
                break;
            case 'publishcourses':
                self::publish_courses();
                break;
            default:
                throw new \coding_exception('Unknown step: ' . $id);
        }
    }

    /**
     * What a step left for a decision of the administrator, after running: only the step "clients" leaves something.
     *
     * @param string $id Step
     * @return string Ready to show; empty when nothing is left
     */
    private static function get_pending(string $id): string {
        return $id === 'clients' ? client_access::describe_pending() : '';
    }

    /**
     * Change a setting of the core, logged in the config changes report as the settings pages do.
     *
     * @param string $name Setting
     * @param string $value New value
     * @return void
     */
    private static function set_core_config(string $name, string $value): void {
        global $CFG;
        add_to_config_log($name, (string)($CFG->$name ?? ''), $value, null);
        set_config($name, $value);
    }

    /**
     * Change a setting of Tresipunt Market, logged so the audit of the panel shows it.
     *
     * @param string $name Setting
     * @param string $value New value
     * @return void
     */
    private static function set_plugin_config(string $name, string $value): void {
        $old = get_config(share::COMPONENT, $name);
        add_to_config_log($name, $old === false ? '' : (string)$old, $value, share::COMPONENT);
        set_config($name, $value, share::COMPONENT);
    }

    /**
     * Enable the external service, open to any user with a token, as db/services.php installs it.
     *
     * @return void
     * @throws moodle_exception origin_step_service_missing if the service is not installed
     */
    private static function fix_service(): void {
        global $CFG;
        require_once($CFG->dirroot . '/webservice/lib.php');
        $service = self::get_service();
        if (!$service) {
            throw new moodle_exception('origin_step_service_missing', share::COMPONENT);
        }
        $service->enabled = 1;
        $service->restrictedusers = 0;
        (new \webservice())->update_external_service($service);
        \core\event\webservice_service_updated::create(['objectid' => $service->id])->trigger();
    }

    /**
     * Create the role of the client sites, or put back what it lacks.
     *
     * @return void
     */
    private static function fix_role(): void {
        $role = self::get_role();
        if ($role) {
            $roleid = (int)$role->id;
        } else {
            $roleid = create_role(
                get_string('origin_role_name', share::COMPONENT),
                self::ROLE_SHORTNAME,
                get_string('origin_role_description', share::COMPONENT)
            );
        }
        $levels = array_map('intval', get_role_contextlevels($roleid));
        if (!in_array(CONTEXT_SYSTEM, $levels, true)) {
            set_role_contextlevels($roleid, array_merge($levels, [CONTEXT_SYSTEM]));
        }
        $system = context_system::instance();
        foreach (self::ROLE_CAPABILITIES as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $system->id, true);
        }
    }

    /**
     * Share a category, the one chosen or a new one, and turn on "Share my courses".
     *
     * @param setup_options $options What the administrator chose
     * @return void
     * @throws moodle_exception origin_step_category_missing without a category
     */
    private static function fix_category(setup_options $options): void {
        $category = share::get_category();
        if (!$category) {
            $chosen = $options->categoryid ? core_course_category::get($options->categoryid, IGNORE_MISSING, true) : null;
            if (!$chosen && $options->newcategoryname !== '') {
                $chosen = core_course_category::create(['name' => $options->newcategoryname, 'parent' => 0]);
            }
            if (!$chosen) {
                throw new moodle_exception('origin_step_category_missing', share::COMPONENT);
            }
            self::set_plugin_config(share::SETTING_CATEGORY, (string)$chosen->id);
        }
        if (!share::is_enabled()) {
            self::set_plugin_config(share::SETTING_ENABLED, '1');
        }
    }

    /**
     * Create the course field of the duration, a number in minutes, in a category "Tresipunt Market".
     *
     * @return void
     */
    private static function fix_duration_field(): void {
        global $DB;
        $handler = course_handler::create();
        $name = get_string('origin_durationfield_category', share::COMPONENT);
        $categoryid = $DB->get_field('customfield_category', 'id', [
            'component' => 'core_course',
            'area' => 'course',
            'itemid' => 0,
            'name' => $name,
        ], IGNORE_MULTIPLE);
        if (!$categoryid) {
            $categoryid = $handler->create_category($name);
        }
        $category = category_controller::create((int)$categoryid);
        $field = field_controller::create(0, (object)['type' => 'number'], $category);
        $handler->save_field_configuration($field, (object)[
            'name' => get_string('origin_durationfield_name', share::COMPONENT),
            'shortname' => published_courses::DURATION_FIELD,
            'description' => get_string('origin_durationfield_desc', share::COMPONENT),
            'descriptionformat' => FORMAT_HTML,
            'configdata' => [
                'required' => 0,
                'uniquevalues' => 0,
                'locked' => 0,
                'visibility' => course_handler::VISIBLETOALL,
                'defaultvalue' => '',
                'minimumvalue' => '0',
                'maximumvalue' => '',
                'decimalplaces' => 0,
                'display' => '{value}',
                'displaywhenzero' => '',
                'fieldtype' => '',
            ],
        ]);
    }

    /**
     * Publish the visible courses of the shared category that are not published yet, with the values of the
     * publication settings.
     *
     * @return void
     * @throws moodle_exception origin_step_publishcourses_failed with how many failed; the others are published
     */
    private static function publish_courses(): void {
        $items = [];
        foreach (self::get_unpublished_courses() as $courseid) {
            $items[$courseid] = (object)['publish' => true];
        }
        $failed = 0;
        foreach (course_preparer::prepare_many($items) as $result) {
            $failed += $result->is_success() ? 0 : 1;
        }
        if ($failed) {
            throw new moodle_exception('origin_step_publishcourses_failed', share::COMPONENT, '', $failed);
        }
    }
}
