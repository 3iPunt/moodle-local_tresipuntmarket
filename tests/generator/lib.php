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

use local_tresipuntmarket\content;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\search\provider_cache;
use local_tresipuntmarket\search\provider_result;

/**
 * Test data generator of local_tresipuntmarket.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_tresipuntmarket_generator extends component_generator_base {
    /** @var int Catalogues created, to give each one a different name. */
    protected int $catalogcount = 0;

    /** @var int Errors created, to give each one a different message. */
    protected int $errorcount = 0;

    /** @var int Cached courses created, to give each one a different id. */
    protected int $cachedcount = 0;

    /**
     * Reset the counters between tests.
     *
     * @return void
     */
    public function reset() {
        $this->catalogcount = 0;
        $this->errorcount = 0;
        $this->cachedcount = 0;
    }

    /**
     * Create a row of the error log straight in the database.
     *
     * error_logger::log() stamps the current time and keeps one row per message and hour, and tests of the panel need
     * old rows to filter by date: the row is written as given.
     *
     * @param array $record catalogid, type, message, details (array or JSON), userid and timecreated, all optional
     * @return int Id of the row
     */
    public function create_error(array $record = []): int {
        global $DB;

        $this->errorcount++;
        $details = $record['details'] ?? null;
        return (int)$DB->insert_record(error_logger::TABLE, (object)[
            'catalogid' => empty($record['catalogid']) ? null : (int)$record['catalogid'],
            'type' => $record['type'] ?? error_logger::TYPE_CONNECTION,
            'message' => $record['message'] ?? 'Error ' . $this->errorcount,
            'details' => is_array($details) ? json_encode($details) : $details,
            'userid' => (int)($record['userid'] ?? 0),
            'timecreated' => (int)($record['timecreated'] ?? time()),
        ]);
    }

    /**
     * Create a catalogue straight in the database, without the checks of catalog_manager::create().
     *
     * That lets tests use a connector that is not installed (tests/fixtures/fake_provider.php).
     *
     * @param array $record Catalogue fields; config and secrets as arrays, tenantids as int[]
     * @return catalog
     */
    public function create_catalog(array $record = []): catalog {
        global $DB;

        $this->catalogcount++;
        $config = $record['config'] ?? [];
        $secrets = $record['secrets'] ?? [];
        $tenantids = $record['tenantids'] ?? [];
        unset($record['config'], $record['secrets'], $record['tenantids']);

        $catalog = new catalog(0, (object)($record + [
            'provider' => 'phpunitfake',
            'name' => 'Catalogue ' . $this->catalogcount,
        ]));
        $catalog->set('config', $config);
        if ($secrets) {
            $catalog->set('secrets', $secrets);
        }
        $catalog->create();

        foreach ($tenantids as $tenantid) {
            $DB->insert_record('local_tresipuntmarket_cat_tenant', (object)[
                'catalogid' => $catalog->get('id'),
                'tenantid' => $tenantid,
            ]);
        }
        return $catalog;
    }

    /**
     * Add a course to the cached catalogue of a catalogue whose connector does not paginate (the Moodle connector in
     * the core mode), so its search page works without calling the remote site.
     *
     * @param array $record catalogid, name, and optional minutes (duration; empty for none), lang and category
     * @return content
     */
    public function create_cached_course(array $record): content {
        $this->cachedcount++;
        $provider = (new catalog((int)$record['catalogid']))->get_provider_instance();
        $cache = new provider_cache($provider);
        $minutes = (int)($record['minutes'] ?? 0);
        $content = new content(
            sprintf('00000000-0000-4000-8000-%012d', $this->cachedcount),
            (string)$record['name'],
            [],
            '<p>' . s((string)$record['name']) . '</p>',
            null,
            (string)($record['lang'] ?? 'en'),
            $minutes > 0 ? $minutes * MINSECS : null,
            (string)($record['category'] ?? 'Skills'),
            '1',
            ['shortname' => 'C' . $this->cachedcount]
        );
        $items = $cache->get() ? $cache->get()->get_items() : [];
        $items[] = $content;
        $cache->set(provider_result::from_items($items));
        return $content;
    }
}
