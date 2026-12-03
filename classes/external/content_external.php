<?php
// This file is part of a plugin for Moodle - http://moodle.org/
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

/**
 * Content External.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_tresipuntmarket\external;

use context_coursecat;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use invalid_parameter_exception;
use local_tresipuntmarket\content;
use local_tresipuntmarket\deploy\deploy_options;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\local\content_id;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\provider;
use local_tresipuntmarket\search\duration_range;
use local_tresipuntmarket\search\provider_cache;
use local_tresipuntmarket\search\search_engine;
use local_tresipuntmarket\search\search_filter;
use moodle_exception;

/**
 * Search, selection and deploy of the contents of one catalogue.
 *
 * Every service takes the catalogue id: the catalogue decides the connector, its connection, the
 * context where permissions are checked (the tenant one in Workplace) and the content ids, which
 * travel as `<catalogid>:<contentid>`.
 */
class content_external extends external_api {
    /** @var int Most items a search page returns, whatever the caller asks for. */
    private const MAX_PERPAGE = 48;

    /** @var int Tags a card shows before the "+N" button. */
    private const VISIBLE_TAGS = 2;

    /** @var int Characters of the description the card and the import show: no need to send more. */
    private const DESCRIPTION_CHARS = 160;

    /** @var int Courses the usage dialog lists; the number on the card counts them all. */
    private const USAGE_LIST_MAX = 20;

    /**
     * Loads the catalogue of a call and checks the caller can use it.
     *
     * @param int $catalogid
     * @param bool $manage Whether the call creates courses: it needs :manage too.
     * @return catalog
     */
    private static function require_catalog(int $catalogid, bool $manage = false): catalog {
        $catalog = catalog_manager::get($catalogid);
        self::validate_context(catalog_manager::get_context($catalog));
        if ($manage) {
            catalog_manager::require_manage($catalog);
        } else {
            catalog_manager::require_use($catalog);
        }
        return $catalog;
    }

    /**
     * What the page shows when a call to the catalogue fails, and the error log for the unexpected ones.
     *
     * Connectors throw Moodle exceptions with a message meant for people and log them themselves (the
     * HTTP code, the address...). Anything else is unexpected and may hold paths or addresses: the page
     * gets the generic text and the detail goes to the error log of the panel, where secrets are removed.
     *
     * @param catalog $catalog
     * @param string $service Service that failed: search, items or deploy.
     * @param \Throwable $e
     * @param string $generic String of the plugin shown when the exception is not a Moodle one.
     * @return string Message for the response.
     */
    private static function report_catalog_error(
        catalog $catalog,
        string $service,
        \Throwable $e,
        string $generic = 'search_error_desc'
    ): string {
        if ($e instanceof moodle_exception) {
            return $e->getMessage();
        }
        error_logger::log((int)$catalog->get('id'), error_logger::TYPE_API, $e->getMessage(), [
            'service' => $service,
            'exception' => get_class($e),
        ]);
        debugging($e->getMessage(), DEBUG_DEVELOPER);
        return get_string($generic, 'local_tresipuntmarket');
    }

    /**
     * Exports a content for the templates.
     *
     * Catalogues send HTML descriptions and the templates print them unescaped, so they are
     * cleaned here once for every service. The id becomes the one of the interface, with its
     * catalogue, and the tags and the usage get the texts the card shows.
     *
     * @param content $content Content of the catalogue.
     * @param provider $provider Connector of the catalogue.
     * @param catalog $catalog
     * @param array $usage Courses that use each content of the response, by content id (content::get_usage_for()).
     * @return array
     */
    private static function export_content(content $content, provider $provider, catalog $catalog, array $usage): array {
        $data = $content->to_array($provider, $usage[$content->get_id()] ?? []);
        $data['id'] = content_id::build((int)$catalog->get('id'), $content->get_id());

        if (isset($data['description'])) {
            // Shortened with its tags closed: the card and the import only show that much.
            $data['description'] = shorten_text(clean_text((string)$data['description'], FORMAT_HTML), self::DESCRIPTION_CHARS);
        }
        // A catalogue may not know them (a Moodle course without image or forced language): the services return
        // them as required strings, so an empty value instead of null.
        foreach (['image', 'language', 'category', 'categoryid'] as $field) {
            $data[$field] = (string)($data[$field] ?? '');
        }

        $tags = array_values(array_filter(array_map('strval', $content->get_tags() ?? []), 'strlen'));
        $data['tags'] = [
            'visible' => array_map(static fn(string $t) => ['name' => $t], array_slice($tags, 0, self::VISIBLE_TAGS)),
            'all' => array_map(static fn(string $t) => ['name' => $t], $tags),
            'has_tags' => !empty($tags),
            'has_more' => count($tags) > self::VISIBLE_TAGS,
            'more_count' => max(0, count($tags) - self::VISIBLE_TAGS),
            'more_aria' => get_string('more_tags_aria', 'local_tresipuntmarket', max(0, count($tags) - self::VISIBLE_TAGS)),
            'total_label' => get_string('tags_count', 'local_tresipuntmarket', count($tags)),
        ];

        $uses = (int)($data['usage_count'] ?? 0);
        // A content used across many tenants would send hundreds of courses per card: the dialog lists the first ones.
        $data['usage_courses'] = array_slice($data['usage_courses'] ?? [], 0, self::USAGE_LIST_MAX);
        $data['usage_more'] = max(0, $uses - count($data['usage_courses']));
        $data['usage_label'] = $uses === 1
            ? get_string('usage_in_one', 'local_tresipuntmarket')
            : get_string('usage_in_many', 'local_tresipuntmarket', $uses);
        $data['usage_aria'] = $uses === 1
            ? get_string('usage_aria_one', 'local_tresipuntmarket')
            : get_string('usage_aria_many', 'local_tresipuntmarket', $uses);
        $data['usage_already'] = $uses === 1
            ? get_string('usage_already_one', 'local_tresipuntmarket')
            : get_string('usage_already_many', 'local_tresipuntmarket', $uses);

        return $data;
    }

    /**
     * Structure of the tags of a content.
     *
     * @return external_single_structure
     */
    private static function tags_structure(): external_single_structure {
        $tag = new external_single_structure(['name' => new external_value(PARAM_TEXT, 'Tag name')]);
        return new external_single_structure([
            'visible' => new external_multiple_structure($tag, 'Tags shown on the card'),
            'all' => new external_multiple_structure($tag, 'Every tag'),
            'has_tags' => new external_value(PARAM_BOOL, 'Whether there is any tag'),
            'has_more' => new external_value(PARAM_BOOL, 'Whether some tags are hidden'),
            'more_count' => new external_value(PARAM_INT, 'Number of hidden tags'),
            'more_aria' => new external_value(PARAM_TEXT, 'Label of the button that shows them'),
            'total_label' => new external_value(PARAM_TEXT, 'Title of the list of every tag'),
        ], 'Tags', VALUE_OPTIONAL);
    }

    /**
     * Search parameters.
     *
     * @return external_function_parameters
     */
    public static function search_parameters(): external_function_parameters {
        return new external_function_parameters([
            'catalogid' => new external_value(PARAM_INT, 'Catalogue id'),
            // Raw on purpose: PARAM_TEXT would reject a query with tags instead of cleaning it.
            'q'        => new external_value(PARAM_RAW, 'Search query', VALUE_DEFAULT, ''),
            'language' => new external_value(PARAM_ALPHANUMEXT, 'Language code', VALUE_DEFAULT, null),
            'category' => new external_value(PARAM_TEXT, 'Category id', VALUE_DEFAULT, null),
            'durationmin' => new external_value(PARAM_INT, 'Only contents longer than these seconds', VALUE_DEFAULT, null),
            'durationmax' => new external_value(PARAM_INT, 'Only contents of these seconds or less', VALUE_DEFAULT, null),
            'page'     => new external_value(PARAM_INT, 'Page number', VALUE_DEFAULT, 1),
            'perpage'  => new external_value(PARAM_INT, 'Items per page', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Search contents.
     *
     * @param int $catalogid
     * @param string $q
     * @param string|null $language
     * @param string|null $category
     * @param int|null $durationmin Seconds a content must exceed
     * @param int|null $durationmax Seconds a content may last at most
     * @param int $page
     * @param int $perpage
     * @return array
     * @throws invalid_parameter_exception
     */
    public static function search(
        int $catalogid,
        string $q = '',
        ?string $language = null,
        ?string $category = null,
        ?int $durationmin = null,
        ?int $durationmax = null,
        int $page = 1,
        int $perpage = 0
    ): array {

        $params = self::validate_parameters(
            self::search_parameters(),
            compact('catalogid', 'q', 'language', 'category', 'durationmin', 'durationmax', 'page', 'perpage')
        );

        $catalog = self::require_catalog($params['catalogid']);
        // Nothing below writes to the session, and the platform of the catalogue may take seconds to answer: the
        // other requests of the user (another tab, the next search) must not wait for the session lock meanwhile.
        \core\session\manager::write_close();

        $response = [
            'success' => false,
            'error'   => '',
        ];

        try {
            if ($params['perpage'] === 0) {
                $perpage = (int)get_config('local_tresipuntmarket', 'perpage');
            } else {
                $perpage = $params['perpage'];
            }
            // A page is never empty nor big enough to weigh megabytes.
            $perpage = max(1, min($perpage, self::MAX_PERPAGE));

            $provider = $catalog->get_provider_instance();

            $filter = new search_filter(
                trim(clean_param($params['q'], PARAM_TEXT)),
                $params['language'],
                duration_range::create($params['durationmin'], $params['durationmax']),
                $params['category'],
                $params['page'],
                $perpage
            );

            $engine = new search_engine($provider);
            $searchresult = $engine->search($filter);
            // Past the last page the engine returns the last one: the filters and the state are those of that page (a
            // connector that paginates reuses its answer for the filters only with the same page).
            $filter = $filter->with_page($searchresult->get_pagination()->get_page());

            $items = $searchresult->get_items();
            // One query for the usage of every card, counted in one context for the user.
            $usage = content::get_usage_for($provider, $items, catalog_manager::get_usage_context());

            $available = $provider->get_available_filters($filter);
            $state = $filter->to_array();
            if (!$available->get_duration()->is_supported()) {
                // A connector that cannot filter by duration ignored it: the page must not show it as applied.
                $state['durationmin'] = null;
                $state['durationmax'] = null;
            }

            $response['data'] = [
                'items' => array_map(
                    static fn($content) => self::export_content($content, $provider, $catalog, $usage),
                    $items
                ),
                'pagination' => $searchresult
                    ->get_pagination()
                    ->export_for_template($provider, $filter->to_array()),
                'filters' => [
                    'available' => $available->to_array(),
                    'state'     => $state,
                ],
            ];
            $response['data']['has_items'] = count($response['data']['items']) > 0;

            // A search without filters says how many courses the catalogue has and in which languages: the portal
            // shows them from the cache.
            $total = $searchresult->get_pagination()->get_total();
            $unfiltered = $filter->get_query() === '' && $filter->get_language() === null
                && $filter->get_category() === null && $filter->get_duration() === null;
            if ($total !== null && $unfiltered) {
                $languages = array_column($response['data']['filters']['available']['languages'] ?? [], 'value');
                (new provider_cache($provider))->set_total($total, $languages);
            }
            $limit = max(0, (int)get_config('local_tresipuntmarket', 'limit'));
            $response['data']['cart']['limit'] = $limit;
            // Without a limit there is no "of N" to show.
            $response['data']['cart']['oflimit'] = $limit > 0 ? get_string('of_limit', 'local_tresipuntmarket', $limit) : '';

            $response['success'] = true;
        } catch (\Throwable $e) {
            $response['error'] = self::report_catalog_error($catalog, 'search', $e);
        }

        return $response;
    }

    /**
     * Search returns.
     *
     * @return external_single_structure
     */
    public static function search_returns(): external_single_structure {
        $option = new external_single_structure([
            'value'    => new external_value(PARAM_TEXT, 'Value'),
            'label'    => new external_value(PARAM_TEXT, 'Label'),
            'selected' => new external_value(PARAM_BOOL, 'Selected'),
        ]);

        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Operation success'),
            'error'   => new external_value(PARAM_TEXT, 'Error message', VALUE_DEFAULT, ''),
            'data'    => new external_single_structure([
                'has_items' => new external_value(PARAM_BOOL, 'Has items', VALUE_OPTIONAL),
                'items' => new external_multiple_structure(
                    new external_single_structure([
                        'id'          => new external_value(PARAM_TEXT, 'Content id, <catalogid>:<contentid>'),
                        'name'        => new external_value(PARAM_TEXT, 'Name'),
                        'description' => new external_value(PARAM_RAW, 'Description, cleaned HTML'),
                        'image'       => new external_value(PARAM_URL, 'Image'),
                        'language'    => new external_value(PARAM_ALPHANUMEXT, 'Language code'),
                        'duration'    => new external_value(PARAM_TEXT, 'Duration label'),
                        'category'    => new external_value(PARAM_TEXT, 'Category label'),
                        'categoryid'  => new external_value(PARAM_TEXT, 'Category value'),
                        'tags'        => self::tags_structure(),

                        'usage_courses' => new external_multiple_structure(
                            new external_single_structure([
                                'view_url'  => new external_value(PARAM_URL, 'Course url'),
                                'fullname'  => new external_value(PARAM_TEXT, 'Course fullname'),
                                'timeadded' => new external_value(PARAM_INT, 'When it was imported', VALUE_OPTIONAL),
                            ]),
                            'Usage courses',
                            VALUE_OPTIONAL
                        ),

                        'usage_count'   => new external_value(PARAM_INT, 'Usage count', VALUE_DEFAULT, 0),
                        'usage_more'    => new external_value(PARAM_INT, 'Courses not in usage_courses', VALUE_DEFAULT, 0),
                        'has_usage'     => new external_value(PARAM_BOOL, 'Has usage', VALUE_DEFAULT, false),
                        'usage_label'   => new external_value(PARAM_TEXT, 'Usage button text'),
                        'usage_aria'    => new external_value(PARAM_TEXT, 'Usage button label'),
                        'usage_already' => new external_value(PARAM_RAW, 'Usage dialog summary, with markup'),
                    ]),
                    'List of contents'
                ),

                'pagination' => new external_single_structure([
                    'page'      => new external_value(PARAM_INT, 'Current page'),
                    'perpage'   => new external_value(PARAM_INT, 'Items per page'),

                    'total'     => new external_value(PARAM_INT, 'Total items', VALUE_OPTIONAL),
                    'has_total' => new external_value(PARAM_BOOL, 'Has total', VALUE_OPTIONAL),

                    'from'      => new external_value(PARAM_INT, 'First item index', VALUE_OPTIONAL),
                    'to'        => new external_value(PARAM_INT, 'Last item index', VALUE_OPTIONAL),
                    'totaltext' => new external_value(PARAM_TEXT, 'Total, as the language writes it', VALUE_OPTIONAL),
                    'fromtext'  => new external_value(PARAM_TEXT, 'First item index, as the language writes it', VALUE_OPTIONAL),
                    'totext'    => new external_value(PARAM_TEXT, 'Last item index, as the language writes it', VALUE_OPTIONAL),

                    'has_pages' => new external_value(PARAM_BOOL, 'Has pages', VALUE_OPTIONAL),

                    'prev' => new external_single_structure([
                        'page' => new external_value(PARAM_INT, 'Previous page number'),
                    ], 'Previous page', VALUE_OPTIONAL),

                    'next' => new external_single_structure([
                        'page' => new external_value(PARAM_INT, 'Next page number'),
                    ], 'Next page', VALUE_OPTIONAL),

                    'pages' => new external_multiple_structure(
                        new external_single_structure([
                            'ellipsis' => new external_value(PARAM_BOOL, 'Is ellipsis item'),
                            'number'   => new external_value(PARAM_INT, 'Page number', VALUE_OPTIONAL),
                            'page'     => new external_value(PARAM_INT, 'Target page number', VALUE_OPTIONAL),
                            'active'   => new external_value(PARAM_BOOL, 'Is current page', VALUE_OPTIONAL),
                        ]),
                        'Pagination pages',
                        VALUE_OPTIONAL
                    ),
                ]),

                'filters' => new external_single_structure([
                    'available' => new external_single_structure([
                        'languages' => new external_multiple_structure($option),
                        'categories' => new external_multiple_structure($option),
                        'duration' => new external_single_structure([
                            'supported' => new external_value(PARAM_BOOL, 'Whether the connector filters by duration'),
                            'show' => new external_value(PARAM_BOOL, 'Whether the page shows the duration filter'),
                            'total' => new external_value(PARAM_INT, 'Contents with a duration, whatever the duration chosen'),
                            'unknown' => new external_value(PARAM_INT, 'Contents without a duration'),
                            'bins' => new external_multiple_structure(new external_single_structure([
                                'from' => new external_value(PARAM_INT, 'Longer than these seconds (the first bar: from)'),
                                'to' => new external_value(PARAM_INT, 'Up to these seconds'),
                                'count' => new external_value(PARAM_INT, 'Contents in the bar'),
                            ]), 'Bars from the shortest contents to the longest; empty if they last about the same'),
                        ], 'Duration filter'),
                    ]),

                    'state' => new external_single_structure([
                        'q'        => new external_value(PARAM_TEXT, 'Search query', VALUE_DEFAULT, ''),
                        'language' => new external_value(PARAM_ALPHANUMEXT, 'Language code', VALUE_DEFAULT, ''),

                        'durationmin' => new external_value(PARAM_INT, 'Longer than these seconds', VALUE_OPTIONAL),
                        'durationmax' => new external_value(PARAM_INT, 'Up to these seconds', VALUE_OPTIONAL),
                        'category' => new external_value(PARAM_RAW, 'Category id', VALUE_OPTIONAL),

                        'page'     => new external_value(PARAM_INT, 'Page', VALUE_DEFAULT, 1),
                        'perpage'  => new external_value(PARAM_INT, 'Per page', VALUE_DEFAULT, 0),
                    ]),
                ]),

                'cart' => new external_single_structure([
                    'limit' => new external_value(PARAM_INT, 'Limit'),
                    'oflimit' => new external_value(PARAM_TEXT, 'Of Limit'),
                ]),

            ], 'Search data', VALUE_OPTIONAL),
        ]);
    }

    /**
     * Items parameters.
     *
     * @return external_function_parameters
     */
    public static function items_parameters(): external_function_parameters {
        return new external_function_parameters([
            'catalogid' => new external_value(PARAM_INT, 'Catalogue id'),
            'ids' => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Content id, <catalogid>:<contentid>')
            ),
        ]);
    }

    /**
     * Contents of the selection, for the import page.
     *
     * @param int $catalogid
     * @param array $ids
     * @return array
     * @throws invalid_parameter_exception
     */
    public static function items(int $catalogid, array $ids): array {

        $params = self::validate_parameters(
            self::items_parameters(),
            compact('catalogid', 'ids')
        );

        $catalog = self::require_catalog($params['catalogid']);
        // As in search(): read only, and the platform may be slow.
        \core\session\manager::write_close();

        $response = [
            'success' => false,
            'error'   => '',
            'data'    => [
                'items' => [],
            ],
        ];

        if (empty($params['ids'])) {
            $response['error'] = get_string('noitems', 'local_tresipuntmarket');
            return $response;
        }

        // The browser keeps the selection: the limit is checked here too.
        $limit = max(0, (int)get_config('local_tresipuntmarket', 'limit'));
        if ($limit > 0 && count($params['ids']) > $limit) {
            $response['error'] = get_string('cart_limit_reached', 'local_tresipuntmarket', $limit);
            return $response;
        }

        try {
            // Ids of another catalogue are rejected, not looked up in this one (nor logged as its failure).
            $contentids = content_id::to_content_ids($catalog, $params['ids']);
        } catch (moodle_exception $e) {
            $response['error'] = $e->getMessage();
            return $response;
        }

        try {
            $provider = $catalog->get_provider_instance();
            $contents = $provider->get_contents($contentids);
            // The import page shows no usage (items_returns() has none): an empty list per content skips its query.
            $usage = array_fill_keys(array_map(static fn($content) => $content->get_id(), $contents), []);

            $response['data'] = [
                'items' => array_map(
                    static fn($content) => self::export_content($content, $provider, $catalog, $usage),
                    $contents
                ),
            ];

            $response['success'] = true;
        } catch (\Throwable $e) {
            $response['error'] = self::report_catalog_error($catalog, 'items', $e);
        }

        return $response;
    }

    /**
     * Items returns.
     *
     * @return external_single_structure
     */
    public static function items_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Operation success'),
            'error'   => new external_value(PARAM_TEXT, 'Error message', VALUE_DEFAULT, ''),
            'data'    => new external_single_structure([
                'items' => new external_multiple_structure(
                    new external_single_structure([
                        'id' => new external_value(PARAM_TEXT, 'Content id, <catalogid>:<contentid>'),
                        'name' => new external_value(PARAM_TEXT, 'Name'),
                        'description' => new external_value(PARAM_RAW, 'Description, cleaned HTML'),
                        'image' => new external_value(PARAM_RAW_TRIMMED, 'Image url', VALUE_OPTIONAL),
                        'category' => new external_value(PARAM_TEXT, 'Category'),
                        'language' => new external_value(PARAM_ALPHANUMEXT, 'Language'),
                        'duration' => new external_value(PARAM_TEXT, 'Duration label', VALUE_OPTIONAL),
                        'tags' => self::tags_structure(),
                    ])
                ),
            ], 'Items data', VALUE_OPTIONAL),
        ]);
    }

    /**
     * Deploy parameters.
     *
     * @return external_function_parameters
     */
    public static function deploy_parameters(): external_function_parameters {
        return new external_function_parameters([
            'catalogid' => new external_value(PARAM_INT, 'Catalogue id'),
            'item' => new external_single_structure([
                'id' => new external_value(
                    PARAM_TEXT,
                    'Content id, <catalogid>:<contentid>'
                ),
                'categoryid' => new external_value(
                    PARAM_INT,
                    'Destination category id'
                ),
                'type' => new external_value(
                    PARAM_TEXT,
                    'Import type (single|multi)'
                ),
                'format' => new external_value(
                    PARAM_TEXT,
                    'Course format (singleactivity | topics | weeks | ...)'
                ),
            ]),
        ]);
    }

    /**
     * Deploy content.
     *
     * @param int $catalogid
     * @param array $item
     * @return array
     * @throws invalid_parameter_exception
     */
    public static function deploy(int $catalogid, array $item): array {

        $params = self::validate_parameters(
            self::deploy_parameters(),
            compact('catalogid', 'item')
        );

        $catalog = self::require_catalog($params['catalogid'], true);

        // Course creation requires the specific capability on the destination category.
        $categorycontext = context_coursecat::instance((int)$params['item']['categoryid']);
        require_capability('moodle/course:create', $categorycontext);

        $response = [
            'success' => false,
            'error'   => '',
            'errorcode' => '',
            'data'    => [
                'courseid' => 0,
                'courseurl' => '',
            ],
        ];

        try {
            $contentids = content_id::to_content_ids($catalog, [$params['item']['id']]);
        } catch (moodle_exception $e) {
            $response['error'] = $e->getMessage();
            $response['errorcode'] = $e->errorcode;
            return $response;
        }

        // The options are checked before calling the catalogue: a wrong category, type or format costs no call.
        try {
            $options = new deploy_options(
                (int)$params['item']['categoryid'],
                $params['item']['type'],
                $params['item']['format'] ?? null
            );
        } catch (moodle_exception $e) {
            $response['error'] = $e->getMessage();
            $response['errorcode'] = $e->errorcode;
            return $response;
        }

        // Reading the content is a call to the catalogue; the deploy below logs its own failures.
        try {
            $provider = $catalog->get_provider_instance();
            $contents = $provider->get_contents($contentids);
        } catch (\Throwable $e) {
            $response['error'] = self::report_catalog_error($catalog, 'deploy', $e, 'deploy_error_generic');
            $response['errorcode'] = $e instanceof moodle_exception ? $e->errorcode : '';
            return $response;
        }
        if (empty($contents)) {
            $response['error'] = get_string('contentnotfound', 'local_tresipuntmarket');
            $response['errorcode'] = 'contentnotfound';
            return $response;
        }
        $content = reset($contents);

        try {
            $result = $provider->deploy($content, $options);

            $response['data'] = [
                'courseid'  => $result['courseid'],
                'courseurl' => $result['courseurl'],
                // Created, but with something the person should know: no image, completion by view...
                'warnings'  => array_values($result['warnings'] ?? []),
            ];

            $response['success'] = true;
        } catch (moodle_exception $e) {
            // Known functional errors go to the page, with their code for whoever has to fix them.
            $response['error'] = $e->getMessage();
            $response['errorcode'] = $e->errorcode;
        } catch (\Throwable $e) {
            // Unexpected errors must not break the AJAX response, nor show internals (paths, queries,
            // addresses with keys) to the person: the detail goes to the developer debug output.
            debugging($e->getMessage(), DEBUG_DEVELOPER);
            $response['error'] = get_string('deploy_error_generic', 'local_tresipuntmarket');
        }

        return $response;
    }

    /**
     * Deploy returns.
     *
     * @return external_single_structure
     */
    public static function deploy_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(
                PARAM_BOOL,
                'Whether this content was deployed successfully'
            ),
            'error' => new external_value(
                PARAM_TEXT,
                'Course-specific error message',
                VALUE_DEFAULT,
                ''
            ),
            'errorcode' => new external_value(
                PARAM_ALPHANUMEXT,
                'Code of the error, shown with the message for whoever fixes it',
                VALUE_DEFAULT,
                ''
            ),
            'data' => new external_single_structure([
                'courseid' => new external_value(
                    PARAM_INT,
                    'Created course id',
                    VALUE_OPTIONAL
                ),
                'courseurl' => new external_value(
                    PARAM_URL,
                    'Created course url',
                    VALUE_OPTIONAL
                ),
                'warnings' => new external_multiple_structure(
                    new external_value(PARAM_TEXT, 'Warning about the created course'),
                    'Warnings about the created course',
                    VALUE_DEFAULT,
                    []
                ),
            ], 'Deploy result data', VALUE_OPTIONAL),
        ]);
    }
}
