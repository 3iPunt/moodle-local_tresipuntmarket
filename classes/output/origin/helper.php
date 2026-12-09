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

namespace local_tresipuntmarket\output\origin;

use core\clock;
use core\di;

/**
 * Pieces shared by the pages of the catalogue provider: dates in words, the state of a client and the readiness of a
 * course as the canvas writes them (Prov-Main, Prov-Badge).
 *
 * Only formats what it receives: it reads no table and calls no class of the backend.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {
    /** @var string Component of the strings. */
    public const COMPONENT = 'local_tresipuntmarket';

    /** @var string[] Client states, in the order client::get_state() decides them. */
    public const CLIENT_STATES = ['revoked', 'suspended', 'expired', 'pending', 'active'];

    /** @var string[] What keeps a course out of the catalogue, in the order the canvas lists them. */
    public const BLOCKERS = ['notvisible', 'notpublished', 'disabled', 'outofdates'];

    /** @var string[] What makes a course worse in the catalogue, in the order the canvas lists them. */
    public const WARNINGS = ['noduration', 'nolang', 'noimage', 'nosummary', 'noactivities'];

    /** @var int Days before the expiry from which a date is highlighted. */
    public const EXPIRY_SOON = 30;

    /**
     * Time now, from the clock of Moodle (frozen in the tests).
     *
     * @return int
     */
    public static function now(): int {
        return di::get(clock::class)->time();
    }

    /**
     * Short date, as the canvas writes it (12/11/2027).
     *
     * @param int $time Timestamp
     * @return string
     */
    public static function date(int $time): string {
        return userdate($time, get_string('strftimedatefullshort', 'langconfig'));
    }

    /**
     * Date and time, for "Checked …" and "Created …".
     *
     * @param int $time Timestamp
     * @return string
     */
    public static function datetime(int $time): string {
        return userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * How long ago, in words: "2 h ago", "3 days ago" and, from 30 days, the date. "Never" for 0.
     *
     * @param int $time Timestamp, 0 for never
     * @return string
     */
    public static function ago(int $time): string {
        if ($time <= 0) {
            return get_string('origin_time_never', self::COMPONENT);
        }
        $seconds = max(0, self::now() - $time);
        if ($seconds < MINSECS) {
            return get_string('origin_time_justnow', self::COMPONENT);
        }
        if ($seconds < HOURSECS) {
            return get_string('origin_time_minutesago', self::COMPONENT, intdiv($seconds, MINSECS));
        }
        if ($seconds < DAYSECS) {
            return get_string('origin_time_hoursago', self::COMPONENT, intdiv($seconds, HOURSECS));
        }
        $days = intdiv($seconds, DAYSECS);
        if ($days < 30) {
            return $days === 1 ? get_string('origin_time_yesterday', self::COMPONENT)
                : get_string('origin_time_daysago', self::COMPONENT, $days);
        }
        return self::date($time);
    }

    /**
     * Whole days from now to a date: negative when it has passed (0 for less than a day either way).
     *
     * @param int $time Timestamp
     * @return int
     */
    public static function days_to(int $time): int {
        $diff = $time - self::now();
        return $diff >= 0 ? intdiv($diff, DAYSECS) : -intdiv(-$diff, DAYSECS);
    }

    /**
     * Expiry of an access: its date, how far it is ("in 18 days", "expired 3 days ago") and its tone, to highlight it
     * from 30 days before (Prov-Clientes).
     *
     * @param int $time Expiry, 0 for none
     * @return array{date: string, when: string, tone: string, soon: bool, past: bool}
     */
    public static function expiry(int $time): array {
        if ($time <= 0) {
            return ['date' => get_string('origin_time_noexpiry', self::COMPONENT), 'when' => '', 'tone' => 'normal',
                'soon' => false, 'past' => false];
        }
        $days = self::days_to($time);
        if ($time <= self::now()) {
            $ago = -$days;
            if ($ago <= 0) {
                $when = get_string('origin_time_expiredtoday', self::COMPONENT);
            } else if ($ago === 1) {
                $when = get_string('origin_time_expiredyesterday', self::COMPONENT);
            } else {
                $when = get_string('origin_time_expiredago', self::COMPONENT, $ago);
            }
            return ['date' => self::date($time), 'when' => $when, 'tone' => 'error', 'soon' => false, 'past' => true];
        }
        if ($days === 0) {
            $when = get_string('origin_time_today', self::COMPONENT);
        } else if ($days === 1) {
            $when = get_string('origin_time_tomorrow', self::COMPONENT);
        } else {
            $when = get_string('origin_time_indays', self::COMPONENT, $days);
        }
        $soon = $days <= self::EXPIRY_SOON;
        return ['date' => self::date($time), 'when' => $when, 'tone' => $soon ? 'warning' : 'normal', 'soon' => $soon,
            'past' => false];
    }

    /**
     * Context of the state label (local_tresipuntmarket/origin_badge).
     *
     * @param string $type One of badge::TYPES
     * @param string $text Text instead of the word of the type ("Missing: duration"), or '' for the word
     * @param bool $large Larger label, for the page of a course
     * @return array
     */
    public static function badge(string $type, string $text = '', bool $large = false): array {
        return (new badge($type, $text, $large))->export();
    }

    /**
     * Readiness of a course for the catalogue: the traffic light, its words and the detail of each check
     * (Prov-Cursos, Prov-Curso-ofrecer).
     *
     * @param array $blockers Codes of helper::BLOCKERS that fail
     * @param array $warnings Codes of helper::WARNINGS that fail
     * @return array{level: string, badge: array, groups: array, needsprepare: bool, summary: string}
     */
    public static function readiness(array $blockers, array $warnings): array {
        $blockers = array_values(array_intersect(self::BLOCKERS, $blockers));
        $warnings = array_values(array_intersect(self::WARNINGS, $warnings));
        $c = self::COMPONENT;

        if ($blockers) {
            $level = 'blocked';
            $labels = array_map(fn($code) => get_string('origin_ready_label_' . $code, $c), $blockers);
            $text = self::sentence(implode(', ', $labels));
        } else if ($warnings) {
            $level = 'warning';
            $labels = array_map(fn($code) => get_string('origin_ready_label_' . $code, $c), $warnings);
            $key = count($warnings) === 1 ? 'origin_ready_missing_one' : 'origin_ready_missing_many';
            $text = get_string($key, $c, implode(', ', $labels));
        } else {
            $level = 'ready';
            $text = '';
        }

        // The line «Active and within its dates» of the canvas covers two codes.
        $checks = [
            'blockers' => [
                'notvisible' => in_array('notvisible', $blockers),
                'notpublished' => in_array('notpublished', $blockers),
                'disabled' => in_array('disabled', $blockers) || in_array('outofdates', $blockers),
            ],
            'warnings' => [],
        ];
        foreach (self::WARNINGS as $code) {
            $checks['warnings'][$code] = in_array($code, $warnings);
        }

        $groups = [];
        foreach ($checks as $group => $items) {
            $list = [];
            foreach ($items as $code => $fails) {
                $item = [
                    'code' => $code,
                    'isblocker' => $group === 'blockers',
                    'fails' => $fails,
                    'ok' => !$fails,
                    'text' => get_string('origin_ready_' . ($fails ? 'fail' : 'ok') . '_' . $code, $c),
                    'note' => '',
                ];
                if ($fails && get_string_manager()->string_exists('origin_ready_note_' . $code, $c)) {
                    $item['note'] = get_string('origin_ready_note_' . $code, $c);
                }
                $item['hasnote'] = $item['note'] !== '';
                $list[] = $item;
            }
            $groups[] = [
                'id' => $group,
                'title' => get_string('origin_ready_group_' . $group, $c),
                'subtitle' => get_string('origin_ready_group_' . $group . '_desc', $c),
                'items' => $list,
            ];
        }

        $summary = '';
        if ($level !== 'ready') {
            $summary = get_string('origin_ready_summary_' . $level, $c);
        }

        return [
            'level' => $level,
            'badge' => self::badge($level, $text),
            'groups' => $groups,
            'needsprepare' => $level !== 'ready',
            'summary' => $summary,
        ];
    }

    /**
     * First letter in upper case, for a list that starts a label.
     *
     * @param string $text Text
     * @return string
     */
    public static function sentence(string $text): string {
        return \core_text::strtoupper(\core_text::substr($text, 0, 1)) . \core_text::substr($text, 1);
    }

    /**
     * Who sees a course among the active clients: "All clients", "1 of 2 clients", "Nobody".
     *
     * @param string $offerstate offered, withdrawn or notoffered
     * @param int $visible Active clients that see it
     * @param int $total Active clients
     * @return array{text: string, nobody: bool}
     */
    public static function seen_by(string $offerstate, int $visible, int $total): array {
        $c = self::COMPONENT;
        if ($offerstate === 'withdrawn') {
            return ['text' => get_string('origin_seenby_withdrawn', $c), 'nobody' => true];
        }
        if ($offerstate !== 'offered' || $visible <= 0) {
            return ['text' => get_string($total ? 'origin_seenby_nobody' : 'origin_seenby_noclients', $c),
                'nobody' => true];
        }
        if ($visible >= $total) {
            return ['text' => get_string('origin_seenby_all', $c), 'nobody' => false];
        }
        return ['text' => get_string('origin_seenby_some', $c, (object) ['visible' => $visible, 'total' => $total]),
            'nobody' => false];
    }

    /**
     * Number for a figure, or "—" when it is not known (the standard log is off).
     *
     * @param int|null $value Value
     * @return string
     */
    public static function figure(?int $value): string {
        return $value === null ? '—' : format_float($value, 0, true);
    }

    /**
     * The address of a site as the canvas shows it: without the scheme and the last slash, in lower case.
     *
     * @param string|null $url Address
     * @return string
     */
    public static function domain(?string $url): string {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        $url = preg_replace('~^[a-z][a-z0-9+.-]*://~i', '', $url);
        return \core_text::strtolower(rtrim($url, '/'));
    }

    /**
     * JSON for a data-* attribute, read by the AMD modules of the provider.
     *
     * @param mixed $data Data
     * @return string
     */
    public static function json($data): string {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
