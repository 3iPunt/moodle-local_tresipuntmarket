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

namespace local_tresipuntmarket\privacy;

use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_tresipuntmarket\local\log\error_logger;

/**
 * Tests of the privacy provider: usage rows, error log and catalogues.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\privacy\provider
 */
final class provider_test extends provider_testcase {
    /** @var string Usage table. */
    private const TABLE_IMPORT = 'local_tresipuntmarket_import';

    /**
     * Data of two users: an import and an error each, and a catalogue changed by the first one.
     *
     * @return array [user one, user two, catalogue id]
     */
    private function create_data(): array {
        global $DB;

        $one = $this->getDataGenerator()->create_user();
        $two = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();

        $this->setUser($one);
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();
        $catalogid = (int)$catalog->get('id');

        foreach ([$one, $two] as $user) {
            $DB->insert_record(self::TABLE_IMPORT, (object)[
                'catalogid' => $catalogid,
                'contentid' => 'content-' . $user->id,
                'courseid' => $course->id,
                'cmid' => 0,
                'userid' => $user->id,
                'timecreated' => time(),
            ]);
            $this->setUser($user);
            error_logger::log($catalogid, error_logger::TYPE_API, 'Failed for ' . $user->id, ['http' => 500]);
        }
        $this->setUser();

        return [$one, $two, $catalogid];
    }

    /**
     * The three tables are declared.
     *
     * @return void
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('local_tresipuntmarket'))->get_collection();
        $tables = array_map(static fn($item) => $item->get_name(), $items);
        $this->assertEqualsCanonicalizing(
            ['local_tresipuntmarket_import', 'local_tresipuntmarket_errorlog', 'local_tresipuntmarket_catalog'],
            $tables
        );
    }

    /**
     * The data lives in the system context, and only users with rows are listed.
     *
     * @return void
     */
    public function test_contexts_and_users(): void {
        $this->resetAfterTest();
        [$one, $two] = $this->create_data();
        $other = $this->getDataGenerator()->create_user();
        $system = context_system::instance();

        $contextids = provider::get_contexts_for_userid($one->id)->get_contextids();
        $this->assertSame([(int)$system->id], array_map('intval', $contextids));
        $this->assertSame([], provider::get_contexts_for_userid($other->id)->get_contextids());

        $userlist = new userlist($system, 'local_tresipuntmarket');
        provider::get_users_in_context($userlist);
        $userids = array_map('intval', $userlist->get_userids());
        $this->assertEqualsCanonicalizing([(int)$one->id, (int)$two->id], $userids);
    }

    /**
     * The export has the imports, the errors (with their details) and the catalogues of the user.
     *
     * @return void
     */
    public function test_export_user_data(): void {
        $this->resetAfterTest();
        [$one] = $this->create_data();
        $system = context_system::instance();

        provider::export_user_data(new approved_contextlist($one, 'local_tresipuntmarket', [$system->id]));

        $writer = writer::with_context($system);
        $this->assertTrue($writer->has_any_data());
        $root = get_string('pluginname', 'local_tresipuntmarket');

        $imports = $writer->get_data([$root, get_string('privacy:path:imports', 'local_tresipuntmarket')]);
        $this->assertCount(1, $imports->imports);
        $this->assertSame('content-' . $one->id, $imports->imports[0]['contentid']);

        $errors = $writer->get_data([$root, get_string('privacy:path:errors', 'local_tresipuntmarket')]);
        $this->assertCount(1, $errors->errors);
        $this->assertSame('Failed for ' . $one->id, $errors->errors[0]['message']);
        $this->assertSame(500, $errors->errors[0]['details']['http']);

        $catalogs = $writer->get_data([$root, get_string('privacy:path:catalogs', 'local_tresipuntmarket')]);
        $this->assertCount(1, $catalogs->catalogs);
    }

    /**
     * Deleting a user removes their errors and anonymises their imports and catalogues; the others are kept.
     *
     * @return void
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $this->resetAfterTest();
        [$one, $two, $catalogid] = $this->create_data();
        $system = context_system::instance();

        provider::delete_data_for_user(new approved_contextlist($one, 'local_tresipuntmarket', [$system->id]));

        $this->assertSame(0, $DB->count_records(error_logger::TABLE, ['userid' => $one->id]));
        $this->assertSame(1, $DB->count_records(error_logger::TABLE, ['userid' => $two->id]));
        $this->assertSame(0, $DB->count_records(self::TABLE_IMPORT, ['userid' => $one->id]));
        $anonymised = ['contentid' => 'content-' . $one->id, 'userid' => 0];
        $this->assertSame(1, $DB->count_records(self::TABLE_IMPORT, $anonymised));
        $this->assertSame(1, $DB->count_records(self::TABLE_IMPORT, ['userid' => $two->id]));
        $usermodified = $DB->get_field('local_tresipuntmarket_catalog', 'usermodified', ['id' => $catalogid]);
        $this->assertSame(0, (int)$usermodified);
    }

    /**
     * Deleting a list of users, and every user of the context.
     *
     * @return void
     */
    public function test_delete_data_for_users_and_context(): void {
        global $DB;
        $this->resetAfterTest();
        [$one, $two] = $this->create_data();
        $system = context_system::instance();

        provider::delete_data_for_users(new approved_userlist($system, 'local_tresipuntmarket', [$two->id]));
        $this->assertSame(0, $DB->count_records(error_logger::TABLE, ['userid' => $two->id]));
        $this->assertSame(1, $DB->count_records(error_logger::TABLE, ['userid' => $one->id]));

        provider::delete_data_for_all_users_in_context($system);
        $this->assertSame(0, $DB->count_records(error_logger::TABLE));
        $this->assertSame(2, $DB->count_records(self::TABLE_IMPORT, ['userid' => 0]));

        // Other contexts are not the plugin's: nothing changes.
        $DB->set_field(self::TABLE_IMPORT, 'userid', $one->id);
        provider::delete_data_for_all_users_in_context(\context_user::instance($one->id));
        $this->assertSame(2, $DB->count_records(self::TABLE_IMPORT, ['userid' => $one->id]));
    }
}
