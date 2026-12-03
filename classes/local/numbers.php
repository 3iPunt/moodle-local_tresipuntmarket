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

namespace local_tresipuntmarket\local;

/**
 * Numbers as the language of the user writes them: "3.147" in Spanish and Catalan, "3,147" in English.
 *
 * format_float() of Moodle only localises the decimal point; the thousands separator comes from the language pack
 * (langconfig: decsep and thousandssep).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class numbers {
    /**
     * A whole number with the separators of the language.
     *
     * @param int $value Number
     * @return string
     */
    public static function format(int $value): string {
        return number_format(
            $value,
            0,
            get_string('decsep', 'langconfig'),
            get_string('thousandssep', 'langconfig')
        );
    }
}
