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

namespace local_tresipuntmarket\search;

use local_tresipuntmarket\tests\fake_provider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/fake_provider.php');

/**
 * Tests of the cache of the catalogue of a connection.
 *
 * @package     local_tresipuntmarket
 * @category    test
 * @copyright   2026 3ipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\search\provider_cache
 */
final class provider_cache_test extends \advanced_testcase {
    /**
     * A connector with its own saved catalogue.
     *
     * @param array $record Extra catalogue fields (cachettl)
     * @return fake_provider
     */
    private function create_provider(array $record = []): fake_provider {
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog($record);
        return new fake_provider($catalog);
    }

    /**
     * A catalogue of one content.
     *
     * @param string $id Content id
     * @return provider_result
     */
    private static function catalogue_of(string $id): provider_result {
        return provider_result::from_items([fake_provider::make_content($id)]);
    }

    /**
     * A new catalogue keeps its courses an hour; each catalogue has its own entry, and saving it empties it.
     *
     * @return void
     */
    public function test_one_entry_per_catalogue(): void {
        $this->resetAfterTest();
        $first = $this->create_provider();
        $this->assertSame(provider_cache::DEFAULT_TTL, (int)$first->get_catalog()->get('cachettl'));

        $cache = new provider_cache($first);
        $other = new provider_cache($this->create_provider());
        $before = time();
        $cache->set(self::catalogue_of('a'));

        $this->assertSame('a', $cache->get()->get_items()[0]->get_id());
        $this->assertGreaterThanOrEqual($before, $cache->get_time());
        $this->assertNull($other->get());
        $this->assertNull($other->get_time());

        $first->get_catalog()->set('name', 'Renamed')->update();
        $this->assertNull($cache->get());

        $cache->set(self::catalogue_of('b'));
        $cache->purge();
        $this->assertNull($cache->get());
    }

    /**
     * An entry older than its catalogue keeps it is not served, also when the time gets shorter after it was stored.
     *
     * @return void
     */
    public function test_expired_entry_is_not_served(): void {
        $this->resetAfterTest();
        $provider = $this->create_provider(['cachettl' => 600]);
        $key = 'catalog_' . (int)$provider->get_catalog()->get('id');
        $store = \cache::make('local_tresipuntmarket', 'provider_search');

        $store->set($key, ['time' => time() - 300, 'result' => self::catalogue_of('fresh')]);
        $this->assertNotNull((new provider_cache($provider))->get());

        // Shorter, not saved (saving would empty it): the same entry is already too old.
        $provider->get_catalog()->set('cachettl', 120);
        $this->assertNull((new provider_cache($provider))->get());

        // What an earlier version stored (the result alone) is not served either.
        $store->set($key, self::catalogue_of('old'));
        $this->assertNull((new provider_cache(new fake_provider($provider->get_catalog())))->get());
    }

    /**
     * A catalogue with 0 is not cached: nothing is stored or served.
     *
     * @return void
     */
    public function test_zero_is_not_cached(): void {
        $this->resetAfterTest();
        $cache = new provider_cache($this->create_provider(['cachettl' => 0]));
        $cache->set(self::catalogue_of('a'));
        $this->assertNull($cache->get());
        $this->assertNull($cache->get_time());
    }

    /**
     * The number of courses of a catalogue stays apart: a full catalogue sets it, also when the catalogue keeps
     * nothing. The last one known outlives saving the catalogue and purging the caches, for the catalogue selector,
     * with no time; deleting the catalogue forgets it.
     *
     * @return void
     */
    public function test_total(): void {
        $this->resetAfterTest();
        $provider = $this->create_provider(['cachettl' => 0]);
        $id = (int)$provider->get_catalog()->get('id');
        $this->assertNull(provider_cache::get_cached_total($id));

        $cache = new provider_cache($provider);
        $cache->set(provider_result::from_items([fake_provider::make_content('a'), fake_provider::make_content('b')]));
        $this->assertSame(2, provider_cache::get_cached_total($id)['total']);
        $this->assertNull($cache->get());

        $cache->set_total(57);
        $this->assertSame(57, provider_cache::get_cached_total($id)['total']);

        $provider->get_catalog()->set('name', 'Renamed')->update();
        \cache_helper::purge_all();
        $known = provider_cache::get_cached_total($id);
        $this->assertSame(57, $known['total']);
        $this->assertSame(0, $known['time']);

        provider_cache::forget_total($id);
        $this->assertNull(provider_cache::get_cached_total($id));
    }
}
