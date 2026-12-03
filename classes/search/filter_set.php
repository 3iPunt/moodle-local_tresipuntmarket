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

/**
 * Available filters value object.
 *
 * Stable contract between providers and the marketplace UI.
 *
 * IMPORTANT (simplified contract):
 * - Languages MUST be associative: code => label
 * - Categories MUST be associative: id => label
 * - Durations are counted, not labelled: number of contents keyed by their duration in seconds (0 for the ones
 *   without it), or null if the connector cannot filter by duration. The host draws the bars (duration_histogram).
 *
 * For languages and categories no indexed arrays are supported. If keys are numeric 0..n, entries are ignored.
 * This prevents the bug "value is the label".
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 3ipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class filter_set {
    /** @var filter_option[] */
    protected array $languages = [];

    /** @var filter_option[] */
    protected array $categories = [];

    /** @var duration_histogram Bars of the duration filter. */
    protected duration_histogram $duration;

    /**
     * Factory from raw provider values.
     *
     * @param array $languages Labels keyed by language code.
     * @param array $categories Labels keyed by category id.
     * @param array|null $durations Contents of the search without its duration keyed by their duration in seconds (0
     *                              for the ones without it); null if the connector cannot filter by duration.
     * @param search_filter $filter Current filter, to mark the selected options.
     * @return self
     */
    public static function from_raw_values(
        array $languages,
        array $categories,
        ?array $durations,
        search_filter $filter
    ): self {
        $instance = new self();

        $instance->languages = self::build_string_map_options($languages, $filter->get_language());
        $instance->categories = self::build_string_map_options($categories, $filter->get_category());
        $instance->duration = duration_histogram::from_counts($durations, $filter->get_duration());

        return $instance;
    }

    /**
     * Build options from an associative map value => label.
     *
     * - Accepts numeric keys (e.g. category ids 2,15,27) as valid values.
     * - Rejects indexed arrays (lists) where keys are 0..n-1 (lost ids).
     *
     * @param array $map
     * @param string|int|null $selected
     * @return filter_option[]
     */
    protected static function build_string_map_options(array $map, $selected): array {
        $options = [];

        // If it's a list (0..n-1), ids were lost -> do not guess value=label.
        if (self::is_list_array($map)) {
            return [];
        }

        foreach ($map as $value => $label) {
            $value = (string)$value;
            $label = (string)$label;

            if ($value === '' || $label === '') {
                continue;
            }

            $options[] = new filter_option(
                $value,
                $label,
                (string)$value === (string)$selected
            );
        }

        // In the order of the language of the user: strcmp() puts "Área" after "Zoología" and "idiomas" after both.
        \core_collator::asort_objects_by_method($options, 'get_label');

        return array_values($options);
    }

    /**
     * Check whether an array is a list (0..n-1) rather than an associative map.
     *
     * @param array $arr
     * @return bool
     */
    protected static function is_list_array(array $arr): bool {
        $i = 0;
        foreach ($arr as $k => $v) {
            if ($k !== $i) {
                return false;
            }
            $i++;
        }
        return true;
    }


    /**
     * Export as plain array (Mustache / WS safe).
     *
     * @return array
     */
    public function to_array(): array {
        return [
            'languages' => array_map(
                function (filter_option $o) {
                    return $o->to_array();
                },
                $this->languages
            ),
            'categories' => array_map(
                function (filter_option $o) {
                    return $o->to_array();
                },
                $this->categories
            ),
            'duration' => $this->duration->to_array(),
        ];
    }

    /**
     * Bars of the duration filter.
     *
     * @return duration_histogram
     */
    public function get_duration(): duration_histogram {
        return $this->duration;
    }
}
