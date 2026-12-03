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

namespace local_tresipuntmarket\local\log;

/**
 * Tests of the error log: no secret is stored, and the retention deletes the old rows.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\log\error_logger
 */
final class error_logger_test extends \advanced_testcase {
    /**
     * Sensitive keys, tokens in URLs, authentication headers and credentials never reach the database.
     *
     * @return void
     */
    public function test_details_without_secrets(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        // Made up at runtime: no credential-looking literal in the repository.
        $bearer = 'b' . random_string(12);
        $password = 'p' . random_string(12);
        $id = error_logger::log(null, error_logger::TYPE_API, 'Call failed: https://h.example/api?wstoken=tok111&course=5', [
            'api_key' => 'key222',
            'X-API-Key' => 'key333',
            'accessToken' => 'tok444',
            'request' => [
                'headers' => "Accept: application/json\nAuthorization: Bearer {$bearer}",
                'url' => 'https://user:' . $password . '@h.example/x',
            ],
            'keyword' => 'kept-keyword',
            'author' => 'kept-author',
            'http' => 401,
        ]);
        $this->assertGreaterThan(0, $id);

        $row = $DB->get_record(error_logger::TABLE, ['id' => $id]);
        $stored = $row->message . $row->details;
        foreach (['tok111', 'key222', 'key333', 'tok444', $bearer, $password] as $secret) {
            $this->assertStringNotContainsString($secret, $stored, "{$secret} must not be stored");
        }
        $details = json_decode($row->details, true);
        $this->assertSame(error_logger::REDACTED, $details['api_key']);
        $this->assertSame('kept-keyword', $details['keyword']);
        $this->assertSame('kept-author', $details['author']);
        $this->assertSame(401, $details['http']);
        $this->assertStringContainsString('course=5', $row->message);
        $this->assertSame((int)$user->id, (int)$row->userid);
        $this->assertSame(error_logger::TYPE_API, $row->type);
    }

    /**
     * The secrets of the catalogue are masked wherever the provider echoes them.
     *
     * @return void
     */
    public function test_catalog_secrets_masked(): void {
        global $DB;
        $this->resetAfterTest();

        $secret = 'z' . random_string(16);
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')
            ->create_catalog(['secrets' => ['api_key' => $secret]]);
        $id = error_logger::log(
            (int)$catalog->get('id'),
            error_logger::TYPE_CONNECTION,
            "The API refused the key {$secret}",
            ['body' => '{"error":"invalid key ' . $secret . '"}', 'list' => [$secret]]
        );

        $row = $DB->get_record(error_logger::TABLE, ['id' => $id]);
        $this->assertStringNotContainsString($secret, $row->message . $row->details);
        $this->assertStringContainsString(error_logger::REDACTED, $row->message);
        $this->assertSame((int)$catalog->get('id'), (int)$row->catalogid);
    }

    /**
     * An unknown type is a programming error: reported, not written, and the caller goes on.
     *
     * @return void
     */
    public function test_unknown_type(): void {
        $this->resetAfterTest();
        $this->assertSame(0, error_logger::log(null, 'other', 'Message'));
        $this->assertDebuggingCalled();
    }

    /**
     * The retention task deletes what is older than "errorretention" days, from 1 to 365.
     *
     * @return void
     */
    public function test_retention(): void {
        global $DB;
        $this->resetAfterTest();

        $old = error_logger::log(null, error_logger::TYPE_DEPLOY, 'Old');
        $recent = error_logger::log(null, error_logger::TYPE_DEPLOY, 'Recent');
        $DB->set_field(error_logger::TABLE, 'timecreated', time() - 40 * DAYSECS, ['id' => $old]);

        $this->assertSame(error_logger::DEFAULT_RETENTION_DAYS, error_logger::get_retention_days());

        // The 0 of earlier versions ("keep them all") is the most days, and no more than that is kept.
        set_config('errorretention', 0, 'local_tresipuntmarket');
        $this->assertSame(error_logger::MAX_RETENTION_DAYS, error_logger::get_retention_days());
        $this->assertSame(0, error_logger::cleanup());
        $this->assertTrue($DB->record_exists(error_logger::TABLE, ['id' => $old]));
        set_config('errorretention', 5000, 'local_tresipuntmarket');
        $this->assertSame(error_logger::MAX_RETENTION_DAYS, error_logger::get_retention_days());

        set_config('errorretention', 30, 'local_tresipuntmarket');
        $task = new \local_tresipuntmarket\task\cleanup_errorlog();
        $this->expectOutputRegex('/Deleted 1 error log rows older than 30 days/');
        $task->execute();
        $this->assertFalse($DB->record_exists(error_logger::TABLE, ['id' => $old]));
        $this->assertTrue($DB->record_exists(error_logger::TABLE, ['id' => $recent]));
    }

    /**
     * The same error of the same catalogue is written once per THROTTLE_SECONDS; another message, type or catalogue
     * is a row of its own.
     *
     * @return void
     */
    public function test_repeated_error_written_once(): void {
        global $DB;
        $this->resetAfterTest();

        $first = error_logger::log(null, error_logger::TYPE_API, 'The API did not answer.');
        $this->assertSame($first, error_logger::log(null, error_logger::TYPE_API, 'The API did not answer.'));
        $this->assertNotSame($first, error_logger::log(null, error_logger::TYPE_API, 'Another message.'));
        $this->assertNotSame($first, error_logger::log(null, error_logger::TYPE_LTI, 'The API did not answer.'));
        $this->assertSame(3, $DB->count_records(error_logger::TABLE));

        // Once the window is over, it is written again.
        $DB->set_field(error_logger::TABLE, 'timecreated', time() - error_logger::THROTTLE_SECONDS - 1, ['id' => $first]);
        $this->assertNotSame($first, error_logger::log(null, error_logger::TYPE_API, 'The API did not answer.'));
        $this->assertSame(4, $DB->count_records(error_logger::TABLE));
    }

    /**
     * The panel deletes what its filters show, or everything without filters.
     *
     * @return void
     */
    public function test_delete_with_filters(): void {
        global $DB;
        $this->resetAfterTest();

        $api = error_logger::log(null, error_logger::TYPE_API, 'API');
        $lti = error_logger::log(null, error_logger::TYPE_LTI, 'LTI');
        $old = error_logger::log(null, error_logger::TYPE_API, 'Old API');
        $DB->set_field(error_logger::TABLE, 'timecreated', time() - 10 * DAYSECS, ['id' => $old]);

        $this->assertSame(1, error_logger::delete(['type' => error_logger::TYPE_API, 'from' => time() - DAYSECS]));
        $this->assertFalse($DB->record_exists(error_logger::TABLE, ['id' => $api]));
        $this->assertTrue($DB->record_exists(error_logger::TABLE, ['id' => $old]));
        $this->assertSame(0, error_logger::delete(['catalogid' => 99999]));
        $this->assertSame(1, error_logger::delete(['catalogid' => -1, 'to' => time() - DAYSECS]));
        $this->assertSame(1, error_logger::delete());
        $this->assertFalse($DB->record_exists(error_logger::TABLE, ['id' => $lti]));
    }

    /**
     * Sensitive key names, whatever their writing.
     *
     * @return void
     */
    public function test_is_sensitive_key(): void {
        foreach (['api_key', 'X-API-Key', 'apiKey', 'password', 'client_secret', 'wstoken', 'Authorization'] as $key) {
            $this->assertTrue(error_logger::is_sensitive_key($key), $key);
        }
        foreach (['keyword', 'author', 'monkey', 'publickeyset', 'http', 'contentid'] as $key) {
            $this->assertFalse(error_logger::is_sensitive_key($key), $key);
        }
    }
}
