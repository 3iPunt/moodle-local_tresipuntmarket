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

use core\check\result;
use local_tresipuntmarket\content;
use local_tresipuntmarket\deploy\deploy_options;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\search\duration_range;
use local_tresipuntmarket\search\provider_cache;
use local_tresipuntmarket\search\search_filter;
use tresipuntmarket_moodle\requests\client;
use tresipuntmarket_moodle\tests\fake_client;
use tresipuntmarket_moodle\tests\testable_moodle;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/testable_moodle.php');
require_once($CFG->dirroot . '/mod/lti/locallib.php');

/**
 * Tests of the Moodle connector with simulated answers of the remote site, without network.
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \tresipuntmarket_moodle\moodle
 * @covers      \tresipuntmarket_moodle\course_mapper
 * @covers      \tresipuntmarket_moodle\requests\client
 * @covers      \tresipuntmarket_moodle\check\remotestatus
 */
final class moodle_test extends \advanced_testcase {
    /** @var string URL of the simulated remote site. */
    private const URL = 'https://origin.example.com';

    /** @var string Token of the catalogue, made up for each test. */
    private string $token = '';

    /**
     * Reset the simulated site.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        fake_client::reset();
        // Made up at runtime: no credential-looking literal in the repository.
        $this->token = random_string(32);
    }

    /**
     * A connector with a catalogue of the given mode.
     *
     * @param string $mode moodle::MODE_ORIGIN or moodle::MODE_CORE
     * @param array $record Extra catalogue fields
     * @return testable_moodle
     */
    private function create_connector(string $mode = moodle::MODE_ORIGIN, array $record = []): testable_moodle {
        $this->resetAfterTest();
        /** @var \local_tresipuntmarket_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $catalog = $generator->create_catalog($record + [
            'provider' => 'moodle',
            'name' => 'Remote campus',
            'config' => ['url' => self::URL . '/', 'mode' => $mode, 'uuidfield' => 'tmarket_uuid'],
            'secrets' => ['token' => $this->token],
        ]);
        return new testable_moodle($catalog);
    }

    /**
     * A UUID v4, as enrol_lti creates them.
     *
     * @param int $n Number that makes it unique in the test
     * @return string
     */
    private static function uuid(int $n): string {
        return sprintf('0000000%d-0000-4000-8000-%012d', $n, $n);
    }

    /**
     * A course as the origin services return it.
     *
     * @param int $n Number of the course
     * @param array $fields Fields to change
     * @return array
     */
    private static function origin_course(int $n, array $fields = []): array {
        return $fields + [
            'uuid' => self::uuid($n),
            'courseid' => 100 + $n,
            'name' => 'Course ' . $n,
            'shortname' => 'C' . $n,
            'summary' => '<p>Summary ' . $n . '</p>',
            'imageurl' => '',
            'lang' => 'es',
            'categoryid' => 7,
            'categoryname' => 'Skills',
            'duration' => 3600,
            'activities' => 4,
            'timemodified' => 1,
        ];
    }

    /**
     * Site info of a remote site whose service has the given functions.
     *
     * @param string[] $functions Functions of the service of the token
     * @return array
     */
    private static function site_info(array $functions): array {
        return [
            'sitename' => 'Content campus',
            'release' => '5.1',
            'functions' => array_map(static fn($name) => ['name' => $name, 'version' => '1'], $functions),
        ];
    }

    /**
     * Status of a remote site that shares its courses.
     *
     * @param array $fields Fields to change
     * @return array
     */
    private static function origin_status(array $fields = []): array {
        return $fields + [
            'sharing' => true,
            'categoryset' => true,
            'enrolltienabled' => true,
            'authltienabled' => true,
            'courses' => 8,
            'launchurl' => self::URL . '/enrol/lti/launch.php',
            'release' => '1.0.1',
            'version' => 2026120100,
            'forcelogin' => false,
            'frameembedding' => true,
        ];
    }

    /**
     * Origin mode: the search goes to the origin service, paginated there (page from 0), and maps the courses.
     *
     * @return void
     */
    public function test_origin_search(): void {
        $connector = $this->create_connector();
        fake_client::$answers['local_tresipuntmarket_origin_search_courses'] = [
            'total' => 12,
            'page' => 1,
            'perpage' => 5,
            'courses' => [self::origin_course(1), self::origin_course(2, ['uuid' => 'not-a-uuid'])],
            'languages' => [['code' => 'es', 'count' => 12]],
            'categories' => [['id' => 7, 'name' => 'Skills', 'count' => 12]],
        ];

        $filter = new search_filter('leader', 'es', null, '7', 2, 5);
        $result = $connector->search($filter);

        $this->assertTrue($result->is_already_paginated());
        $this->assertSame(12, $result->get_total());
        $items = $result->get_items();
        $this->assertCount(1, $items);
        $this->assertSame(self::uuid(1), $items[0]->get_id());
        $this->assertSame('Course 1', $items[0]->get_name());
        $this->assertSame('es', $items[0]->get_language());
        $this->assertSame('7', $items[0]->get_category_id());
        $this->assertSame(3600, $items[0]->get_duration_seconds());
        $this->assertSame(4, $items[0]->get_raw()['activities']);

        $this->assertSame([
            'query' => 'leader',
            'lang' => 'es',
            'categoryid' => '7',
            'page' => '1',
            'perpage' => '5',
        ], fake_client::$calls[0]['params']);
        $this->assertSame(1, fake_client::$tokensent);

        // The filters reuse the same answer.
        $filters = $connector->get_available_filters($filter)->to_array();
        $this->assertCount(1, fake_client::$calls);
        $this->assertSame('es', $filters['languages'][0]['value']);
        $this->assertSame('Skills', $filters['categories'][0]['label']);
    }

    /**
     * Origin mode: the duration goes to the origin only when one is chosen; the bars come from the durations of its
     * answer, whatever the duration chosen.
     *
     * @return void
     */
    public function test_origin_duration(): void {
        $connector = $this->create_connector();
        fake_client::$answers['local_tresipuntmarket_origin_search_courses'] = [
            'total' => 5,
            'page' => 0,
            'perpage' => 20,
            'courses' => [self::origin_course(1)],
            'languages' => [],
            'categories' => [],
            'durations' => [
                ['seconds' => 0, 'count' => 1],
                ['seconds' => 1800, 'count' => 2],
                ['seconds' => 7200, 'count' => 2],
            ],
        ];

        $any = new search_filter();
        $connector->search($any);
        $this->assertArrayNotHasKey('durationmin', fake_client::$calls[0]['params']);
        $duration = $connector->get_available_filters($any)->to_array()['duration'];
        $this->assertSame([true, true, 4, 1], [$duration['supported'], $duration['show'], $duration['total'],
            $duration['unknown']]);
        $this->assertSame([1800, 7200], [$duration['bins'][0]['from'], end($duration['bins'])['to']]);

        $chosen = new search_filter('', null, duration_range::create(1800, null));
        $connector->search($chosen);
        $this->assertSame(['durationmin' => '1800', 'durationmax' => '0'], array_intersect_key(
            fake_client::$calls[1]['params'],
            ['durationmin' => 0, 'durationmax' => 0]
        ));
        $this->assertTrue($connector->get_available_filters($chosen)->get_duration()->is_shown());
        $this->assertCount(2, fake_client::$calls, 'The filters reuse the answer of the search.');
    }

    /**
     * Origin mode with an origin site older than the duration filter: it rejects the parameters, the search is repeated
     * without them, nothing goes to the error log and the filter is not offered (the host then drops the duration).
     * Any other failure is still a failure.
     *
     * @return void
     */
    public function test_origin_without_duration(): void {
        global $DB;
        $connector = $this->create_connector();
        fake_client::$answers['local_tresipuntmarket_origin_search_courses'] = static fn(array $params): array =>
            isset($params['durationmin']) ? [
                'exception' => 'invalid_parameter_exception',
                'errorcode' => 'invalidparameter',
                'message' => 'Invalid parameter value detected',
            ] : [
                'total' => 2,
                'page' => 0,
                'perpage' => 20,
                'courses' => [self::origin_course(1), self::origin_course(2)],
                'languages' => [],
                'categories' => [],
            ];

        $filter = new search_filter('', null, duration_range::create(null, 600));
        $this->assertCount(2, $connector->search($filter)->get_items());
        $this->assertSame([true, false], array_map(
            static fn(array $call) => isset($call['params']['durationmin']),
            fake_client::$calls
        ));
        $this->assertFalse($connector->get_available_filters($filter)->get_duration()->is_supported());
        $this->assertCount(2, fake_client::$calls);
        $this->assertSame(0, $DB->count_records(error_logger::TABLE, ['catalogid' => $connector->get_catalog()->get('id')]));

        fake_client::$answers['local_tresipuntmarket_origin_search_courses'] = [
            'exception' => 'moodle_exception',
            'errorcode' => 'origin_notsharing',
            'message' => 'This site does not share its courses.',
        ];
        try {
            $connector->search(new search_filter('other', null, duration_range::create(null, 600)));
            $this->fail('The search should fail.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_remote_notsharing', $e->errorcode);
        }
        $this->assertSame(1, $DB->count_records(error_logger::TABLE, ['catalogid' => $connector->get_catalog()->get('id')]));
    }

    /**
     * Origin mode: contents by UUID, without asking for ids that are not UUIDs; launched with "id=<uuid>".
     *
     * @return void
     */
    public function test_origin_contents_and_launch_parameters(): void {
        $connector = $this->create_connector();
        fake_client::$answers['local_tresipuntmarket_origin_get_courses'] = ['courses' => [self::origin_course(3)]];

        $catalogid = (int)$connector->get_catalog()->get('id');
        $contents = $connector->get_contents([$catalogid . ':' . self::uuid(3), 'goodhabitz:123']);

        $this->assertCount(1, $contents);
        $this->assertSame(['uuids' => [self::uuid(3)]], fake_client::$calls[0]['params']);
        $this->assertSame(['id' => self::uuid(3)], $connector->get_lti_custom_parameters($contents[0], 'complete'));
        $this->assertSame(['single'], moodle::get_import_types());
    }

    /**
     * A course as core_course_get_courses_by_field returns it, with the UUID in its custom field.
     *
     * @param int $id Course id
     * @param string $uuid Value of the UUID field
     * @param array $fields Fields to change
     * @return array
     */
    private static function core_course(int $id, string $uuid, array $fields = []): array {
        return $fields + [
            'id' => $id,
            'fullname' => 'Course ' . $id,
            'shortname' => 'C' . $id,
            'summary' => '',
            'categoryid' => 2,
            'categoryname' => 'A',
            'customfields' => [['shortname' => 'tmarket_uuid', 'value' => $uuid, 'valueraw' => $uuid]],
        ];
    }

    /**
     * Ids of some contents.
     *
     * @param content[] $contents Contents
     * @return string[]
     */
    private static function ids(array $contents): array {
        return array_values(array_map(static fn($content) => $content->get_id(), $contents));
    }

    /**
     * Core mode: only visible courses whose custom field holds a UUID, filtered and searched here.
     *
     * @return void
     */
    public function test_core_catalogue(): void {
        $connector = $this->create_connector(moodle::MODE_CORE);
        $field = static fn($value) => ['customfields' => [['shortname' => 'tmarket_uuid', 'value' => $value,
            'valueraw' => $value]]];
        fake_client::$answers['core_course_get_courses_by_field'] = ['courses' => [
            ['id' => 11, 'fullname' => 'Published', 'categoryid' => 2, 'categoryname' => 'A', 'lang' => 'en',
                'summary' => '<p>One</p>'] + $field(self::uuid(1)),
            ['id' => 12, 'fullname' => 'Without field', 'categoryid' => 2, 'categoryname' => 'A'],
            ['id' => 13, 'fullname' => 'Wrong value', 'categoryid' => 2, 'categoryname' => 'A'] + $field('abc'),
            ['id' => 14, 'fullname' => 'Hidden', 'categoryid' => 2, 'categoryname' => 'A', 'visible' => 0] +
                $field(self::uuid(4)),
            ['id' => 15, 'fullname' => 'Other category', 'categoryid' => 3, 'categoryname' => 'B', 'lang' => 'es'] +
                $field(self::uuid(5)),
        ]];

        $all = $connector->search(new search_filter());
        $this->assertFalse($all->is_already_paginated());
        $this->assertSame([self::uuid(1), self::uuid(5)], array_map(fn($c) => $c->get_id(), $all->get_items()));

        $bycategory = $connector->search(new search_filter('', null, null, '2'));
        $this->assertSame([self::uuid(1)], array_map(fn($c) => $c->get_id(), $bycategory->get_items()));

        $bywords = $connector->search(new search_filter('other'));
        $this->assertSame([self::uuid(5)], array_map(fn($c) => $c->get_id(), $bywords->get_items()));
        // The words are searched in the cached catalogue: the remote site is read once.
        $this->assertSame(['core_course_get_courses_by_field'], array_column(fake_client::$calls, 'function'));

        $filters = $connector->get_available_filters(new search_filter())->to_array();
        $this->assertEqualsCanonicalizing(['en', 'es'], array_column($filters['languages'], 'value'));
        $this->assertEqualsCanonicalizing(['A', 'B'], array_column($filters['categories'], 'label'));

        $result = $connector->test_connection();
        $this->assertFalse($result->is_ok(), 'The service of the token lacks the core functions.');
        fake_client::$answers[moodle::SITE_INFO_FUNCTION] = self::site_info(moodle::CORE_FUNCTIONS);
        $result = $connector->test_connection();
        $this->assertTrue($result->is_ok(), $result->get_message());
        $this->assertSame(2, $result->get_details()['courses']);
        $this->assertSame(1, $result->get_details()['invaliduuids']);
        $this->assertNotContains('core_course_search_courses', moodle::CORE_FUNCTIONS);
    }

    /**
     * Core mode: the duration (custom field in minutes) filters here, and the bars count the courses of the words,
     * the language and the category, whatever the duration chosen.
     *
     * @return void
     */
    public function test_core_duration(): void {
        $connector = $this->create_connector(moodle::MODE_CORE);
        $course = fn(int $id, string $lang, string $minutes): array => self::core_course($id, self::uuid($id), [
            'lang' => $lang,
            'customfields' => [
                ['shortname' => 'tmarket_uuid', 'value' => self::uuid($id), 'valueraw' => self::uuid($id)],
                ['shortname' => 'tmarket_duration', 'value' => $minutes, 'valueraw' => $minutes],
            ],
        ]);
        fake_client::$answers['core_course_get_courses_by_field'] = ['courses' => [
            $course(1, 'en', '30'),
            $course(2, 'en', '60'),
            $course(3, 'es', '90'),
            $course(4, 'es', '180'),
            $course(5, 'en', ''),
        ]];

        $found = fn(search_filter $filter): array => self::ids($connector->search($filter)->get_items());
        $between = new search_filter('', null, duration_range::create(30 * MINSECS, 90 * MINSECS));
        $this->assertSame([self::uuid(2), self::uuid(3)], $found($between));
        $this->assertSame([self::uuid(3)], $found(new search_filter('', 'es', duration_range::create(null, 90 * MINSECS))));
        $this->assertCount(5, $found(new search_filter()));

        $chosen = new search_filter('', 'en', duration_range::create(null, 30 * MINSECS));
        $duration = $connector->get_available_filters($chosen)->to_array()['duration'];
        $this->assertSame([2, 1], [$duration['total'], $duration['unknown']]);
        $this->assertSame([30 * MINSECS, HOURSECS], [$duration['bins'][0]['from'], end($duration['bins'])['to']]);
        $this->assertSame(['core_course_get_courses_by_field'], array_column(fake_client::$calls, 'function'));
    }

    /**
     * Core mode: every word has to be in the name, the short name or the summary, in any case and with or without
     * accents, and nothing is asked to the remote site but its catalogue.
     *
     * @return void
     */
    public function test_core_search_ignores_case_and_accents(): void {
        $connector = $this->create_connector(moodle::MODE_CORE);
        fake_client::$answers['core_course_get_courses_by_field'] = ['courses' => [
            self::core_course(21, self::uuid(1), ['fullname' => 'Gestión del tiempo', 'shortname' => 'GT-01',
                'summary' => '<p>Planificación</p><p>semanal</p>']),
            self::core_course(22, self::uuid(2), ['fullname' => 'Economía básica', 'shortname' => 'ECO',
                'summary' => '<p>Ahorro &amp; inversi&oacute;n</p>']),
            self::core_course(23, self::uuid(3), ['fullname' => 'Leadership', 'shortname' => 'LEAD']),
        ]];

        $search = fn(string $query): array => self::ids($connector->search(new search_filter($query))->get_items());

        $this->assertSame([self::uuid(1)], $search('gestion'));
        $this->assertSame([self::uuid(1)], $search('GESTIÓN   Tiempo'));
        $this->assertSame([self::uuid(2)], $search('ECONOMIA'));
        $this->assertSame([self::uuid(1)], $search('gt-01'), 'The short name is searched too.');
        $this->assertSame([self::uuid(2)], $search('inversión ahorro'), 'The summary is searched as plain text.');
        $this->assertSame([self::uuid(1)], $search('semanal planificacion'));
        $this->assertSame([], $search('planificacionsemanal'), 'The words of two paragraphs do not join.');
        $this->assertSame([], $search('tiempo leadership'), 'Every word has to match.');
        $this->assertSame([self::uuid(1), self::uuid(2), self::uuid(3)], $search('  '));
        $this->assertSame(['core_course_get_courses_by_field'], array_column(fake_client::$calls, 'function'));
    }

    /**
     * Core mode: a search finds every course with a UUID, however many match (the remote search stopped at 1000).
     *
     * @return void
     */
    public function test_core_search_finds_every_match(): void {
        $connector = $this->create_connector(moodle::MODE_CORE);
        $courses = [];
        for ($n = 1; $n <= 1001; $n++) {
            $courses[] = self::core_course(100 + $n, sprintf('%08d-0000-4000-8000-%012d', $n, $n));
        }
        fake_client::$answers['core_course_get_courses_by_field'] = ['courses' => $courses];

        $this->assertCount(1001, $connector->search(new search_filter('course'))->get_items());
    }

    /**
     * Core mode: an id the cached catalogue lacks reads it again only if the copy is some minutes old, replacing it.
     *
     * @return void
     */
    public function test_core_contents_reread_is_limited(): void {
        $connector = $this->create_connector(moodle::MODE_CORE);
        $answer = static fn(array $uuids): array => ['courses' => array_map(
            static fn(int $n): array => self::core_course(10 + $n, self::uuid($n)),
            $uuids
        )];
        fake_client::$answers['core_course_get_courses_by_field'] = $answer([1]);
        $reads = static fn(): int => count(array_filter(
            fake_client::$calls,
            static fn(array $call): bool => $call['function'] === 'core_course_get_courses_by_field'
        ));

        $this->assertSame([self::uuid(1)], self::ids($connector->get_contents_by_ids([self::uuid(1)])));
        $this->assertSame(1, $reads());

        // Published in the remote site after the copy, or made up: with a recent copy neither is looked for there.
        fake_client::$answers['core_course_get_courses_by_field'] = $answer([1, 2]);
        $this->assertSame([], $connector->get_contents_by_ids([self::uuid(2)]));
        $this->assertSame([], $connector->get_contents_by_ids([self::uuid(9)]));
        $this->assertSame([self::uuid(1)], self::ids($connector->get_contents_by_ids([self::uuid(1), self::uuid(9)])));
        $this->assertSame(1, $reads());

        // Some minutes later the catalogue is read again, once, and the copy replaced.
        $this->mock_clock_with_frozen(time() + 6 * MINSECS);
        $this->assertSame([self::uuid(2)], self::ids($connector->get_contents_by_ids([self::uuid(2)])));
        $this->assertSame(2, $reads());
        $cached = (new provider_cache($connector))->get();
        $this->assertSame([self::uuid(1), self::uuid(2)], self::ids($cached->get_items()));

        // The new copy is recent again: a made-up id does not read it.
        $this->mock_clock_with_frozen(time());
        $this->assertSame([], $connector->get_contents_by_ids([self::uuid(9)]));
        $this->assertSame(2, $reads());
    }

    /**
     * The request verifies the certificate of the remote site: the token travels in it.
     *
     * @return void
     */
    public function test_request_verifies_certificate(): void {
        $client = new fake_client('https://origin.example.com', 'secret', 15);
        $options = $client->curl_options();
        $this->assertTrue($options['CURLOPT_SSL_VERIFYPEER']);
        $this->assertSame(2, $options['CURLOPT_SSL_VERIFYHOST']);
        $this->assertSame(15, $options['CURLOPT_TIMEOUT']);
        $this->assertSame(10, $options['CURLOPT_CONNECTTIMEOUT']);
    }

    /**
     * The connection test of an origin that shares its courses.
     *
     * @return void
     */
    public function test_connection_ok(): void {
        $connector = $this->create_connector();
        fake_client::$answers[moodle::SITE_INFO_FUNCTION] = self::site_info(moodle::ORIGIN_FUNCTIONS);
        fake_client::$answers['local_tresipuntmarket_origin_get_status'] = self::origin_status();

        $result = $connector->test_connection();

        $this->assertTrue($result->is_ok(), $result->get_message());
        $a = (object)['site' => 'Content campus', 'count' => 8, 'field' => 'tmarket_uuid'];
        $this->assertSame(get_string('connection_ok_origin', 'tresipuntmarket_moodle', $a), $result->get_message());
        $this->assertSame(8, $result->get_details()['courses']);
        $this->assertStringNotContainsString($this->token, json_encode($result->to_array()));
    }

    /**
     * An origin that works but cannot show images or be embedded: the test passes and says so.
     *
     * @return void
     */
    public function test_connection_notes(): void {
        $connector = $this->create_connector();
        fake_client::$answers[moodle::SITE_INFO_FUNCTION] = self::site_info(moodle::ORIGIN_FUNCTIONS);
        fake_client::$answers['local_tresipuntmarket_origin_get_status'] = self::origin_status([
            'forcelogin' => true,
            'frameembedding' => false,
        ]);

        $result = $connector->test_connection();

        $this->assertTrue($result->is_ok());
        $message = $result->get_message();
        $this->assertStringContainsString(get_string('connection_note_forcelogin', 'tresipuntmarket_moodle'), $message);
        $this->assertStringContainsString(get_string('connection_note_frames', 'tresipuntmarket_moodle'), $message);
    }

    /**
     * Data for test_connection_explains().
     *
     * @return array[] Answers of the remote site, the string the message must hold and its parameter
     */
    public static function connection_failures_provider(): array {
        $siteinfo = self::site_info(moodle::ORIGIN_FUNCTIONS);
        $host = 'origin.example.com';
        return [
            'URL that is not a Moodle site' => [
                [moodle::SITE_INFO_FUNCTION => ['response' => ['body' => '<html></html>']]],
                'error_notjson',
                $host,
            ],
            'site that does not answer in time' => [
                [moodle::SITE_INFO_FUNCTION => ['response' => ['errno' => 28, 'http' => 0, 'error' => 'timeout']]],
                'error_timeout',
                ['host' => $host, 'seconds' => client::DEFAULT_TIMEOUT],
            ],
            'web services disabled' => [
                [moodle::SITE_INFO_FUNCTION => ['response' => ['http' => 403]]],
                'error_rest',
                $host,
            ],
            'wrong token' => [
                [moodle::SITE_INFO_FUNCTION => ['exception' => 'moodle_exception', 'errorcode' => 'invalidtoken',
                    'message' => 'Invalid token']],
                'error_token',
                null,
            ],
            'token of another service' => [
                [moodle::SITE_INFO_FUNCTION => self::site_info(['core_course_get_courses_by_field'])],
                'error_missingorigin',
                implode(', ', moodle::ORIGIN_FUNCTIONS),
            ],
            'user without local/tresipuntmarket:consume' => [
                [moodle::SITE_INFO_FUNCTION => $siteinfo, 'local_tresipuntmarket_origin_get_status' => [
                    'exception' => 'required_capability_exception', 'errorcode' => 'nopermissions',
                    'message' => 'Sorry']],
                'error_consume',
                null,
            ],
            'origin without "Share my courses"' => [
                [moodle::SITE_INFO_FUNCTION => $siteinfo,
                    'local_tresipuntmarket_origin_get_status' => self::origin_status(['sharing' => false, 'courses' => 0])],
                'error_remote_notsharing',
                null,
            ],
            'origin without shared category' => [
                [moodle::SITE_INFO_FUNCTION => $siteinfo,
                    'local_tresipuntmarket_origin_get_status' => self::origin_status(['categoryset' => false])],
                'error_remote_nocategory',
                null,
            ],
            'origin with enrol_lti disabled' => [
                [moodle::SITE_INFO_FUNCTION => $siteinfo,
                    'local_tresipuntmarket_origin_get_status' => self::origin_status(['enrolltienabled' => false])],
                'error_remote_lti',
                null,
            ],
        ];
    }

    /**
     * The connection test says in plain words what to fix.
     *
     * @dataProvider connection_failures_provider
     * @param array $answers Answers of the remote site
     * @param string $stringid String of tresipuntmarket_moodle the message must hold
     * @param string|array|null $a Parameter of the string
     * @return void
     */
    public function test_connection_explains(array $answers, string $stringid, $a): void {
        $connector = $this->create_connector();
        fake_client::$answers = $answers;

        $result = $connector->test_connection();

        $this->assertFalse($result->is_ok());
        $reason = get_string($stringid, 'tresipuntmarket_moodle', is_array($a) ? (object)$a : $a);
        // In PHPUnit a moodle_exception adds its debug info after the message: compare the start.
        $expected = get_string('connection_failed', 'local_tresipuntmarket', $reason);
        $this->assertStringStartsWith($expected, $result->get_message());
        $this->assertStringNotContainsString($this->token, json_encode($result->to_array()));
    }

    /**
     * A failed search goes to the error log of the catalogue, without the token.
     *
     * @return void
     */
    public function test_failure_is_logged_without_token(): void {
        global $DB;
        $connector = $this->create_connector();
        fake_client::$answers['local_tresipuntmarket_origin_search_courses'] = [
            'exception' => 'moodle_exception',
            'errorcode' => 'origin_notsharing',
            'message' => 'This site does not share its courses.',
        ];

        try {
            $connector->search(new search_filter());
            $this->fail('The search should fail.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_remote_notsharing', $e->errorcode);
        }

        $logs = $DB->get_records(error_logger::TABLE, ['catalogid' => $connector->get_catalog()->get('id')]);
        $this->assertCount(1, $logs);
        $log = reset($logs);
        $this->assertSame(error_logger::TYPE_API, $log->type);
        $this->assertStringNotContainsString($this->token, $log->message . $log->details);
    }

    /**
     * Importing a course creates a course here with an LTI 1.3 activity that launches it with "id=<uuid>".
     *
     * @return void
     */
    public function test_deploy_launches_by_uuid(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \mod_lti_generator $ltigenerator */
        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('mod_lti');
        $typeid = $ltigenerator->create_tool_types([
            'name' => 'Content campus',
            'baseurl' => self::URL . '/enrol/lti/launch.php',
            'state' => LTI_TOOL_STATE_CONFIGURED,
            'ltiversion' => LTI_VERSION_1P3,
            'course' => SITEID,
        ]);
        $connector = $this->create_connector(moodle::MODE_ORIGIN, ['ltitypeid' => $typeid]);
        fake_client::$answers['local_tresipuntmarket_origin_get_courses'] = ['courses' => [self::origin_course(6)]];
        $category = $this->getDataGenerator()->create_category();
        $content = $connector->get_contents([self::uuid(6)])[0];

        $result = $connector->deploy($content, new deploy_options($category->id, 'single'));

        $course = get_course($result['courseid']);
        $this->assertSame('Course 6', $course->fullname);
        $this->assertSame('singleactivity', $course->format);
        $cm = $DB->get_record('course_modules', ['id' => $result['cmid']], '*', MUST_EXIST);
        $lti = $DB->get_record('lti', ['id' => $cm->instance], '*', MUST_EXIST);
        $this->assertSame('id=' . self::uuid(6), $lti->instructorcustomparameters);
        $this->assertSame((int)$typeid, (int)$lti->typeid);
        $this->assertSame('tmarket:' . $connector->get_catalog()->get('id') . ':' . self::uuid(6), $cm->idnumber);

        // A remote course is one activity: a course with sections is refused.
        $this->expectExceptionMessage(get_string('importtypenotsupported', 'local_tresipuntmarket', 'multi'));
        $connector->deploy($content, new deploy_options($category->id, 'multi', 'topics'));
    }

    /**
     * Defaults of the connector: generic logo and the connection fields.
     *
     * @return void
     */
    public function test_definition(): void {
        $this->assertStringEndsWith('/provider/moodle/pix/logo.png', moodle::get_default_logo_url()->out(false));
        // The icon is the kind of provider, the plugin icon; the logo above is what a catalogue may replace.
        $this->assertStringContainsString('tresipuntmarket_moodle', moodle::get_provider_icon_url()->out(false));
        $this->assertStringEndsWith('/icon', moodle::get_provider_icon_url()->out(false));
        $fields = array_column(moodle::get_config_definition(), null, 'name');
        $this->assertSame(['url', 'token', 'mode', 'uuidfield', 'timeout'], array_keys($fields));
        $this->assertSame('password', $fields['token']['type']);
        $this->assertSame(moodle::MODE_ORIGIN, $fields['mode']['default']);
        $this->assertSame(moodle::DEFAULT_UUID_FIELD, $fields['uuidfield']['default']);
        $this->assertInstanceOf(catalog::class, $this->create_connector()->get_catalog());
    }

    /**
     * An origin older than the catalogue provider (no "client" nor "identity"): the test passes as before, without
     * identity nor access in the details, and only what it said is kept.
     *
     * @return void
     */
    public function test_connection_origin_without_provider_fields(): void {
        $connector = $this->create_connector();
        fake_client::$answers[moodle::SITE_INFO_FUNCTION] = self::site_info(moodle::ORIGIN_FUNCTIONS);
        fake_client::$answers['local_tresipuntmarket_origin_get_status'] = self::origin_status();

        $result = $connector->test_connection();

        $this->assertTrue($result->is_ok(), $result->get_message());
        $details = $result->get_details();
        foreach (['identityname', 'identitydescription', 'identitycolor', 'accessstate', 'accessvaliduntil'] as $name) {
            $this->assertArrayNotHasKey($name, $details);
        }
        $stored = moodle::get_origin_status((int)$connector->get_catalog()->get('id'));
        $this->assertTrue($stored['frameembedding']);
        $this->assertArrayNotHasKey('tokenvaliduntil', $stored);
    }

    /**
     * An origin with the catalogue provider: the identity goes in the details (a colour that is not #rrggbb does not),
     * an access that expires soon adds a note, and what it said is kept for the Health.
     *
     * @return void
     */
    public function test_connection_identity_and_expiry(): void {
        $connector = $this->create_connector();
        $expires = time() + 10 * DAYSECS;
        fake_client::$answers[moodle::SITE_INFO_FUNCTION] = self::site_info(moodle::ORIGIN_FUNCTIONS);
        fake_client::$answers['local_tresipuntmarket_origin_get_status'] = self::origin_status([
            'client' => ['state' => 'active', 'tokenvaliduntil' => $expires, 'scope' => 'selection'],
            'identity' => ['name' => 'Campus catalogue', 'description' => 'Courses for teams', 'color' => '#1a5276'],
        ]);

        $result = $connector->test_connection();

        $this->assertTrue($result->is_ok(), $result->get_message());
        $details = $result->get_details();
        $this->assertSame('Campus catalogue', $details['identityname']);
        $this->assertSame('Courses for teams', $details['identitydescription']);
        $this->assertSame('#1A5276', $details['identitycolor']);
        $this->assertSame('active', $details['accessstate']);
        $this->assertSame($expires, $details['accessvaliduntil']);
        $expiry = moodle::get_expiry($expires);
        $this->assertSame(10, $expiry->days);
        $this->assertStringContainsString(
            get_string('connection_note_expiry', 'tresipuntmarket_moodle', $expiry),
            $result->get_message()
        );
        $stored = moodle::get_origin_status((int)$connector->get_catalog()->get('id'));
        $this->assertSame($expires, $stored['tokenvaliduntil']);
        $this->assertStringNotContainsString($this->token, json_encode($result->to_array()));

        // Far from expiring, and with a colour that is not one: no note, no colour.
        fake_client::$answers['local_tresipuntmarket_origin_get_status'] = self::origin_status([
            'client' => ['state' => 'active', 'tokenvaliduntil' => time() + 200 * DAYSECS, 'scope' => 'all'],
            'identity' => ['name' => 'Campus catalogue', 'description' => '', 'color' => 'orange'],
        ]);
        $result = $connector->test_connection();
        $this->assertStringNotContainsString(
            get_string('connection_note_expiry', 'tresipuntmarket_moodle', $expiry),
            $result->get_message()
        );
        $this->assertArrayNotHasKey('identitycolor', $result->get_details());
        $this->assertArrayNotHasKey('identitydescription', $result->get_details());
    }

    /**
     * Deleting a catalogue forgets what its origin said in the last test, and only that catalogue's (TPM-042).
     *
     * @return void
     */
    public function test_delete_catalog_forgets_origin_status(): void {
        $connector = $this->create_connector();
        $other = $this->create_connector(moodle::MODE_ORIGIN, ['name' => 'Other campus']);
        fake_client::$answers[moodle::SITE_INFO_FUNCTION] = self::site_info(moodle::ORIGIN_FUNCTIONS);
        fake_client::$answers['local_tresipuntmarket_origin_get_status'] = self::origin_status([
            'client' => ['state' => 'active', 'tokenvaliduntil' => 0, 'scope' => 'all'],
        ]);
        $this->assertTrue($connector->test_connection()->is_ok());
        $this->assertTrue($other->test_connection()->is_ok());
        $catalogid = (int)$connector->get_catalog()->get('id');
        $otherid = (int)$other->get_catalog()->get('id');
        $this->assertNotNull(moodle::get_origin_status($catalogid));
        $this->assertNotNull(moodle::get_origin_status($otherid));

        catalog_manager::delete($connector->get_catalog());

        $this->assertFalse(get_config('tresipuntmarket_moodle', 'originstatus_' . $catalogid));
        $this->assertNull(moodle::get_origin_status($catalogid));
        $this->assertNotNull(moodle::get_origin_status($otherid));
    }

    /**
     * Data for test_connection_client_not_active().
     *
     * @return array[] State of the access and the string of the reason
     */
    public static function client_states_provider(): array {
        return [
            'pending' => ['pending', 'error_remote_client_pending'],
            'suspended' => ['suspended', 'error_remote_client_suspended'],
            'expired' => ['expired', 'error_remote_client_expired'],
            'revoked' => ['revoked', 'error_remote_client_revoked'],
        ];
    }

    /**
     * The access of this site is not active: the test fails and says why, in this language.
     *
     * @dataProvider client_states_provider
     * @param string $state State of the access
     * @param string $stringid String of the reason
     * @return void
     */
    public function test_connection_client_not_active(string $state, string $stringid): void {
        $connector = $this->create_connector();
        fake_client::$answers[moodle::SITE_INFO_FUNCTION] = self::site_info(moodle::ORIGIN_FUNCTIONS);
        fake_client::$answers['local_tresipuntmarket_origin_get_status'] = self::origin_status([
            'courses' => 0,
            'client' => ['state' => $state, 'tokenvaliduntil' => 0, 'scope' => 'all'],
        ]);

        $result = $connector->test_connection();

        $this->assertFalse($result->is_ok());
        $reason = get_string($stringid, 'tresipuntmarket_moodle');
        $this->assertSame(get_string('connection_failed', 'local_tresipuntmarket', $reason), $result->get_message());
        $this->assertSame($state, $result->get_details()['accessstate']);
    }

    /**
     * A search refused because the access is not active is explained, and logged with the reason of the origin.
     *
     * @return void
     */
    public function test_search_of_a_client_not_active(): void {
        global $DB;
        $connector = $this->create_connector();
        fake_client::$answers['local_tresipuntmarket_origin_search_courses'] = [
            'exception' => 'moodle_exception',
            'errorcode' => 'origin_clientinactive',
            'message' => 'The access of this site to the catalogue is not active (Suspended).',
        ];

        try {
            $connector->search(new search_filter());
            $this->fail('The search should fail.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_remote_clientinactive', $e->errorcode);
            $this->assertStringContainsString('(Suspended)', $e->getMessage());
        }
        $logs = $DB->get_records(error_logger::TABLE, ['catalogid' => $connector->get_catalog()->get('id')]);
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('(Suspended)', reset($logs)->message);
    }

    /**
     * The Health of a Moodle catalogue with what the origin said: nothing before a test; a warning for an access that
     * expires soon and for frames the origin does not allow while the catalogue embeds; an error once expired; fine
     * otherwise, also with an origin that says nothing of the access.
     *
     * @return void
     */
    public function test_remote_status_check(): void {
        $connector = $this->create_connector(moodle::MODE_ORIGIN, ['launchcontainer' => catalog::LAUNCH_EMBED]);
        $catalog = $connector->get_catalog();
        $checks = array_filter($connector->get_status_checks(), static fn($c) => $c instanceof check\remotestatus);
        $this->assertCount(1, $checks);
        $this->assertSame(result::NA, (new check\remotestatus($catalog))->get_result()->get_status());

        fake_client::$answers[moodle::SITE_INFO_FUNCTION] = self::site_info(moodle::ORIGIN_FUNCTIONS);
        $status = function (array $fields) use ($connector, $catalog): string {
            fake_client::$answers['local_tresipuntmarket_origin_get_status'] = self::origin_status($fields);
            $connector->test_connection();
            return (new check\remotestatus($catalog))->get_result()->get_status();
        };

        $this->assertSame(result::OK, $status(['frameembedding' => true]));
        $this->assertSame(result::WARNING, $status(['frameembedding' => false]));
        $soon = ['state' => 'active', 'tokenvaliduntil' => time() + 3 * DAYSECS, 'scope' => 'all'];
        $this->assertSame(result::WARNING, $status(['client' => $soon]));
        $later = ['state' => 'active', 'tokenvaliduntil' => time() + 90 * DAYSECS, 'scope' => 'all'];
        $this->assertSame(result::OK, $status(['client' => $later]));
        $past = ['state' => 'expired', 'tokenvaliduntil' => time() - DAYSECS, 'scope' => 'all'];
        $this->assertSame(result::ERROR, $status(['client' => $past]));

        // Opened in a new window, frame embedding does not matter.
        $window = $this->create_connector(moodle::MODE_ORIGIN, ['launchcontainer' => catalog::LAUNCH_WINDOW]);
        fake_client::$answers['local_tresipuntmarket_origin_get_status'] = self::origin_status(['frameembedding' => false]);
        $window->test_connection();
        $check = new check\remotestatus($window->get_catalog());
        $this->assertSame(result::OK, $check->get_result()->get_status());
    }
}
