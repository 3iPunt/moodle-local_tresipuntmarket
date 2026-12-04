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

use context_coursecat;
use context_system;
use local_tresipuntmarket\tests\fake_provider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/fake_provider.php');

/**
 * Tests of the usage of the contents: the courses that use each one, read for a whole page at once.
 *
 * @package     local_tresipuntmarket
 * @category    test
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\content
 */
final class content_test extends \advanced_testcase {
    /** @var fake_provider Connector of the catalogue. */
    private fake_provider $provider;

    /** @var content[] Contents A (used twice), B (used once) and C (not used), by id. */
    private array $contents = [];

    /** @var \stdClass[] Categories: parent, child (under parent) and other. */
    private array $categories = [];

    /**
     * Courses that use the contents of a catalogue.
     *
     * - "Beta" (visible, in parent) holds A twice: added at 2000 and at 1000.
     * - "Alpha" (hidden, in child) holds A.
     * - "Gamma" (visible, in other) holds B, and A only as a secondary activity (":test"), which is not its usage.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();
        $this->provider = new fake_provider($catalog);
        foreach (['A', 'B', 'C'] as $id) {
            $this->contents[$id] = fake_provider::make_content($id);
        }

        $generator = $this->getDataGenerator();
        $parent = $generator->create_category(['name' => 'Parent']);
        $child = $generator->create_category(['name' => 'Child', 'parent' => $parent->id]);
        $other = $generator->create_category(['name' => 'Other']);
        $this->categories = ['parent' => $parent, 'child' => $child, 'other' => $other];

        $beta = $generator->create_course(['fullname' => 'Beta', 'category' => $parent->id]);
        $alpha = $generator->create_course(['fullname' => 'Alpha', 'category' => $child->id, 'visible' => 0]);
        $gamma = $generator->create_course(['fullname' => 'Gamma', 'category' => $other->id]);

        // Without grades: the activity id number would also be that of a grade item, not what is tested here.
        $lti = fn(\stdClass $course, string $id, string $suffix = '') => $generator->create_module('lti', [
            'course' => $course->id,
            'idnumber' => $this->provider->build_activity_idnumber($this->contents[$id], $suffix),
            'instructorchoiceacceptgrades' => 0,
        ]);
        $DB->set_field('course_modules', 'added', 2000, ['id' => $lti($beta, 'A')->cmid]);
        $DB->set_field('course_modules', 'added', 1000, ['id' => $lti($beta, 'A')->cmid]);
        $lti($alpha, 'A');
        $lti($gamma, 'B');
        $lti($gamma, 'A', 'test');
    }

    /**
     * Names of the courses of each content.
     *
     * @param array $usage Courses by content id
     * @return array Names by content id
     */
    private static function names(array $usage): array {
        return array_map(static fn(array $courses) => array_column($courses, 'fullname'), $usage);
    }

    /**
     * Reads that one small recordset costs in this database: 1 in MySQL and MariaDB, 3 in PostgreSQL, where Moodle
     * declares, fetches and closes a cursor for it.
     *
     * @return int
     */
    private static function reads_of_one_recordset(): int {
        global $DB;
        $reads = $DB->perf_get_reads();
        // Plain SQL: with conditions, get_recordset() would also read the columns of the table the first time.
        $records = $DB->get_recordset_sql('SELECT id FROM {config} WHERE name = ?', ['siteidentifier']);
        iterator_to_array($records);
        $records->close();
        return $DB->perf_get_reads() - $reads;
    }

    /**
     * Every content of a page in one query: each one with its courses, by name, and the first time it was added.
     *
     * @return void
     */
    public function test_usage_of_several_contents(): void {
        global $DB;
        $this->setAdminUser();
        $system = context_system::instance();

        $usage = content::get_usage_for($this->provider, array_values($this->contents), $system);

        $this->assertSame(['A' => ['Alpha', 'Beta'], 'B' => ['Gamma'], 'C' => []], self::names($usage));
        $this->assertSame(1000, $usage['A'][1]->timeadded);
        $this->assertStringContainsString('/course/view.php?id=', $usage['B'][0]->view_url);

        // One query, however many contents the page has: a recordset, whose reads depend on the database.
        $onequery = self::reads_of_one_recordset();
        $reads = $DB->perf_get_reads();
        content::get_usage_for($this->provider, array_values($this->contents), $system);
        $this->assertSame($onequery, $DB->perf_get_reads() - $reads);

        // The same as each content reads on its own, and to_array() keeps its shape with the usage given.
        foreach ($this->contents as $id => $content) {
            $idnumber = $this->provider->build_activity_idnumber($content);
            $this->assertEquals($usage[$id], $content->get_usage_courses($idnumber, $system));
            $this->assertEquals($content->to_array($this->provider), $content->to_array($this->provider, $usage[$id]));
        }
        $this->assertSame(2, $this->contents['A']->to_array($this->provider, $usage['A'])['usage_count']);
        $this->assertSame([], content::get_usage_for($this->provider, [], $system));
    }

    /**
     * Hidden courses only for those who can see them.
     *
     * @return void
     */
    public function test_usage_without_hidden_courses(): void {
        $this->setUser($this->getDataGenerator()->create_user());

        $usage = content::get_usage_for($this->provider, array_values($this->contents), context_system::instance());

        $this->assertSame(['A' => ['Beta'], 'B' => ['Gamma'], 'C' => []], self::names($usage));
    }

    /**
     * With a category context (a Workplace tenant), only the courses under that category.
     *
     * @return void
     */
    public function test_usage_within_a_category(): void {
        $this->setAdminUser();
        $contents = array_values($this->contents);

        $parent = context_coursecat::instance($this->categories['parent']->id);
        $usage = content::get_usage_for($this->provider, $contents, $parent);
        $this->assertSame(['A' => ['Alpha', 'Beta'], 'B' => [], 'C' => []], self::names($usage));

        $other = context_coursecat::instance($this->categories['other']->id);
        $usage = content::get_usage_for($this->provider, $contents, $other);
        $this->assertSame(['A' => [], 'B' => ['Gamma'], 'C' => []], self::names($usage));
    }

    /**
     * Without a context to count in (Workplace, a user without a tenant category) there is no usage, nor a query.
     *
     * @return void
     */
    public function test_usage_without_context(): void {
        global $DB;
        $this->setAdminUser();

        $reads = $DB->perf_get_reads();
        $usage = content::get_usage_for($this->provider, array_values($this->contents), null);

        $this->assertSame(['A' => [], 'B' => [], 'C' => []], $usage);
        $this->assertSame($reads, $DB->perf_get_reads());
        $this->assertSame(0, $this->contents['A']->to_array($this->provider, $usage['A'])['usage_count']);
    }
}
