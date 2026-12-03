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

namespace local_tresipuntmarket\output;

use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\local\numbers;
use local_tresipuntmarket\search\provider_cache;
use renderer_base;
use stdClass;

/**
 * Portal: the catalogues the person can use, or why there is none.
 *
 * @package    local_tresipuntmarket
 * @copyright  2025 3ipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class index_page implements \renderable, \templatable {
    /** @var int From this many catalogues on, the portal offers a search box: more than two rows of three cards. */
    private const SEARCH_FROM = 7;

    /** @var catalog[] Enabled catalogues visible to the person. */
    private array $catalogs;

    /** @var bool Whether the person administers catalogues. */
    private bool $canmanage;

    /**
     * Constructor.
     *
     * @param catalog[] $catalogs
     * @param bool $canmanage
     */
    public function __construct(array $catalogs, bool $canmanage) {
        $this->catalogs = $catalogs;
        $this->canmanage = $canmanage;
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        $data = new stdClass();
        $data->iconurl = $output->image_url('icon', 'local_tresipuntmarket')->out(false);
        $data->tresipuntlogo = $output->image_url('tresipunt_logo', 'local_tresipuntmarket')->out(false);
        $data->canmanage = $this->canmanage;
        $data->panelurl = catalog_pages::panel_url()->out(false);
        $data->helpurl = catalog_pages::panel_health_url()->out(false);

        // Every card shows its logo: one query for all of them, not one per catalogue.
        catalog::preload_logos($this->catalogs);
        $items = [];
        $providers = [];
        foreach ($this->catalogs as $catalog) {
            $provider = (string)$catalog->get('provider');
            if (!isset($providers[$provider])) {
                $providers[$provider] = [
                    'name' => $provider,
                    'label' => self::provider_label($provider),
                    'iconurl' => self::provider_icon($provider),
                    'count' => 0,
                ];
            }
            $providers[$provider]['count']++;

            $name = $catalog->get_formatted_name();
            // What the catalogue holds, from the cache of its last search or test: courses and languages.
            $summary = provider_cache::get_cached_total((int)$catalog->get('id'));
            $description = html_entity_decode(strip_tags($catalog->get_formatted_description()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $courses = self::courses_label($summary);
            $languages = self::languages_label($summary);
            $items[] = [
                'id' => (int)$catalog->get('id'),
                'name' => $name,
                'host' => self::host($catalog),
                // Plain text: the whole card is a link, so the description cannot bring links of its own (and as
                // html_to_text() would shout the bold, the tags are just dropped).
                'description' => shorten_text(trim($description), 120),
                'provider' => $provider,
                'providerlabel' => $providers[$provider]['label'],
                'providericon' => $providers[$provider]['iconurl'],
                'courses' => $courses,
                'languages' => $languages,
                'hasstats' => $courses !== '' || $languages !== '',
                'logourl' => catalog_theme::logo_url($catalog),
                'style' => catalog_theme::style($catalog),
                'url' => catalog_pages::search_url((int)$catalog->get('id'))->out(false),
                // Lower case, without accents: what the search box compares with.
                'searchtext' => \core_text::strtolower(\core_text::specialtoascii($name . ' ' .
                    $providers[$provider]['label'])),
            ];
        }

        $data->catalogs = $items;
        $data->hascatalogs = !empty($items);
        $data->total = count($items);
        $data->showsearch = count($items) >= self::SEARCH_FROM;
        $data->providers = array_values($providers);
        $data->showproviders = count($providers) > 1;

        return $data;
    }

    /**
     * Host the catalogue connects to, from the first address of its connection settings.
     *
     * Read from the saved settings: the portal never calls a catalogue (number of courses and languages
     * would need its API, so they are not shown).
     *
     * @param catalog $catalog
     * @return string Empty when the connector has no address field.
     */
    private static function host(catalog $catalog): string {
        try {
            $fields = catalog_manager::get_config_definition((string)$catalog->get('provider'));
        } catch (\moodle_exception $e) {
            return '';
        }
        foreach ($fields as $name => $field) {
            if ($field['type'] !== 'url') {
                continue;
            }
            $host = parse_url((string)$catalog->get_config_value($name, ''), PHP_URL_HOST);
            if ($host) {
                return (string)$host;
            }
        }
        return '';
    }

    /**
     * Name people know the connector by.
     *
     * @param string $provider
     * @return string
     */
    private static function provider_label(string $provider): string {
        $component = 'tresipuntmarket_' . $provider;
        if (get_string_manager()->string_exists('pluginname', $component)) {
            return get_string('pluginname', $component);
        }
        return $provider;
    }

    /**
     * Icon of the kind of provider (pix/icon of the connector), next to its name: the logo of the card may be another.
     *
     * @param string $provider
     * @return string Empty when the connector is not installed.
     */
    private static function provider_icon(string $provider): string {
        try {
            $classname = catalog_manager::get_provider_class($provider);
        } catch (\moodle_exception $e) {
            return '';
        }
        return $classname::get_provider_icon_url()->out(false);
    }

    /**
     * Languages of the courses of the catalogue, as codes: «ES · CA · EN», at most four and «+N» for the rest.
     *
     * @param array|null $summary From provider_cache::get_cached_total()
     * @return string Empty while they are unknown
     */
    private static function languages_label(?array $summary): string {
        $codes = array_map(
            static fn(string $code): string => \core_text::strtoupper(str_replace('_', '-', $code)),
            $summary['languages'] ?? []
        );
        if (!$codes) {
            return '';
        }
        $label = implode(' · ', array_slice($codes, 0, 4));
        return count($codes) > 4 ? $label . ' +' . (count($codes) - 4) : $label;
    }

    /**
     * Courses of the catalogue when its platform was last asked (a search or a connection test), from the cache: the
     * portal never calls a catalogue.
     *
     * @param array|null $total From provider_cache::get_cached_total()
     * @return string Empty while the number is unknown.
     */
    private static function courses_label(?array $total): string {
        if ($total === null) {
            return '';
        }
        if ($total['total'] === 1) {
            return get_string('index_coursesone', 'local_tresipuntmarket');
        }
        // As the language of the user writes numbers: "3.147" in Spanish, "3,147" in English.
        return get_string('index_courses', 'local_tresipuntmarket', numbers::format($total['total']));
    }
}
