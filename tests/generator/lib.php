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

use local_tresipuntmarket\content;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_filter;
use local_tresipuntmarket\local\origin\course_preparer;
use local_tresipuntmarket\local\origin\lti_registration;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\search\provider_cache;
use local_tresipuntmarket\search\provider_result;

/**
 * Test data generator of local_tresipuntmarket.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_tresipuntmarket_generator extends component_generator_base {
    /** @var int Catalogues created, to give each one a different name. */
    protected int $catalogcount = 0;

    /** @var int Errors created, to give each one a different message. */
    protected int $errorcount = 0;

    /** @var int Cached courses created, to give each one a different id. */
    protected int $cachedcount = 0;

    /** @var int Client sites created, to give each one a different name, platform and token. */
    protected int $clientcount = 0;

    /** @var int Published courses created, to give each one a different name. */
    protected int $publishedcount = 0;

    /**
     * Reset the counters between tests.
     *
     * @return void
     */
    public function reset() {
        $this->catalogcount = 0;
        $this->errorcount = 0;
        $this->cachedcount = 0;
        $this->clientcount = 0;
        $this->publishedcount = 0;
    }

    /**
     * Create a client site of the provider straight in the database, without client_manager::create().
     *
     * Its token is a row of external_tokens of the service "Tresipunt Market" with a fictitious value. Its registration
     * is complete by default, with a deployment, as after the client used its registration URL.
     *
     * @param array $record name, url, contact, userid (a new user if missing), status, scope, expirymonths,
     *     timeexpires, lastaccess (of its token), registration ("complete", "draft" or "none"), platformid and
     *     clientid (of a complete registration), token (its value, or false for none) and rules (each one itemtype,
     *     itemid and included)
     * @return client
     */
    public function create_client(array $record = []): client {
        global $DB;

        $this->clientcount++;
        $n = $this->clientcount;
        $name = (string)($record['name'] ?? 'Client site ' . $n);
        $userid = (int)($record['userid'] ?? $this->datagenerator->create_user()->id);
        $timeexpires = (int)($record['timeexpires'] ?? 0);

        $registrationid = null;
        $registration = $record['registration'] ?? 'complete';
        if ($registration === 'draft') {
            $registrationid = lti_registration::create_draft($name);
        } else if ($registration === 'complete') {
            $platform = (string)($record['platformid'] ?? 'https://client' . $n . '.example.com');
            $registrationid = (int)$this->datagenerator->get_plugin_generator('enrol_lti')->create_application_registration([
                'name' => $name,
                'platformid' => $platform,
                'clientid' => (string)($record['clientid'] ?? 'clientid' . $n),
                'authrequesturl' => $platform . '/mod/lti/auth.php',
                'jwksurl' => $platform . '/mod/lti/certs.php',
                'accesstokenurl' => $platform . '/mod/lti/token.php',
                'deploymentname' => $name,
                'deploymentid' => (string)$n,
            ])->get_id();
        }

        $tokenid = null;
        $hint = null;
        $token = $record['token'] ?? md5('phpunit-fake-token-' . $n);
        if ($token !== false) {
            $service = $DB->get_record('external_services', ['shortname' => share::SERVICE_SHORTNAME], 'id', MUST_EXIST);
            $tokenid = (int)$DB->insert_record('external_tokens', (object)[
                'token' => (string)$token,
                'tokentype' => EXTERNAL_TOKEN_PERMANENT,
                'userid' => $userid,
                'externalserviceid' => $service->id,
                'contextid' => context_system::instance()->id,
                'creatorid' => get_admin()->id,
                'validuntil' => $timeexpires,
                'timecreated' => time(),
                'lastaccess' => $record['lastaccess'] ?? null,
                'name' => 'Tresipunt Market · ' . $name,
            ]);
            $hint = substr((string)$token, -4);
        }

        $client = new client(0, (object)[
            'name' => $name,
            'url' => $record['url'] ?? null,
            'contact' => $record['contact'] ?? null,
            'userid' => $userid,
            'tokenid' => $tokenid,
            'tokenhint' => $hint,
            'expirymonths' => (int)($record['expirymonths'] ?? client::EXPIRY_DEFAULT),
            'timeexpires' => $timeexpires,
            'ltiregistrationid' => $registrationid,
            'status' => (int)($record['status'] ?? client::STATUS_ACTIVE),
            'scope' => (string)($record['scope'] ?? client::SCOPE_ALL),
        ]);
        $client->create();

        foreach ($record['rules'] ?? [] as $rule) {
            $rule = (object)$rule;
            $DB->insert_record(client_filter::TABLE, (object)[
                'clientid' => $client->get('id'),
                'itemtype' => $rule->itemtype,
                'itemid' => $rule->itemid,
                'included' => $rule->included,
                'timecreated' => time(),
            ]);
        }
        return $client;
    }

    /**
     * Create a course published as an LTI 1.3 tool at course level, with the values of the provider settings.
     *
     * @param array $record Course fields, and status (of the publication, ENROL_INSTANCE_ENABLED by default),
     *     enrolstartdate and enrolenddate
     * @return stdClass The course, with enrolid, toolid and uuid of its publication
     */
    public function create_published_course(array $record = []): stdClass {
        global $DB;

        $this->publishedcount++;
        $tool = [
            'status' => (int)($record['status'] ?? ENROL_INSTANCE_ENABLED),
            'enrolstartdate' => (int)($record['enrolstartdate'] ?? 0),
            'enrolenddate' => (int)($record['enrolenddate'] ?? 0),
        ];
        unset($record['status'], $record['enrolstartdate'], $record['enrolenddate']);
        $course = $this->datagenerator->create_course($record + ['fullname' => 'Published course ' . $this->publishedcount]);
        $fields = $tool + course_preparer::get_publication_fields(context_course::instance($course->id)->id);
        $course->enrolid = (int)enrol_get_plugin('lti')->add_instance($course, $fields);
        $published = $DB->get_record('enrol_lti_tools', ['enrolid' => $course->enrolid], 'id, uuid', MUST_EXIST);
        $course->toolid = (int)$published->id;
        $course->uuid = (string)$published->uuid;
        return $course;
    }

    /**
     * Create a row of the error log straight in the database.
     *
     * error_logger::log() stamps the current time and keeps one row per message and hour, and tests of the panel need
     * old rows to filter by date: the row is written as given.
     *
     * @param array $record catalogid, type, message, details (array or JSON), userid and timecreated, all optional
     * @return int Id of the row
     */
    public function create_error(array $record = []): int {
        global $DB;

        $this->errorcount++;
        $details = $record['details'] ?? null;
        return (int)$DB->insert_record(error_logger::TABLE, (object)[
            'catalogid' => empty($record['catalogid']) ? null : (int)$record['catalogid'],
            'type' => $record['type'] ?? error_logger::TYPE_CONNECTION,
            'message' => $record['message'] ?? 'Error ' . $this->errorcount,
            'details' => is_array($details) ? json_encode($details) : $details,
            'userid' => (int)($record['userid'] ?? 0),
            'timecreated' => (int)($record['timecreated'] ?? time()),
        ]);
    }

    /**
     * Create a catalogue straight in the database, without the checks of catalog_manager::create().
     *
     * That lets tests use a connector that is not installed (tests/fixtures/fake_provider.php).
     *
     * @param array $record Catalogue fields; config and secrets as arrays, tenantids as int[]
     * @return catalog
     */
    public function create_catalog(array $record = []): catalog {
        global $DB;

        $this->catalogcount++;
        $config = $record['config'] ?? [];
        $secrets = $record['secrets'] ?? [];
        $tenantids = $record['tenantids'] ?? [];
        unset($record['config'], $record['secrets'], $record['tenantids']);

        $catalog = new catalog(0, (object)($record + [
            'provider' => 'phpunitfake',
            'name' => 'Catalogue ' . $this->catalogcount,
        ]));
        $catalog->set('config', $config);
        if ($secrets) {
            $catalog->set('secrets', $secrets);
        }
        $catalog->create();

        foreach ($tenantids as $tenantid) {
            $DB->insert_record('local_tresipuntmarket_cat_tenant', (object)[
                'catalogid' => $catalog->get('id'),
                'tenantid' => $tenantid,
            ]);
        }
        return $catalog;
    }

    /**
     * Add a course to the cached catalogue of a catalogue whose connector does not paginate (the Moodle connector in
     * the core mode), so its search page works without calling the remote site.
     *
     * @param array $record catalogid, name, and optional minutes (duration; empty for none), lang and category
     * @return content
     */
    public function create_cached_course(array $record): content {
        $this->cachedcount++;
        $provider = (new catalog((int)$record['catalogid']))->get_provider_instance();
        $cache = new provider_cache($provider);
        $minutes = (int)($record['minutes'] ?? 0);
        $content = new content(
            sprintf('00000000-0000-4000-8000-%012d', $this->cachedcount),
            (string)$record['name'],
            [],
            '<p>' . s((string)$record['name']) . '</p>',
            null,
            (string)($record['lang'] ?? 'en'),
            $minutes > 0 ? $minutes * MINSECS : null,
            (string)($record['category'] ?? 'Skills'),
            '1',
            ['shortname' => 'C' . $this->cachedcount]
        );
        $items = $cache->get() ? $cache->get()->get_items() : [];
        $items[] = $content;
        $cache->set(provider_result::from_items($items));
        return $content;
    }
}
