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

use cache;
use core\exception\coding_exception;
use local_tresipuntmarket\provider;

/**
 * Provider catalog cache.
 *
 * This class is responsible for caching the FULL, UNFILTERED catalog
 * returned by a provider.
 *
 * Design constraints:
 * - Only used for providers that DO NOT paginate server-side.
 * - Filters, ordering and pagination are applied later by the core.
 * - Cache entries are catalogue-based, NOT filter-based.
 *
 * This keeps the cache:
 * - Small
 * - Predictable
 * - Easy to invalidate
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 3ipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider_cache {
    /**
     * Cache component name.
     */
    private const CACHE_COMPONENT = 'local_tresipuntmarket';

    /**
     * Cache area name.
     */
    private const CACHE_AREA = 'provider_search';

    /**
     * Time a catalogue is kept unless its catalogue says otherwise (field cachettl), in seconds.
     */
    public const DEFAULT_TTL = HOURSECS;

    /**
     * Suffix of the key that keeps how many courses a catalogue has.
     */
    private const TOTAL_SUFFIX = '_total';

    /**
     * Prefix of the setting that keeps the last number known of each catalogue, for the catalogue selector: the cache
     * goes away when Moodle purges its caches, and the selector never calls a catalogue to ask again.
     */
    private const TOTAL_CONFIG = 'catalogtotal_';

    /**
     * Moodle cache instance.
     *
     * @var cache
     */
    protected cache $cache;

    /**
     * Catalogue id: the cache is per catalogue, not per connector, as each one has its own connection.
     *
     * @var int
     */
    protected int $catalogid;

    /**
     * Seconds the catalogue is kept, from its own setting; 0 when it is not cached.
     *
     * @var int
     */
    protected int $ttl;

    /**
     * Constructor.
     *
     * Creates the cache instance using Moodle Cache API.
     *
     * @param provider $provider Connector whose catalogue is cached.
     */
    public function __construct(provider $provider) {
        $this->cache = cache::make(self::CACHE_COMPONENT, self::CACHE_AREA);
        $catalog = $provider->get_catalog();
        $this->catalogid = (int)$catalog->get('id');
        $this->ttl = max(0, (int)$catalog->get('cachettl'));
    }

    /**
     * Retrieve cached provider catalog.
     *
     * Returns NULL if:
     * - The provider has no cached catalog.
     * - The cached value is invalid.
     * - It is older than its catalogue keeps it (cachettl), or the catalogue keeps nothing (0).
     * - The catalogue is not saved yet (a connection tested from the form must not reach other catalogues).
     *
     * @return provider_result|null Cached provider result or null if not found.
     * @throws coding_exception
     */
    public function get(): ?provider_result {
        $entry = $this->get_entry();
        return $entry ? $entry['result'] : null;
    }

    /**
     * When the cached catalogue was read from its platform.
     *
     * A connector can use it not to read the whole catalogue again for an id it does not know, if its copy is recent.
     *
     * @return int|null Unix time, or null if there is no valid cached catalogue
     */
    public function get_time(): ?int {
        $entry = $this->get_entry();
        return $entry ? (int)$entry['time'] : null;
    }

    /**
     * The cached catalogue and the time it was read, if it is still valid.
     *
     * @return array|null ['time' => int, 'result' => provider_result]
     */
    private function get_entry(): ?array {
        if ($this->catalogid <= 0 || $this->ttl === 0) {
            return null;
        }

        $value = $this->cache->get(self::build_key($this->catalogid));

        if (!is_array($value) || !isset($value['time'], $value['result']) || !$value['result'] instanceof provider_result) {
            return null;
        }
        // The time goes with the value, so a shorter setting applies at once, without purging.
        if ((int)$value['time'] + $this->ttl <= time()) {
            return null;
        }

        return $value;
    }

    /**
     * Store provider catalog in cache.
     *
     * Safety rules:
     * - Already paginated provider results MUST NOT be cached.
     * - Only full catalogs are cached.
     *
     * @param provider_result $result Full provider catalog result.
     * @return void
     */
    public function set(provider_result $result): void {
        if ($this->catalogid <= 0) {
            return;
        }
        // A full catalogue says how many courses it has and in which languages, whether or not it is kept.
        $languages = array_map(static fn($content) => (string)$content->get_language(), $result->get_items());
        $this->set_total($result->get_total() ?? count($result->get_items()), $languages);
        if ($this->ttl === 0) {
            return;
        }
        $this->cache->set(self::build_key($this->catalogid), ['time' => time(), 'result' => $result]);
    }

    /**
     * Keep how many courses the catalogue has, and in which languages, as its platform said last: the portal shows them
     * without asking again.
     *
     * Kept apart from the catalogue, and also when the catalogue keeps nothing (cachettl 0): it is a summary.
     *
     * @param int $total Courses of the whole catalogue, without filters
     * @param string[] $languages Language codes of its courses, if known (repeated or empty ones are dropped)
     * @return void
     */
    public function set_total(int $total, array $languages = []): void {
        if ($this->catalogid <= 0 || $total < 0) {
            return;
        }
        $languages = array_values(array_unique(array_filter(array_map('strval', $languages), 'strlen')));
        sort($languages);
        $this->cache->set(
            self::build_key($this->catalogid) . self::TOTAL_SUFFIX,
            ['time' => time(), 'total' => $total, 'languages' => $languages]
        );
        // Written only when it changes: a search does not write to the database each time.
        $stored = json_encode(['total' => $total, 'languages' => $languages]);
        if (get_config('local_tresipuntmarket', self::TOTAL_CONFIG . $this->catalogid) !== $stored) {
            set_config(self::TOTAL_CONFIG . $this->catalogid, $stored, 'local_tresipuntmarket');
        }
    }

    /**
     * Forget the last number known of a catalogue, when it is deleted.
     *
     * @param int $catalogid Catalogue
     */
    public static function forget_total(int $catalogid): void {
        unset_config(self::TOTAL_CONFIG . $catalogid, 'local_tresipuntmarket');
    }

    /**
     * How many courses a catalogue had when its platform was last asked, if it is known.
     *
     * @param int $catalogid Catalogue id
     * @return array|null ['total' => int, 'time' => int, 'languages' => string[]], or null until a search or a test has
     *                    read it
     */
    public static function get_cached_total(int $catalogid): ?array {
        if ($catalogid <= 0) {
            return null;
        }
        $value = cache::make(self::CACHE_COMPONENT, self::CACHE_AREA)->get(self::build_key($catalogid) . self::TOTAL_SUFFIX);
        if (!is_array($value) || !isset($value['total'], $value['time'])) {
            // Not in the cache (purged): the last number known, with no time.
            $stored = json_decode((string)get_config('local_tresipuntmarket', self::TOTAL_CONFIG . $catalogid), true);
            if (!is_array($stored) || !isset($stored['total'])) {
                return null;
            }
            $value = ['total' => $stored['total'], 'time' => 0, 'languages' => $stored['languages'] ?? []];
        }
        return [
            'total' => (int)$value['total'],
            'time' => (int)$value['time'],
            'languages' => array_values(array_map('strval', (array)($value['languages'] ?? []))),
        ];
    }

    /**
     * Purge the cached catalogue of this connector instance.
     *
     * @return void
     * @throws coding_exception
     */
    public function purge(): void {
        self::purge_catalog($this->catalogid);
    }

    /**
     * Purge the cached catalogue of a catalogue: when its connection changes or it is deleted.
     *
     * @param int $catalogid Catalogue id
     * @return void
     */
    public static function purge_catalog(int $catalogid): void {
        if ($catalogid <= 0) {
            return;
        }
        // The number goes too: a new connection may hold other courses.
        cache::make(self::CACHE_COMPONENT, self::CACHE_AREA)->delete_many([
            self::build_key($catalogid),
            self::build_key($catalogid) . self::TOTAL_SUFFIX,
        ]);
    }

    /**
     * Cache key of a catalogue.
     *
     * Example: catalog_12
     *
     * @param int $catalogid Catalogue id
     * @return string Cache key.
     */
    protected static function build_key(int $catalogid): string {
        return 'catalog_' . $catalogid;
    }
}
