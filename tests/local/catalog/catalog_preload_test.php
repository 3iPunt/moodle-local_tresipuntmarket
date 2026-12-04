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

namespace local_tresipuntmarket\local\catalog;

use context_system;
use context_user;

/**
 * Tests of the logos and tenants read for a whole list of catalogues with one query.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\catalog\catalog
 * @covers      \local_tresipuntmarket\local\catalog\catalog_manager
 */
final class catalog_preload_test extends \advanced_testcase {
    /**
     * Uploads a logo to a catalogue, straight to its file area.
     *
     * @param catalog $catalog Catalogue
     * @param string $filename File name
     * @return void
     */
    private function add_logo(catalog $catalog, string $filename): void {
        get_file_storage()->create_file_from_string([
            'contextid' => context_system::instance()->id,
            'component' => catalog::COMPONENT,
            'filearea' => catalog::LOGO_FILEAREA,
            'itemid' => (int)$catalog->get('id'),
            'filepath' => '/',
            'filename' => $filename,
        ], 'logo');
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
     * The logos of a list, read with one query, are those each catalogue reads alone.
     *
     * @return void
     */
    public function test_preload_logos_same_result(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \local_tresipuntmarket_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $first = $generator->create_catalog();
        $second = $generator->create_catalog();
        $third = $generator->create_catalog();
        $this->add_logo($first, 'first.png');
        $this->add_logo($third, 'third.png');

        $expected = [];
        foreach ([$first, $second, $third] as $catalog) {
            $alone = catalog_manager::get((int)$catalog->get('id'));
            $expected[(int)$alone->get('id')] = [$alone->has_custom_logo(), $alone->get_logo_url()->out(false)];
        }

        $catalogs = catalog_manager::get_all();
        $reads = $DB->perf_get_reads();
        catalog::preload_logos($catalogs);
        $this->assertSame(1, $DB->perf_get_reads() - $reads, 'One query for the logos of the whole list');

        $reads = $DB->perf_get_reads();
        $actual = [];
        foreach ($catalogs as $id => $catalog) {
            $actual[$id] = [$catalog->has_custom_logo(), $catalog->get_logo_url()->out(false)];
        }
        $this->assertSame(0, $DB->perf_get_reads() - $reads, 'The loop reads nothing more');

        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
        $this->assertTrue($actual[(int)$first->get('id')][0]);
        $this->assertFalse($actual[(int)$second->get('id')][0]);
        $this->assertStringContainsString('/third.png', $actual[(int)$third->get('id')][1]);
        $this->assertStringEndsWith('/local/tresipuntmarket/pix/icon.svg', $actual[(int)$second->get('id')][1]);
    }

    /**
     * A logo saved or removed shows at once, also on an object that had read the previous one.
     *
     * @return void
     */
    public function test_saved_logo_shows_at_once(): void {
        global $CFG, $USER;
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();
        catalog::preload_logos([$catalog]);
        $this->assertFalse($catalog->has_custom_logo());

        // Uploaded through a draft area, as the catalogue form does.
        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => 'new.png',
        ], 'logo');
        catalog_manager::save_logo($catalog, $draftitemid);
        $this->assertTrue($catalog->has_custom_logo());
        $this->assertStringContainsString('/new.png', $catalog->get_logo_url()->out(false));

        // An empty file manager removes it.
        catalog_manager::save_logo($catalog, file_get_unused_draft_itemid());
        $this->assertFalse($catalog->has_custom_logo());
        $this->assertStringEndsWith('/local/tresipuntmarket/pix/icon.svg', $catalog->get_logo_url()->out(false));
    }

    /**
     * The tenants of a list, read with one query, are those each catalogue reads alone.
     *
     * The tenant ids need not exist: the table is read as it is, also in Moodle LMS.
     *
     * @return void
     */
    public function test_preload_tenant_ids_same_result(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \local_tresipuntmarket_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $some = $generator->create_catalog(['scope' => catalog::SCOPE_TENANTS, 'tenantids' => [3, 5]]);
        $one = $generator->create_catalog(['scope' => catalog::SCOPE_TENANTS, 'tenantids' => [7]]);
        $all = $generator->create_catalog();

        $expected = [];
        foreach ([$some, $one, $all] as $catalog) {
            $expected[(int)$catalog->get('id')] = catalog_manager::get((int)$catalog->get('id'))->get_tenant_ids();
        }

        $catalogs = catalog_manager::get_all();
        $onequery = self::reads_of_one_recordset();
        $reads = $DB->perf_get_reads();
        catalog::preload_tenant_ids($catalogs);
        $this->assertSame($onequery, $DB->perf_get_reads() - $reads, 'One query (a recordset) for the tenants of the list');

        $reads = $DB->perf_get_reads();
        $actual = array_map(static fn(catalog $catalog): array => $catalog->get_tenant_ids(), $catalogs);
        $this->assertSame(0, $DB->perf_get_reads() - $reads, 'The loop reads nothing more');

        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
        $this->assertSame([3, 5], $actual[(int)$some->get('id')]);
        $this->assertSame([7], $actual[(int)$one->get('id')]);
        $this->assertSame([], $actual[(int)$all->get('id')]);

        // After a change the object reads them again (save_tenants() does it when it saves them).
        $catalog = $catalogs[(int)$one->get('id')];
        $DB->insert_record('local_tresipuntmarket_cat_tenant', (object)['catalogid' => $catalog->get('id'), 'tenantid' => 9]);
        $this->assertSame([7], $catalog->get_tenant_ids());
        $catalog->reset_logo_and_tenants();
        $this->assertSame([7, 9], $catalog->get_tenant_ids());
    }
}
