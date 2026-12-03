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

namespace local_tresipuntmarket\output\panel;

use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;

/**
 * Tests of the usage the panel reads: the last course of each catalogue, the ranking and the imports to delete.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\output\panel\catalog_source
 * @covers      \local_tresipuntmarket\output\panel\usage
 * @covers      \local_tresipuntmarket\output\panel\catalogs
 */
final class usage_test extends \advanced_testcase {
    /**
     * Access of the site administrator.
     *
     * @return access
     */
    private function site_access(): access {
        $access = new access();
        $access->mode = access::MODE_SITE;
        $access->context = \context_system::instance();
        return $access;
    }

    /**
     * Records an import, as the deployment does.
     *
     * @param catalog $catalog Catalogue
     * @param string $contentid Content id in the connector
     * @param int $courseid Course created
     * @param int $time Time of the import
     * @return int Import id
     */
    private function add_import(catalog $catalog, string $contentid, int $courseid, int $time): int {
        global $DB;
        return (int)$DB->insert_record(catalog_source::TABLE_IMPORT, (object)[
            'catalogid' => $catalog->get('id'),
            'contentid' => $contentid,
            'courseid' => $courseid,
            'cmid' => 0,
            'userid' => 0,
            'timecreated' => $time,
        ]);
    }

    /**
     * The last course of each catalogue comes from one query for all of them, with the filters of the usage.
     *
     * @return void
     */
    public function test_usage_by_catalog_last_course(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \local_tresipuntmarket_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $cat1 = $this->getDataGenerator()->create_category();
        $cat2 = $this->getDataGenerator()->create_category();
        $course1 = $this->getDataGenerator()->create_course(['category' => $cat1->id, 'fullname' => 'First']);
        $course2 = $this->getDataGenerator()->create_course(['category' => $cat2->id, 'fullname' => 'Second']);
        $course3 = $this->getDataGenerator()->create_course(['category' => $cat1->id, 'fullname' => 'Third']);
        $course4 = $this->getDataGenerator()->create_course(['category' => $cat1->id, 'fullname' => 'Fourth']);
        $now = time();

        $two = $generator->create_catalog();
        $this->add_import($two, 'a', (int)$course1->id, $now - 100);
        $this->add_import($two, 'b', (int)$course2->id, $now - 50);
        // Two imports at the same time: the newest one is the last.
        $tie = $generator->create_catalog();
        $this->add_import($tie, 'c', (int)$course3->id, $now - 10);
        $this->add_import($tie, 'd', (int)$course4->id, $now - 10);
        // The course of the last import was deleted: no last course, but the import still counts.
        $gone = $generator->create_catalog();
        $this->add_import($gone, 'e', (int)$course1->id, $now - 200);
        $this->add_import($gone, 'f', 999999, $now - 5);
        $none = $generator->create_catalog();

        // Warm up the memory of the tables, so only the queries of the usage are counted.
        catalog_source::table_exists(catalog_source::TABLE_IMPORT);
        $reads = $DB->perf_get_reads();
        $usage = catalog_source::get_usage_by_catalog();
        $this->assertSame(2, $DB->perf_get_reads() - $reads, 'The totals and the last courses: two queries');

        $this->assertSame(2, $usage[(int)$two->get('id')]->total);
        $this->assertSame((int)$course2->id, $usage[(int)$two->get('id')]->lastcourseid);
        $this->assertSame('Second', $usage[(int)$two->get('id')]->lastcoursename);
        $this->assertSame($now - 50, $usage[(int)$two->get('id')]->lasttime);
        $this->assertSame((int)$course4->id, $usage[(int)$tie->get('id')]->lastcourseid);
        $this->assertSame(2, $usage[(int)$gone->get('id')]->total);
        $this->assertSame(0, $usage[(int)$gone->get('id')]->lastcourseid);
        $this->assertSame('', $usage[(int)$gone->get('id')]->lastcoursename);
        $this->assertArrayNotHasKey((int)$none->get('id'), $usage);

        // Tenant view: only the courses of its categories count, also for the last one.
        $usage = catalog_source::get_usage_by_catalog(0, [(int)$cat1->id]);
        $this->assertSame(1, $usage[(int)$two->get('id')]->total);
        $this->assertSame((int)$course1->id, $usage[(int)$two->get('id')]->lastcourseid);
        $this->assertSame((int)$course1->id, $usage[(int)$gone->get('id')]->lastcourseid);
        $this->assertSame([], catalog_source::get_usage_by_catalog(0, []));

        // Period: only the imports from its start.
        $usage = catalog_source::get_usage_by_catalog($now - 60, [(int)$cat1->id, (int)$cat2->id]);
        $this->assertSame(1, $usage[(int)$two->get('id')]->total);
        $this->assertSame((int)$course2->id, $usage[(int)$two->get('id')]->lastcourseid);
        $this->assertArrayNotHasKey((int)$gone->get('id'), $usage);
    }

    /**
     * The Usage tab takes the most used contents from the ranking it already reads: the same as asking for them apart.
     *
     * @return void
     */
    public function test_usage_tab_top_from_one_ranking(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'usage']));
        $output = $PAGE->get_renderer('local_tresipuntmarket');
        /** @var \local_tresipuntmarket_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $first = $generator->create_catalog(['enabled' => 0]);
        $second = $generator->create_catalog(['enabled' => 0]);

        // Eight contents used 8, 7... 1 times, each in its own course: no ties in the ranking.
        $now = time();
        for ($n = 1; $n <= 8; $n++) {
            $course = $this->getDataGenerator()->create_course(['fullname' => 'Content ' . $n]);
            $catalog = $n % 2 ? $first : $second;
            for ($i = 0; $i < 9 - $n; $i++) {
                $this->add_import($catalog, 'content' . $n, (int)$course->id, $now - $n * 100 - $i);
            }
        }

        $data = (new usage($this->site_access(), 'all', ''))->export_for_template($output);
        $expected = array_map(
            static fn(\stdClass $row): array => [$row->name, $row->total],
            catalog_source::get_top_contents(6)
        );
        $this->assertSame($expected, array_map(static fn(array $row): array => [$row['name'], $row['total']], $data['top']));
        $this->assertSame('Content 1', $data['top'][0]['name']);
        $this->assertSame(1, $data['top'][0]['position']);

        $tops = array_column($data['cards'], 'top', 'id');
        $this->assertSame('Content 1', $tops[(int)$first->get('id')]);
        $this->assertSame('Content 2', $tops[(int)$second->get('id')]);
    }

    /**
     * The Catalogues tab gives the delete warning the imports of each catalogue without counting them again.
     *
     * @return void
     */
    public function test_catalogs_tab_imports_from_usage(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'catalogs']));
        $output = $PAGE->get_renderer('local_tresipuntmarket');
        /** @var \local_tresipuntmarket_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $used = $generator->create_catalog(['enabled' => 0]);
        $unused = $generator->create_catalog(['enabled' => 0]);
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Imported']);
        $this->add_import($used, 'a', (int)$course->id, time() - 10);
        $this->add_import($used, 'b', 999999, time() - 20);

        $data = (new catalogs($this->site_access()))->export_for_template($output);
        $rows = array_column($data['catalogs'], null, 'id');
        foreach ([$used, $unused] as $catalog) {
            $row = $rows[(int)$catalog->get('id')];
            $this->assertSame(catalog_manager::count_imports($catalog), $row['imports']);
            $this->assertSame($row['courses'], $row['imports']);
            // The list shows the icon of the kind of provider; this fake connector is not installed: the plugin's.
            $this->assertSame($output->image_url('icon', 'local_tresipuntmarket')->out(false), $row['iconurl']);
        }
        $this->assertSame(2, $rows[(int)$used->get('id')]['imports']);
        $this->assertSame('Imported', $rows[(int)$used->get('id')]['lastcourse']);
    }
}
