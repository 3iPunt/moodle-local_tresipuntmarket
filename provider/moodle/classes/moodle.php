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

namespace tresipuntmarket_moodle;

use core\clock;
use core\di;
use core_text;
use lang_string;
use local_tresipuntmarket\content;
use local_tresipuntmarket\local\connection_result;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\provider;
use local_tresipuntmarket\search\filter_set;
use local_tresipuntmarket\search\provider_cache;
use local_tresipuntmarket\search\provider_result;
use local_tresipuntmarket\search\search_filter;
use moodle_exception;
use moodle_url;
use tresipuntmarket_moodle\requests\client;

/**
 * Moodle connector: the courses another Moodle site shares, opened from here with LTI 1.3.
 *
 * Each catalogue of this connector is a remote site: its URL, the token of a web service user there, the mode, the
 * timeout and the LTI tool registered with that site. Two modes:
 * - origin: the remote site has Tresipunt Market with "Share my courses" on. Its origin services
 *   (local_tresipuntmarket_origin_*) list, paginated and filtered there, the visible courses of the shared category
 *   published with the LTI enrolment;
 * - core: the remote site has only Moodle. The catalogue is read with core_course_get_courses_by_field (whole, cached
 *   like a connector that does not paginate) and searched here, and only the courses whose custom field holds their
 *   UUID are listed.
 *
 * Only courses, deployed as single activity courses: the activity launches the remote course with "id=<uuid>",
 * which is what enrol_lti expects (enrol/lti/launch.php).
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class moodle extends provider {
    /** @var string Mode: the remote site has Tresipunt Market and shares its courses. */
    public const MODE_ORIGIN = 'origin';

    /** @var string Mode: the remote site has only Moodle; the UUID is in a course custom field. */
    public const MODE_CORE = 'core';

    /** @var string Short name of the custom field with the UUID, by default. */
    public const DEFAULT_UUID_FIELD = 'tmarket_uuid';

    /** @var string[] Functions the origin mode calls. */
    public const ORIGIN_FUNCTIONS = [
        'local_tresipuntmarket_origin_get_courses',
        'local_tresipuntmarket_origin_get_status',
        'local_tresipuntmarket_origin_search_courses',
    ];

    /** @var string[] Functions the core mode calls. */
    public const CORE_FUNCTIONS = [
        'core_course_get_courses_by_field',
    ];

    /** @var string Function every mode needs, for the connection test. */
    public const SITE_INFO_FUNCTION = client::SITE_INFO_FUNCTION;

    /** @var string Origin search: it answers the durations of the courses since Tresipunt Market 2.0.0. */
    private const ORIGIN_SEARCH = 'local_tresipuntmarket_origin_search_courses';

    /** @var string Component of the strings. */
    private const COMPONENT = 'tresipuntmarket_moodle';

    /** @var int Days before the access to the remote site expires from which the test and the Health warn. */
    public const EXPIRY_WARN_DAYS = 30;

    /** @var string Setting of this connector with what the origin said in the last test of a catalogue, plus its id. */
    private const ORIGIN_STATUS_CONFIG = 'originstatus_';

    /** @var string[] States of the access of a client site (origin_get_status), except active. */
    private const CLIENT_STATES = ['pending', 'suspended', 'expired', 'revoked'];

    /**
     * Age, in seconds, a cached core catalogue must reach before an id it lacks makes it be read again.
     *
     * Otherwise anyone who can search could make this site read the whole remote catalogue at will with made-up ids.
     *
     * @var int
     */
    private const CORE_REREAD_AFTER = 5 * MINSECS;

    /** @var int Longest search text taken into account in the core mode, in characters, as the origin services do. */
    private const CORE_QUERY_MAX_LENGTH = 200;

    /** @var int Most words of the search text used in the core mode, as the origin services do. */
    private const CORE_QUERY_MAX_WORDS = 8;

    /** @var client|null Client of the remote site, created once. */
    private ?client $client = null;

    /** @var array Last answer of the origin search, keyed by its parameters: the filters reuse it. */
    private array $originanswers = [];

    /** @var array Ids of the contents that match the words of the last search (core mode), keyed by the words. */
    private array $corematches = [];

    /** @var int Courses of the last core catalogue read whose field is filled but not with a UUID. */
    private int $invaliduuids = 0;

    /**
     * Connection fields of a Moodle catalogue.
     *
     * @return array[]
     */
    public static function get_config_definition(): array {
        return [
            [
                'name' => 'url',
                'type' => 'url',
                'required' => true,
                'default' => null,
                'label' => new lang_string('url', self::COMPONENT),
                'help' => new lang_string('url_help', self::COMPONENT),
            ],
            [
                'name' => 'token',
                'type' => 'password',
                'required' => true,
                'default' => null,
                'label' => new lang_string('token', self::COMPONENT),
            ],
            [
                'name' => 'mode',
                'type' => 'select',
                'required' => true,
                'default' => self::MODE_ORIGIN,
                'label' => new lang_string('mode', self::COMPONENT),
                'help' => new lang_string('mode_help', self::COMPONENT),
                'options' => [
                    self::MODE_ORIGIN => new lang_string('mode_origin', self::COMPONENT),
                    self::MODE_CORE => new lang_string('mode_core', self::COMPONENT),
                ],
            ],
            [
                'name' => 'uuidfield',
                'type' => 'text',
                'required' => false,
                'default' => self::DEFAULT_UUID_FIELD,
                'label' => new lang_string('uuidfield', self::COMPONENT),
                'help' => new lang_string('uuidfield_help', self::COMPONENT),
                // Only the core mode reads it (a form that knows hideif shows it only then).
                'hideif' => ['mode', 'eq', self::MODE_ORIGIN],
            ],
            [
                'name' => 'timeout',
                'type' => 'int',
                'required' => false,
                'default' => client::DEFAULT_TIMEOUT,
                'label' => new lang_string('timeout', self::COMPONENT),
                'help' => new lang_string('timeout_help', self::COMPONENT),
            ],
        ];
    }

    /**
     * Logo of a Moodle catalogue without its own: the Moodle logo. A logo uploaded in the catalogue replaces it.
     *
     * @return moodle_url
     */
    public static function get_default_logo_url(): moodle_url {
        return new moodle_url('/local/tresipuntmarket/provider/moodle/pix/logo.png');
    }

    /**
     * A remote course becomes a course with one activity that launches it.
     *
     * @return string[]
     */
    public static function get_import_types(): array {
        return ['single'];
    }

    /**
     * Mode of the catalogue.
     *
     * @return string MODE_ORIGIN or MODE_CORE
     */
    public function get_mode(): string {
        $mode = (string)$this->catalog->get_config_value('mode', self::MODE_ORIGIN);
        return $mode === self::MODE_CORE ? self::MODE_CORE : self::MODE_ORIGIN;
    }

    /**
     * Short name of the custom field with the UUID (core mode).
     *
     * @return string
     */
    public function get_uuid_field(): string {
        $field = trim((string)$this->catalog->get_config_value('uuidfield', ''));
        return $field !== '' ? $field : self::DEFAULT_UUID_FIELD;
    }

    /**
     * Client of the remote site with the connection of the catalogue.
     *
     * @return client
     */
    protected function get_client(): client {
        if ($this->client === null) {
            $this->client = new client(
                (string)$this->catalog->get_config_value('url', ''),
                (string)$this->catalog->get_secret('token'),
                (int)$this->catalog->get_config_value('timeout', client::DEFAULT_TIMEOUT)
            );
        }
        return $this->client;
    }

    /**
     * Call the remote site; a failure goes to the error log of the catalogue before it reaches the page.
     *
     * @param string $function Function
     * @param array $params Parameters
     * @return array Answer
     * @throws moodle_exception
     */
    protected function request(string $function, array $params = []): array {
        $client = $this->get_client();
        try {
            $answer = $client->call($function, $params);
        } catch (moodle_exception $e) {
            $this->log_failure($e, $client);
            throw $e;
        }
        return is_array($answer) ? $answer : [];
    }

    /**
     * Search the catalogue.
     *
     * @param search_filter $filter Filter
     * @return provider_result
     * @throws moodle_exception
     */
    public function search(search_filter $filter): provider_result {
        if ($this->get_mode() === self::MODE_ORIGIN) {
            $answer = $this->origin_search($filter);
            $items = $this->map_origin_courses($answer['courses'] ?? []);
            return provider_result::from_paginated_items($items, (int)($answer['total'] ?? count($items)));
        }

        return provider_result::from_items($this->core_filter($filter));
    }

    /**
     * Contents by UUID.
     *
     * In the core mode an id the cached catalogue lacks makes it be read again only if the copy is older than
     * CORE_REREAD_AFTER; an id still missing then is not found.
     *
     * @param string[] $ids UUIDs
     * @return content[] The ones found
     * @throws moodle_exception
     */
    public function get_contents_by_ids(array $ids): array {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), [course_mapper::class, 'is_uuid'])));
        if (!$ids) {
            return [];
        }

        if ($this->get_mode() === self::MODE_ORIGIN) {
            $answer = $this->request('local_tresipuntmarket_origin_get_courses', ['uuids' => $ids]);
            return $this->map_origin_courses($answer['courses'] ?? []);
        }

        $indexed = $this->index($this->get_core_catalog()->get_items());
        if (array_diff($ids, array_keys($indexed)) && $this->is_core_catalog_old()) {
            // Maybe published after the catalogue was cached: read it again, replacing the copy (not purging it, so
            // the searches meanwhile keep using the old one).
            $indexed = $this->index($this->get_core_catalog(true)->get_items());
        }
        $items = [];
        foreach ($ids as $id) {
            if (isset($indexed[$id])) {
                $items[] = $indexed[$id];
            }
        }
        return $items;
    }

    /**
     * Filter options: languages and categories, each one counted within the other filter, and the durations of the
     * courses found whatever the duration chosen.
     *
     * An origin site older than the duration filter does not send durations: then the filter is not offered.
     *
     * @param search_filter $currentfilter Filter
     * @return filter_set
     * @throws moodle_exception
     */
    public function get_available_filters(search_filter $currentfilter): filter_set {
        $languages = [];
        $categories = [];
        $durations = null;

        if ($this->get_mode() === self::MODE_ORIGIN) {
            $answer = $this->origin_search($currentfilter);
            foreach ($answer['languages'] ?? [] as $language) {
                $languages[(string)$language['code']] = '';
            }
            foreach ($answer['categories'] ?? [] as $category) {
                $categories[(string)$category['id']] = trim(clean_param((string)$category['name'], PARAM_TEXT));
            }
            if (isset($answer['durations']) && is_array($answer['durations'])) {
                $durations = [];
                foreach ($answer['durations'] as $row) {
                    $seconds = max(0, (int)($row['seconds'] ?? 0));
                    $durations[$seconds] = ($durations[$seconds] ?? 0) + max(0, (int)($row['count'] ?? 0));
                }
            }
        } else {
            $language = (string)$currentfilter->get_language();
            $category = (string)$currentfilter->get_category();
            foreach ($this->core_filter($currentfilter, false) as $content) {
                $contentlang = (string)$content->get_language();
                $contentcategory = (string)$content->get_category_id();
                if ($contentlang !== '' && ($category === '' || $contentcategory === $category)) {
                    $languages[$contentlang] = '';
                }
                if ($contentcategory !== '' && ($language === '' || $contentlang === $language)) {
                    $categories[$contentcategory] = (string)$content->get_category();
                }
            }
            $durations = [];
            foreach ($this->core_filter($currentfilter->without_duration()) as $content) {
                $seconds = (int)$content->get_duration_seconds();
                $durations[$seconds] = ($durations[$seconds] ?? 0) + 1;
            }
        }

        $names = get_string_manager()->get_list_of_languages();
        $translations = get_string_manager()->get_list_of_translations();
        foreach ($languages as $code => $label) {
            $languages[$code] = $names[$code] ?? $translations[$code] ?? $names[explode('_', $code)[0]] ?? $code;
        }

        return filter_set::from_raw_values($languages, array_filter($categories, 'strlen'), $durations, $currentfilter);
    }

    /**
     * Launch the remote course: enrol_lti finds the published course by the custom parameter "id".
     *
     * @param content $content Content
     * @param string $mode Launch mode (always complete)
     * @return string[]
     */
    public function get_lti_custom_parameters(content $content, string $mode): array {
        return ['id' => $content->get_id()];
    }

    /**
     * Test the connection and say in plain words what to fix.
     *
     * In order: the URL and the token (core_webservice_get_site_info), the functions of the mode in the service of
     * the token and, in the remote site, "Share my courses", its category, the permission of the token user, LTI and
     * the courses shared (origin mode) or the courses with the UUID field (core mode).
     *
     * An origin with the catalogue provider also says the state of the access of this site (a test that fails says
     * why), when its token expires (a note within EXPIRY_WARN_DAYS) and its identity, which goes in the details
     * (identityname, identitydescription and identitycolor) for the catalogue form. An older origin says none of them,
     * and nothing is said. What the origin said is kept for the Health (check\remotestatus).
     *
     * Also for an unsaved catalogue, from the catalogue form. The host logs a failure; this method does not.
     *
     * @return connection_result
     */
    public function test_connection(): connection_result {
        $client = $this->get_client();
        $mode = $this->get_mode();
        $details = ['mode' => $mode, 'host' => $client->get_host()];

        try {
            $info = (array)$client->call(self::SITE_INFO_FUNCTION);
            $site = trim(clean_param((string)($info['sitename'] ?? ''), PARAM_TEXT));
            $site = $site !== '' ? $site : $client->get_host();
            $details += ['site' => $site, 'release' => (string)($info['release'] ?? '')];

            $functions = array_map(static fn($f) => (string)($f['name'] ?? ''), (array)($info['functions'] ?? []));
            $needed = $mode === self::MODE_ORIGIN ? self::ORIGIN_FUNCTIONS : self::CORE_FUNCTIONS;
            $missing = array_values(array_diff($needed, $functions));
            if ($missing) {
                $reason = $mode === self::MODE_ORIGIN
                    ? get_string('error_missingorigin', self::COMPONENT, implode(', ', $missing))
                    : get_string('error_missingfunctions', self::COMPONENT, implode(', ', $missing));
                return self::failure($reason, $details + ['missingfunctions' => $missing]);
            }

            $a = (object)['site' => $site, 'field' => $this->get_uuid_field()];
            $notes = [];
            if ($mode === self::MODE_ORIGIN) {
                $status = (array)$client->call('local_tresipuntmarket_origin_get_status');
                $details += [
                    'sharing' => !empty($status['sharing']),
                    'categoryset' => !empty($status['categoryset']),
                    'enrolltienabled' => !empty($status['enrolltienabled']),
                    'authltienabled' => !empty($status['authltienabled']),
                    'originrelease' => (string)($status['release'] ?? ''),
                    'originversion' => (int)($status['version'] ?? 0),
                ];
                $details += self::identity_details($status);
                $this->remember_origin_status($status);
                $access = is_array($status['client'] ?? null) ? $status['client'] : null;
                if ($access) {
                    $details['accessstate'] = (string)($access['state'] ?? '');
                    $details['accessvaliduntil'] = (int)($access['tokenvaliduntil'] ?? 0);
                }
                if (empty($status['sharing'])) {
                    return self::failure(get_string('error_remote_notsharing', self::COMPONENT), $details);
                }
                if (empty($status['categoryset'])) {
                    return self::failure(get_string('error_remote_nocategory', self::COMPONENT), $details);
                }
                if (empty($status['enrolltienabled']) || empty($status['authltienabled'])) {
                    return self::failure(get_string('error_remote_lti', self::COMPONENT), $details);
                }
                if ($access && ($access['state'] ?? '') !== 'active') {
                    $state = (string)($access['state'] ?? '');
                    $reason = in_array($state, self::CLIENT_STATES, true) ?
                        get_string('error_remote_client_' . $state, self::COMPONENT) :
                        get_string('error_remote_clientinactive', self::COMPONENT, s($state));
                    return self::failure($reason, $details);
                }
                $a->count = (int)($status['courses'] ?? 0);
                $message = get_string($a->count ? 'connection_ok_origin' : 'connection_ok_origin_none', self::COMPONENT, $a);
                if (!empty($status['forcelogin'])) {
                    $notes[] = get_string('connection_note_forcelogin', self::COMPONENT);
                }
                if (array_key_exists('frameembedding', $status) && empty($status['frameembedding'])) {
                    // Then enrol_lti answers a launch with an "Open tool" link instead of the course.
                    $notes[] = get_string('connection_note_frames', self::COMPONENT);
                }
                $expiry = $access ? self::get_expiry((int)($access['tokenvaliduntil'] ?? 0)) : null;
                if ($expiry) {
                    $notes[] = get_string('connection_note_expiry', self::COMPONENT, $expiry);
                }
                $details['courses'] = $a->count;
                // The portal shows how many courses the catalogue has without asking again.
                (new provider_cache($this))->set_total($a->count);
            } else {
                $catalog = $this->fetch_core_catalog($client);
                $a->count = count($catalog->get_items());
                $message = get_string($a->count ? 'connection_ok_core' : 'connection_ok_core_none', self::COMPONENT, $a);
                if ($this->invaliduuids) {
                    $notes[] = get_string('connection_note_invalid', self::COMPONENT, $this->invaliduuids);
                }
                $withlang = array_filter($catalog->get_items(), static fn($content) => (string)$content->get_language() !== '');
                if ($a->count && !$withlang) {
                    // The core services give the forced language only to users who can enter the course.
                    $notes[] = get_string('connection_note_nolang', self::COMPONENT);
                }
                $details += ['courses' => $a->count, 'invaliduuids' => $this->invaliduuids];
                (new provider_cache($this))->set($catalog);
            }
        } catch (moodle_exception $e) {
            return self::failure($e->getMessage(), $details + $client->get_last_info() + ['errorcode' => $e->errorcode]);
        }

        $details['elapsedms'] = (int)($client->get_last_info()['elapsedms'] ?? 0);
        return connection_result::success(trim($message . ' ' . implode(' ', $notes)), $details);
    }

    /**
     * Checks of a Moodle catalogue for the Health tab: its LTI tool opens the remote site.
     *
     * They read only this site: the remote one is checked by the connection test.
     *
     * @return \core\check\check[]
     */
    public function get_status_checks(): array {
        return [new check\remotetool($this->catalog), new check\remotestatus($this->catalog)];
    }

    /**
     * What the origin of a catalogue said in its last connection test, if it said it.
     *
     * @param int $catalogid Catalogue
     * @return array|null time (of the test), and, only if the origin said them, frameembedding (bool) and
     *                    tokenvaliduntil (int, 0 if the token does not expire); null before a test of an origin
     */
    public static function get_origin_status(int $catalogid): ?array {
        if ($catalogid <= 0) {
            return null;
        }
        $stored = json_decode((string)get_config(self::COMPONENT, self::ORIGIN_STATUS_CONFIG . $catalogid), true);
        return is_array($stored) && isset($stored['time']) ? $stored : null;
    }

    /**
     * Forget what the origin of a deleted catalogue said in its last connection test.
     *
     * @param int $catalogid Id the deleted catalogue had
     * @return void
     */
    public static function on_catalog_deleted(int $catalogid): void {
        unset_config(self::ORIGIN_STATUS_CONFIG . $catalogid, self::COMPONENT);
    }

    /**
     * When the access to the remote site expires, if it is within EXPIRY_WARN_DAYS.
     *
     * @param int $validuntil Expiry of the token, 0 if it does not expire
     * @return \stdClass|null date (formatted) and days (from today, 0 if already past); null if it does not expire
     *                        soon
     */
    public static function get_expiry(int $validuntil): ?\stdClass {
        $now = di::get(clock::class)->time();
        if ($validuntil <= 0 || $validuntil > $now + self::EXPIRY_WARN_DAYS * DAYSECS) {
            return null;
        }
        return (object)[
            'date' => userdate($validuntil, get_string('strftimedate', 'core_langconfig')),
            'days' => (int)max(0, ceil(($validuntil - $now) / DAYSECS)),
        ];
    }

    /**
     * Keep what the origin said about frame embedding and the expiry of the token, for the Health. Only for a saved
     * catalogue, only what the origin said (an older origin says neither), and written only when it changes.
     *
     * @param array $status Answer of local_tresipuntmarket_origin_get_status
     * @return void
     */
    private function remember_origin_status(array $status): void {
        $catalogid = (int)$this->catalog->get('id');
        if ($catalogid <= 0) {
            return;
        }
        $keep = [];
        if (array_key_exists('frameembedding', $status)) {
            $keep['frameembedding'] = !empty($status['frameembedding']);
        }
        if (is_array($status['client'] ?? null) && array_key_exists('tokenvaliduntil', $status['client'])) {
            $keep['tokenvaliduntil'] = (int)$status['client']['tokenvaliduntil'];
        }
        $previous = self::get_origin_status($catalogid);
        if ($previous !== null && array_diff_key($previous, ['time' => 0]) === $keep) {
            return;
        }
        $keep['time'] = di::get(clock::class)->time();
        set_config(self::ORIGIN_STATUS_CONFIG . $catalogid, json_encode($keep), self::COMPONENT);
    }

    /**
     * Identity of the origin, as details of the test: the catalogue form fills its empty fields with it.
     *
     * @param array $status Answer of local_tresipuntmarket_origin_get_status
     * @return array identityname, identitydescription and identitycolor, only those the origin said
     */
    private static function identity_details(array $status): array {
        $identity = is_array($status['identity'] ?? null) ? $status['identity'] : [];
        $details = [];
        $name = trim(clean_param((string)($identity['name'] ?? ''), PARAM_TEXT));
        if ($name !== '') {
            $details['identityname'] = core_text::substr($name, 0, 255);
        }
        $description = trim(clean_param((string)($identity['description'] ?? ''), PARAM_TEXT));
        if ($description !== '') {
            $details['identitydescription'] = $description;
        }
        $color = (string)($identity['color'] ?? '');
        if (preg_match('/^#[0-9a-f]{6}$/i', $color)) {
            $details['identitycolor'] = strtoupper($color);
        }
        return $details;
    }

    /**
     * Failed connection test, with the message of the host around the reason.
     *
     * @param string $reason What to fix
     * @param array $details Details, without secrets
     * @return connection_result
     */
    private static function failure(string $reason, array $details): connection_result {
        return connection_result::failure(get_string('connection_failed', 'local_tresipuntmarket', $reason), $details);
    }

    /**
     * Log a failed call in the error log of the catalogue (never the token: get_last_info() does not have it).
     *
     * @param moodle_exception $e Failure
     * @param client $client Client that made the call
     * @return void
     */
    private function log_failure(moodle_exception $e, client $client): void {
        error_logger::log(
            (int)$this->catalog->get('id') ?: null,
            error_logger::TYPE_API,
            $e->getMessage(),
            $client->get_last_info() + ['errorcode' => $e->errorcode, 'mode' => $this->get_mode()]
        );
    }

    /**
     * Search of the origin services, once per filter and request: search() and get_available_filters() share it.
     *
     * The duration goes only when one is chosen, which the page offers only after an answer with durations. An origin
     * site older than the duration filter rejects those parameters: the search is repeated without them, and its
     * answer, without durations, makes the host drop the duration from the page.
     *
     * @param search_filter $filter Filter
     * @return array Answer of local_tresipuntmarket_origin_search_courses
     * @throws moodle_exception
     */
    private function origin_search(search_filter $filter): array {
        $params = [
            'query' => trim($filter->get_query()),
            'lang' => (string)$filter->get_language(),
            'categoryid' => (int)$filter->get_category(),
            'page' => max(0, $filter->get_page() - 1),
            'perpage' => $filter->get_perpage(),
        ];
        $duration = $filter->get_duration();
        if ($duration) {
            $params['durationmin'] = (int)$duration->get_min();
            $params['durationmax'] = (int)$duration->get_max();
        }
        $key = json_encode($params);
        if (isset($this->originanswers[$key])) {
            return $this->originanswers[$key];
        }

        if ($duration) {
            $client = $this->get_client();
            try {
                $answer = $client->call(self::ORIGIN_SEARCH, $params);
            } catch (moodle_exception $e) {
                if (($client->get_last_info()['errorcode'] ?? '') !== 'invalidparameter') {
                    $this->log_failure($e, $client);
                    throw $e;
                }
                unset($params['durationmin'], $params['durationmax']);
                $answer = $this->request(self::ORIGIN_SEARCH, $params);
                unset($answer['durations']);
            }
            $answer = is_array($answer) ? $answer : [];
        } else {
            $answer = $this->request(self::ORIGIN_SEARCH, $params);
        }
        // Only the last one is kept: a request searches once.
        $this->originanswers = [$key => $answer];
        return $answer;
    }

    /**
     * Contents of the courses of an origin answer.
     *
     * @param array $courses Courses
     * @return content[]
     */
    private function map_origin_courses(array $courses): array {
        $base = $this->get_client()->get_base_url();
        $items = [];
        foreach ($courses as $course) {
            $content = course_mapper::from_origin((array)$course, $base);
            if ($content) {
                $items[] = $content;
            }
        }
        return $items;
    }

    /**
     * Courses of the core catalogue that match a filter.
     *
     * @param search_filter $filter Filter
     * @param bool $withfilters Whether to apply the language, the category and the duration too (false for the filter
     *                          options)
     * @return content[]
     * @throws moodle_exception
     */
    private function core_filter(search_filter $filter, bool $withfilters = true): array {
        $catalog = $this->get_core_catalog();
        $matches = $this->core_match($catalog, $filter->get_query());
        $language = (string)$filter->get_language();
        $category = (string)$filter->get_category();

        $items = [];
        foreach ($catalog->get_items() as $content) {
            if ($matches !== null && !isset($matches[$content->get_id()])) {
                continue;
            }
            if ($withfilters && $language !== '' && (string)$content->get_language() !== $language) {
                continue;
            }
            if ($withfilters && $category !== '' && (string)$content->get_category_id() !== $category) {
                continue;
            }
            if ($withfilters && !$filter->matches_duration($content->get_duration_seconds())) {
                continue;
            }
            $items[] = $content;
        }
        return $items;
    }

    /**
     * Contents of the core catalogue that match the words of a search, searched here in the catalogue already read.
     *
     * Every word has to appear in the name, the short name or the summary of the course, in any case and with or
     * without accents, as the origin services search. core_course_search_courses is not used: it costs a call to the
     * remote site per search, its accents depend on the collation of the remote database and, past its page, it
     * would leave out courses with a UUID.
     *
     * @param provider_result $catalog Core catalogue
     * @param string $query Words
     * @return array|null Content ids as keys; null without words (every course matches)
     */
    private function core_match(provider_result $catalog, string $query): ?array {
        $query = core_text::substr(trim($query), 0, self::CORE_QUERY_MAX_LENGTH);
        $words = array_slice(preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::CORE_QUERY_MAX_WORDS);
        $words = array_map(static fn(string $word): string => self::normalise($word), $words);
        if (!$words) {
            return null;
        }

        $key = implode(' ', $words);
        if (!isset($this->corematches[$key])) {
            $ids = [];
            foreach ($catalog->get_items() as $content) {
                $text = self::get_search_text($content);
                foreach ($words as $word) {
                    if (strpos($text, $word) === false) {
                        continue 2;
                    }
                }
                $ids[$content->get_id()] = true;
            }
            // Only the last one is kept: a request searches once, and the filter options reuse it.
            $this->corematches = [$key => $ids];
        }
        return $this->corematches[$key];
    }

    /**
     * Text of a core content the words of a search are looked for in: name, short name and summary, normalised.
     *
     * @param content $content Content
     * @return string
     */
    private static function get_search_text(content $content): string {
        // A space before each tag, so the words of two paragraphs do not join.
        $summary = strip_tags(str_replace('<', ' <', (string)$content->get_description()));
        $summary = html_entity_decode($summary, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $shortname = (string)($content->get_raw()['shortname'] ?? '');
        return self::normalise($content->get_name() . ' ' . $shortname . ' ' . $summary);
    }

    /**
     * Text in lower case and without accents, so "Gestión" and "GESTION" match.
     *
     * @param string $text Text
     * @return string
     */
    private static function normalise(string $text): string {
        // Transliterating is the slow part, and plain ASCII needs none.
        if (preg_match('/[^\x00-\x7F]/', $text)) {
            $ascii = (string)core_text::specialtoascii($text);
            // It fails as a whole on some characters: then the text is compared as it is.
            $text = $ascii !== '' ? $ascii : $text;
        }
        return core_text::strtolower($text);
    }

    /**
     * Core catalogue: from the cache of the catalogue or, if it is not there, from the remote site.
     *
     * @param bool $reread Whether to read it from the remote site even if it is cached, and replace the cached copy
     * @return provider_result
     * @throws moodle_exception
     */
    private function get_core_catalog(bool $reread = false): provider_result {
        $cache = new provider_cache($this);
        $catalog = $reread ? null : $cache->get();
        if ($catalog === null) {
            $client = $this->get_client();
            try {
                $catalog = $this->fetch_core_catalog($client);
            } catch (moodle_exception $e) {
                $this->log_failure($e, $client);
                throw $e;
            }
            $cache->set($catalog);
            // The matches of a search were found in the catalogue read before.
            $this->corematches = [];
        }
        return $catalog;
    }

    /**
     * Whether the cached core catalogue is old enough to read it again for an id it lacks.
     *
     * Without a cached copy (the catalogue keeps none, or it has just been read) there is nothing newer to get.
     *
     * @return bool
     */
    private function is_core_catalog_old(): bool {
        $time = (new provider_cache($this))->get_time();
        return $time !== null && $time + self::CORE_REREAD_AFTER <= di::get(clock::class)->time();
    }

    /**
     * Read every course of the remote site and keep the visible ones whose custom field holds a UUID.
     *
     * A course whose field holds something else is counted in $invaliduuids; a UUID repeated in two courses is
     * listed once.
     *
     * @param client $client Client of the remote site
     * @return provider_result
     * @throws moodle_exception
     */
    private function fetch_core_catalog(client $client): provider_result {
        $answer = (array)$client->call('core_course_get_courses_by_field', ['field' => '', 'value' => '']);
        $field = $this->get_uuid_field();
        $base = $client->get_base_url();

        $this->invaliduuids = 0;
        $items = [];
        foreach ((array)($answer['courses'] ?? []) as $course) {
            $course = (array)$course;
            if (isset($course['visible']) && empty($course['visible'])) {
                // Only users who can edit the course get "visible": a hidden course is not offered.
                continue;
            }
            $content = course_mapper::from_core($course, $field, $base);
            if (!$content) {
                if (course_mapper::get_custom_field($course, $field) !== '') {
                    $this->invaliduuids++;
                }
                continue;
            }
            if (!isset($items[$content->get_id()])) {
                $items[$content->get_id()] = $content;
            }
        }
        return provider_result::from_items(array_values($items));
    }

    /**
     * Contents keyed by id.
     *
     * @param content[] $items Contents
     * @return content[]
     */
    private function index(array $items): array {
        $indexed = [];
        foreach ($items as $content) {
            $indexed[$content->get_id()] = $content;
        }
        return $indexed;
    }
}
