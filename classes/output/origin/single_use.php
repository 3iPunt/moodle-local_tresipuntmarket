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

/**
 * Forms that can be sent once: "New client" and "Renew".
 *
 * The response of their POST draws the kit, so reloading it would send the form again and create another client or
 * renew the token again. Each form carries a random id kept in the session; the page checks it before acting and marks
 * it used when the action ends well, so a second send is refused (and a failed one can be retried). One id can serve
 * several subjects (the "Renew" of every client of a page): it is used per subject. Nothing of the token is kept.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class single_use {
    /** @var string Form of "New client". */
    public const NEW_CLIENT = 'newclient';

    /** @var string Forms of "Renew". */
    public const RENEW = 'renew';

    /** @var int Ids kept per form: the oldest go first, so the session does not grow. */
    public const MAX_IDS = 30;

    /** @var string Key in $SESSION. */
    private const SESSION_KEY = 'local_tresipuntmarket_singleuse';

    /**
     * A new id for a form.
     *
     * @param string $form NEW_CLIENT or RENEW
     * @return string 32 hexadecimal characters
     */
    public static function issue(string $form): string {
        global $SESSION;
        $id = bin2hex(random_bytes(16));
        $all = self::get_all();
        $ids = $all[$form] ?? [];
        $ids[$id] = [];
        $all[$form] = array_slice($ids, -self::MAX_IDS, null, true);
        $SESSION->{self::SESSION_KEY} = $all;
        return $id;
    }

    /**
     * Whether a form sent can still act on a subject: its id was issued in this session and was not used for it.
     *
     * @param string $form NEW_CLIENT or RENEW
     * @param string $id Id sent with the form
     * @param int $subject What it acts on (the client of "Renew"); 0 for none
     * @return bool
     */
    public static function is_pending(string $form, string $id, int $subject = 0): bool {
        $ids = self::get_all()[$form] ?? [];
        return $id !== '' && isset($ids[$id]) && !in_array($subject, $ids[$id], true);
    }

    /**
     * Mark a form used for a subject, once its action ended well.
     *
     * @param string $form NEW_CLIENT or RENEW
     * @param string $id Id sent with the form
     * @param int $subject What it acted on; 0 for none
     * @return void
     */
    public static function complete(string $form, string $id, int $subject = 0): void {
        global $SESSION;
        $all = self::get_all();
        if (!isset($all[$form][$id])) {
            return;
        }
        $all[$form][$id][] = $subject;
        $SESSION->{self::SESSION_KEY} = $all;
    }

    /**
     * Every id kept in the session.
     *
     * @return array[] Form => id => subjects already done
     */
    private static function get_all(): array {
        global $SESSION;
        $all = $SESSION->{self::SESSION_KEY} ?? [];
        return is_array($all) ? $all : [];
    }
}
