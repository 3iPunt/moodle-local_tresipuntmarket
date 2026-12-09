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

namespace local_tresipuntmarket\task;

use core\clock;
use core\di;
use core\message\message;
use core_user;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use moodle_url;

/**
 * Catalogue provider: warn before the token of a client site expires, once per token.
 *
 * The warning goes "origin_expirywarn" days before (30 by default; 0 turns it off) to the users of
 * "origin_expirynotify". Renewing the token gives a new one, which will be warned about again.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_client_expiry extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_notify_client_expiry', 'local_tresipuntmarket');
    }

    /**
     * Send the warnings that are due.
     *
     * @return void
     */
    public function execute() {
        $days = client_manager::get_expiry_warn_days();
        if (!$days) {
            mtrace('The expiry warning of the client sites is off.');
            return;
        }
        $clients = array_filter(
            client_manager::get_expiring($days),
            static fn(client $client) => !(int)$client->get('timeexpirynotified')
        );
        if (!$clients) {
            return;
        }
        $recipients = client_manager::get_expiry_recipients();
        $now = di::get(clock::class)->time();
        foreach ($clients as $client) {
            foreach ($recipients as $recipient) {
                self::send($client, $recipient);
            }
            // Once per token, even without anyone to warn: renewing it resets this.
            $client->set('timeexpirynotified', $now);
            $client->update();
            mtrace('Expiry warning of client site ' . $client->get('id') . ' sent to ' . count($recipients) . ' users.');
        }
    }

    /**
     * Send the warning about a client to a user, in the language of the user.
     *
     * @param client $client The client
     * @param \stdClass $recipient The user
     * @return void
     */
    private static function send(client $client, \stdClass $recipient): void {
        $component = 'local_tresipuntmarket';
        $url = new moodle_url('/local/tresipuntmarket/panel/origin_client.php', ['id' => $client->get('id')]);
        $lang = clean_param((string)($recipient->lang ?? ''), PARAM_LANG) ?: null;
        $format = get_string('strftimedate', 'langconfig');
        $a = (object)[
            // The message is plain text (FORMAT_PLAIN): the formatted name would show "A &amp; B" for "A & B".
            'name' => $client->get_plain_name(),
            'date' => userdate((int)$client->get('timeexpires'), $format, $recipient->timezone ?? 99),
            'url' => $url->out(false),
        ];
        $message = new message();
        $message->component = $component;
        $message->name = 'clientexpiry';
        $message->userfrom = core_user::get_noreply_user();
        $message->userto = $recipient;
        $message->subject = (string)new \lang_string('origin_expirymessage_subject', $component, $a, $lang);
        $message->fullmessage = (string)new \lang_string('origin_expirymessage_body', $component, $a, $lang);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = (string)new \lang_string('origin_expirymessage_small', $component, $a->name, $lang);
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $a->name;
        message_send($message);
    }
}
