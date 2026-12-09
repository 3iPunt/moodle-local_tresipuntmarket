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

use core_text;
use enrol_lti\local\ltiadvantage\lib\launch_cache_session;
use enrol_lti\local\ltiadvantage\repository\application_registration_repository;
use enrol_lti\local\ltiadvantage\repository\context_repository;
use enrol_lti\local\ltiadvantage\repository\deployment_repository;
use enrol_lti\local\ltiadvantage\repository\resource_link_repository;
use enrol_lti\local\ltiadvantage\repository\user_repository;
use enrol_lti\local\ltiadvantage\service\application_registration_service;
use moodle_url;
use stdClass;

/**
 * The LTI platform registration of each client site, in enrol_lti ("Publish as LTI tool").
 *
 * The only place that uses the classes of enrol_lti\local\ltiadvantage, which are internal to enrol_lti and carry no
 * promise of compatibility: if they change, only this class does. A registration has two states, draft (incomplete)
 * and complete, and no "disabled" one; deleting a complete one deletes its deployments, and that unenrols every
 * learner (tool_deployment_service::delete_tool_deployment()). So only drafts are deleted here, and the launches of a
 * client that is not active are stopped by lti_gate instead.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lti_registration {
    /** @var string Table of the registrations of enrol_lti. */
    public const TABLE = 'enrol_lti_app_registration';

    /** @var int Status of a complete registration (application_registration::REGISTRATION_STATUS_COMPLETE). */
    public const STATUS_COMPLETE = 1;

    /** @var int Longest name of a registration (enrol_lti_app_registration.name). */
    private const MAX_NAME = 255;

    /**
     * Create a draft registration: the client completes it with its registration URL (dynamic registration).
     *
     * @param string $name Name of the registration, the one of the client
     * @return int Id of the registration
     */
    public static function create_draft(string $name): int {
        $name = core_text::substr(trim($name), 0, self::MAX_NAME);
        $registration = self::get_service()->create_draft_application_registration((object)['name' => $name]);
        return (int)$registration->get_id();
    }

    /**
     * A registration.
     *
     * @param int $id Id of the registration
     * @return stdClass|null id, uniqueid, complete (bool) and timemodified; null if it does not exist
     */
    public static function get(int $id): ?stdClass {
        return self::get_many([$id])[$id] ?? null;
    }

    /**
     * Several registrations, in one query.
     *
     * @param int[] $ids Ids of the registrations
     * @return stdClass[] See get(), keyed by id; those that do not exist are left out
     */
    public static function get_many(array $ids): array {
        global $DB;

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'reg');
        $records = $DB->get_records_select(self::TABLE, "id {$insql}", $params, '', 'id, uniqueid, status, timemodified');
        $registrations = [];
        foreach ($records as $record) {
            $registrations[(int)$record->id] = (object)[
                'id' => (int)$record->id,
                'uniqueid' => (string)$record->uniqueid,
                'complete' => (int)$record->status === self::STATUS_COMPLETE,
                'timemodified' => (int)$record->timemodified,
            ];
        }
        return $registrations;
    }

    /**
     * Registration URL of a draft: the client site opens it to register this one as an LTI tool. It works once.
     *
     * @param stdClass $registration See get()
     * @return moodle_url|null Null if the registration is complete
     */
    public static function get_registration_url(stdClass $registration): ?moodle_url {
        if (!empty($registration->complete)) {
            return null;
        }
        return new moodle_url('/enrol/lti/register.php', ['token' => $registration->uniqueid]);
    }

    /**
     * Delete a draft registration, so its URL stops working. A complete one is never deleted (see the class).
     *
     * @param int $id Id of the registration
     * @return bool Whether it was deleted: false if it is complete or does not exist
     */
    public static function delete_draft(int $id): bool {
        $repository = new application_registration_repository();
        $registration = $id > 0 ? $repository->find($id) : null;
        if (!$registration || $registration->is_complete()) {
            return false;
        }
        $repository->delete($id);
        return true;
    }

    /**
     * Registration of an LTI launch, as enrol/lti/login.php finds it: by issuer and client id or, without one, by
     * issuer and the unique id of the registration.
     *
     * @param string $iss Issuer (the platform)
     * @param string $clientid client_id, or the id of the initiate login URI
     * @return int|null Id of the registration, null if there is none
     */
    public static function find_by_launch(string $iss, string $clientid): ?int {
        if ($iss === '' || $clientid === '') {
            return null;
        }
        $repository = new application_registration_repository();
        $registration = $repository->find_by_platform($iss, $clientid) ?? $repository->find_by_platform_uniqueid($iss, $clientid);
        return $registration ? (int)$registration->get_id() : null;
    }

    /**
     * A launch that enrol/lti/launch.php cached in the session (launchid), to finish it after the login: the body of
     * its id_token, already checked by enrol_lti when it was cached.
     *
     * @param string $launchid Id of the launch
     * @return array|null The claims; null if there is none
     */
    public static function get_cached_launch(string $launchid): ?array {
        if ($launchid === '') {
            return null;
        }
        $data = (new launch_cache_session())->getLaunchData($launchid);
        return is_array($data) ? $data : null;
    }

    /**
     * Course of a published resource, by the uuid a launch sends in its custom parameter id.
     *
     * @param string $uuid Uuid of the published resource (enrol_lti_tools.uuid)
     * @return int|null Id of the course; null if no resource has it
     */
    public static function get_course_of_resource(string $uuid): ?int {
        global $DB;
        if ($uuid === '') {
            return null;
        }
        $courseid = $DB->get_field_sql(
            "SELECT e.courseid
               FROM {enrol_lti_tools} t
               JOIN {enrol} e ON e.id = t.enrolid
              WHERE t.uuid = :uuid",
            ['uuid' => $uuid],
            IGNORE_MULTIPLE
        );
        return $courseid ? (int)$courseid : null;
    }

    /**
     * SQL that is true when the registration joined as $alias is complete (LEFT JOIN on the client's
     * ltiregistrationid: a missing one is not complete).
     *
     * @param string $alias Alias of the registration table
     * @param string $param Name of the parameter to use
     * @return array [sql, params]
     */
    public static function get_complete_sql(string $alias, string $param): array {
        return ["({$alias}.id IS NOT NULL AND {$alias}.status = :{$param})", [$param => self::STATUS_COMPLETE]];
    }

    /**
     * Service of enrol_lti for the registrations, built as enrol/lti/register_platform.php builds it.
     *
     * @return application_registration_service
     */
    private static function get_service(): application_registration_service {
        return new application_registration_service(
            new application_registration_repository(),
            new deployment_repository(),
            new resource_link_repository(),
            new context_repository(),
            new user_repository()
        );
    }
}
