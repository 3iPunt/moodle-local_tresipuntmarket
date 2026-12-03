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

namespace local_tresipuntmarket;

use local_tresipuntmarket\deploy\deploy_options;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\tests\fake_provider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/fake_provider.php');
require_once($CFG->dirroot . '/mod/lti/locallib.php');

/**
 * Tests of the deployment the host orchestrates for every connector.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\provider
 */
final class provider_test extends \advanced_testcase {
    /**
     * Reset the fixture between tests.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        fake_provider::$activities = [];
        fake_provider::$failafterdeploy = false;
    }

    /**
     * A connector with a catalogue that uses a valid LTI 1.3 site tool.
     *
     * @param array $record Extra catalogue fields
     * @return fake_provider
     */
    private function create_provider(array $record = []): fake_provider {
        /** @var \mod_lti_generator $ltigenerator */
        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('mod_lti');
        $typeid = $ltigenerator->create_tool_types([
            'name' => 'Catalogue tool',
            'baseurl' => 'https://tool.example.com/launch',
            'state' => LTI_TOOL_STATE_CONFIGURED,
            'ltiversion' => LTI_VERSION_1P3,
            'course' => SITEID,
        ]);
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')
            ->create_catalog($record + ['ltitypeid' => $typeid]);
        return new fake_provider($catalog);
    }

    /**
     * A deployment creates the course and its activity, records the usage and triggers course_imported.
     *
     * @return void
     */
    public function test_deploy(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $provider = $this->create_provider();
        $catalogid = (int)$provider->get_catalog()->get('id');
        $category = $this->getDataGenerator()->create_category();

        $sink = $this->redirectEvents();
        $result = $provider->deploy(fake_provider::make_content('uuid-1'), new deploy_options($category->id, 'single'));
        $events = array_filter($sink->get_events(), static fn($e) => $e instanceof event\course_imported);
        $sink->close();

        $cm = $DB->get_record('course_modules', ['id' => $result['cmid']], '*', MUST_EXIST);
        $this->assertSame('tmarket:' . $catalogid . ':uuid-1', $cm->idnumber);
        $this->assertSame((int)$result['courseid'], (int)$cm->course);
        $lti = $DB->get_record('lti', ['id' => $cm->instance], '*', MUST_EXIST);
        $this->assertSame("id=uuid-1\nmode=complete", $lti->instructorcustomparameters);
        // A new catalogue opens its courses as its LTI tool says.
        $this->assertSame(LTI_LAUNCH_CONTAINER_DEFAULT, (int)$lti->launchcontainer);

        $import = $DB->get_record('local_tresipuntmarket_import', ['id' => $result['importid']], '*', MUST_EXIST);
        $this->assertSame($catalogid, (int)$import->catalogid);
        $this->assertSame('uuid-1', $import->contentid);
        $this->assertSame((int)$cm->id, (int)$import->cmid);
        $this->assertCount(1, $events);
        $this->assertSame((int)$result['courseid'], (int)reset($events)->courseid);

        // The usage of the content now counts that course.
        $usage = fake_provider::make_content('uuid-1')->to_array($provider);
        $this->assertSame($catalogid . ':uuid-1', $usage['id']);
        $this->assertSame(1, $usage['usage_count']);
    }

    /**
     * The activity opens as its catalogue says: in a new window here.
     *
     * @return void
     */
    public function test_deploy_launch_container(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $provider = $this->create_provider(['launchcontainer' => \local_tresipuntmarket\local\catalog\catalog::LAUNCH_WINDOW]);
        $category = $this->getDataGenerator()->create_category();

        $result = $provider->deploy(fake_provider::make_content('uuid-1'), new deploy_options($category->id, 'single'));

        $cm = $DB->get_record('course_modules', ['id' => $result['cmid']], 'id, instance', MUST_EXIST);
        $this->assertSame(LTI_LAUNCH_CONTAINER_WINDOW, (int)$DB->get_field('lti', 'launchcontainer', ['id' => $cm->instance]));
    }

    /**
     * The same content imported again gets the next free short name: mp_<hash>, then _1, _2...
     *
     * @return void
     */
    public function test_deploy_shortnames(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $provider = $this->create_provider();
        $category = $this->getDataGenerator()->create_category();
        $base = 'mp_' . substr(sha1('uuid-1'), 0, 12);
        // A course whose name only looks like a suffix must not be taken for one.
        $this->getDataGenerator()->create_course(['shortname' => $base . 'x1']);

        $names = [];
        foreach (range(1, 3) as $unused) {
            $result = $provider->deploy(fake_provider::make_content('uuid-1'), new deploy_options($category->id, 'single'));
            $names[] = $DB->get_field('course', 'shortname', ['id' => $result['courseid']]);
        }
        $this->assertSame([$base, $base . '_1', $base . '_2'], $names);
    }

    /**
     * In a multi-activity course the main activity keeps the id number and the others get their mode after it.
     *
     * @return void
     */
    public function test_deploy_multi(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $provider = $this->create_provider();
        $catalogid = (int)$provider->get_catalog()->get('id');
        $category = $this->getDataGenerator()->create_category();
        fake_provider::$activities = [['mode' => 'content', 'section' => 1], ['mode' => 'test', 'section' => 2]];

        $result = $provider->deploy(fake_provider::make_content('uuid-2'), new deploy_options($category->id, 'multi', 'topics'));

        $this->assertCount(2, $result['cmids']);
        $idnumbers = array_values($DB->get_records_list('course_modules', 'id', $result['cmids'], 'id', 'id, idnumber'));
        $this->assertSame('tmarket:' . $catalogid . ':uuid-2', $idnumbers[0]->idnumber);
        $this->assertSame('tmarket:' . $catalogid . ':uuid-2:test', $idnumbers[1]->idnumber);
    }

    /**
     * Without an LTI tool nothing is created: the error goes to the log and import_failed is triggered.
     *
     * @return void
     */
    public function test_deploy_without_tool(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();
        $provider = new fake_provider($catalog);
        $category = $this->getDataGenerator()->create_category();
        $courses = $DB->count_records('course');

        $sink = $this->redirectEvents();
        try {
            $provider->deploy(fake_provider::make_content('uuid-3'), new deploy_options($category->id, 'single'));
            $this->fail('A catalogue without LTI tool cannot deploy');
        } catch (\moodle_exception $e) {
            $this->assertSame('ltitool_notconfigured', $e->errorcode);
        }
        $events = array_values(array_filter($sink->get_events(), static fn($e) => $e instanceof event\import_failed));
        $sink->close();

        $this->assertSame($courses, $DB->count_records('course'));
        $this->assertTrue($DB->record_exists(error_logger::TABLE, [
            'catalogid' => $catalog->get('id'),
            'type' => error_logger::TYPE_LTI,
        ]));
        $this->assertCount(1, $events);
        $this->assertSame('uuid-3', $events[0]->other['contentid']);
    }

    /**
     * A failure half way rolls back the course, its activities and the usage, and is logged.
     *
     * @return void
     */
    public function test_deploy_rolls_back(): void {
        global $DB;
        $this->resetAfterTest();
        // PHPUnit wraps each test in a transaction; the deployment must be the outermost one to roll back for real.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $provider = $this->create_provider();
        $category = $this->getDataGenerator()->create_category();
        $courses = $DB->count_records('course');
        fake_provider::$failafterdeploy = true;

        try {
            $provider->deploy(fake_provider::make_content('uuid-4'), new deploy_options($category->id, 'single'));
            $this->fail('The deployment must fail');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidcourseid', $e->errorcode);
        }

        $this->assertFalse($DB->is_transaction_started());
        $this->assertSame($courses, $DB->count_records('course'));
        $this->assertFalse($DB->record_exists('course_modules', ['idnumber' => $provider->build_activity_idnumber(
            fake_provider::make_content('uuid-4')
        )]));
        $this->assertSame(0, $DB->count_records('local_tresipuntmarket_import'));
        $this->assertTrue($DB->record_exists(error_logger::TABLE, ['type' => error_logger::TYPE_DEPLOY]));
    }

    /**
     * Id numbers fit course_modules.idnumber, also with long content ids.
     *
     * @return void
     */
    public function test_build_activity_idnumber(): void {
        $this->resetAfterTest();
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();
        $provider = new fake_provider($catalog);
        $id = (int)$catalog->get('id');

        $this->assertSame("tmarket:{$id}:abc", $provider->build_activity_idnumber(fake_provider::make_content('abc')));
        $this->assertSame("tmarket:{$id}:abc:test", $provider->build_activity_idnumber(fake_provider::make_content('abc'), 'test'));

        $long = str_repeat('x', 150);
        $idnumber = $provider->build_activity_idnumber(fake_provider::make_content($long), 'test');
        $this->assertLessThanOrEqual(100, strlen($idnumber));
        $this->assertSame("tmarket:{$id}:h" . sha1($long) . ':test', $idnumber);
    }

    /**
     * The interface ids of the catalogue and the connector ids give the same contents.
     *
     * @return void
     */
    public function test_get_contents(): void {
        $this->resetAfterTest();
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();
        $provider = new fake_provider($catalog);

        $contents = $provider->get_contents([$catalog->get('id') . ':a', 'b', $catalog->get('id') . ':a']);
        $this->assertSame(['a', 'b'], array_map(static fn(content $c) => $c->get_id(), $contents));
    }
}
