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

/**
 * Colour and logo of a catalogue on its pages (search, import and deploy).
 *
 * The pages read everything from CSS custom properties set on their root, so a catalogue
 * without its own colour gets the defaults of styles.css: the orange of Tresipunt on buttons and
 * links, the theme primary on the other accents.
 *
 * @package    local_tresipuntmarket
 * @copyright  2026 Tresipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog_theme {
    /** @var string Card background of Boost in light mode: text in the primary colour must read on it. */
    private const LIGHT_SURFACE = '#ffffff';

    /** @var string Card background of Boost 5.3 in dark mode: --bs-white is remapped to gray-800. */
    private const DARK_SURFACE = '#343a40';

    /** @var float WCAG AA contrast for normal text. */
    private const AA = 4.5;

    /**
     * Inline style for the root of a catalogue page, or '' to keep the theme colours.
     *
     * The primary goes as is on buttons, with the text colour the catalogue gives for it. Text drawn
     * in the primary colour (links, selected chips) gets its own variants, darkened for light mode
     * and lightened for dark mode until they reach AA: a brand colour is rarely readable on both.
     *
     * @param catalog $catalog
     * @return string
     */
    public static function style(catalog $catalog): string {
        $primary = self::normalise_hex((string)$catalog->get_primary_color());
        if ($primary === null) {
            return '';
        }

        $onprimary = self::normalise_hex((string)$catalog->get_text_on_primary()) ?? self::text_on($primary);

        $vars = [
            '--tpm-primary' => $primary,
            '--tpm-on-primary' => $onprimary,
            '--tpm-primary-rgb' => implode(', ', self::rgb($primary)),
            '--tpm-primary-text' => self::reach_contrast($primary, self::LIGHT_SURFACE, [0, 0, 0]),
            '--tpm-primary-text-dark' => self::reach_contrast($primary, self::DARK_SURFACE, [255, 255, 255]),
        ];

        $style = '';
        foreach ($vars as $name => $value) {
            $style .= $name . ': ' . $value . '; ';
        }
        return trim($style);
    }

    /**
     * Logo of the catalogue: the one uploaded in the panel or the default of its provider.
     *
     * @param catalog $catalog
     * @return string Empty when there is none.
     */
    public static function logo_url(catalog $catalog): string {
        $url = $catalog->get_logo_url();
        if ($url instanceof \moodle_url) {
            return $url->out(false);
        }
        return (string)$url;
    }

    /**
     * Only well-formed #rrggbb values reach the style attribute.
     *
     * @param string $value
     * @return string|null Lower case #rrggbb, or null.
     */
    private static function normalise_hex(string $value): ?string {
        $value = strtolower(trim($value));
        if (preg_match('/^#[0-9a-f]{3}$/', $value)) {
            $value = '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3];
        }
        return preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : null;
    }

    /**
     * Red, green and blue of a #rrggbb colour.
     *
     * @param string $hex
     * @return int[]
     */
    private static function rgb(string $hex): array {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    /**
     * WCAG relative luminance.
     *
     * @param int[] $rgb
     * @return float
     */
    private static function luminance(array $rgb): float {
        $channels = array_map(static function (int $c): float {
            $c = $c / 255;
            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $rgb);
        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * WCAG contrast ratio between two colours.
     *
     * @param int[] $a
     * @param int[] $b
     * @return float
     */
    private static function contrast(array $a, array $b): float {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * White or black, whichever reads better on the colour (when the catalogue does not say).
     *
     * @param string $hex
     * @return string
     */
    private static function text_on(string $hex): string {
        $rgb = self::rgb($hex);
        return self::contrast($rgb, [255, 255, 255]) >= self::contrast($rgb, [0, 0, 0]) ? '#ffffff' : '#000000';
    }

    /**
     * Mixes the colour towards a target (black or white) until it reaches AA on the surface.
     *
     * @param string $hex Starting colour.
     * @param string $surface Background the text sits on.
     * @param int[] $target Colour to mix with.
     * @return string #rrggbb
     */
    private static function reach_contrast(string $hex, string $surface, array $target): string {
        $rgb = self::rgb($hex);
        $bg = self::rgb($surface);

        for ($step = 0; $step <= 20; $step++) {
            $weight = $step / 20;
            $mixed = [];
            foreach ($rgb as $i => $c) {
                $mixed[$i] = (int)round($c + ($target[$i] - $c) * $weight);
            }
            if (self::contrast($mixed, $bg) >= self::AA) {
                return sprintf('#%02x%02x%02x', $mixed[0], $mixed[1], $mixed[2]);
            }
        }
        return sprintf('#%02x%02x%02x', $target[0], $target[1], $target[2]);
    }
}
