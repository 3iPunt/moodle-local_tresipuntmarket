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

use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\local\origin\share;

/**
 * Tests of the warning before the access of a client site expires.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\task\notify_client_expiry
 */
final class notify_client_expiry_test extends \advanced_testcase {
    /** @var int A fixed time. */
    private const NOW = 1780308000;

    /**
     * Run the task, without its output.
     *
     * @return void
     */
    private function run_task(): void {
        ob_start();
        (new notify_client_expiry())->execute();
        ob_end_clean();
    }

    /**
     * Once per token, to the administrators, about the active clients whose token expires within the days set.
     *
     * @return void
     */
    public function test_warns_once(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->mock_clock_with_frozen(self::NOW);
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $soon = $generator->create_client(['name' => 'Soon & Co', 'timeexpires' => self::NOW + 10 * DAYSECS]);
        $generator->create_client(['name' => 'Later', 'timeexpires' => self::NOW + 60 * DAYSECS]);
        $generator->create_client(['name' => 'Never']);
        $generator->create_client([
            'name' => 'Suspended',
            'status' => client::STATUS_SUSPENDED,
            'timeexpires' => self::NOW + 10 * DAYSECS,
        ]);
        $sink = $this->redirectMessages();

        $this->run_task();

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame((int)get_admin()->id, (int)$messages[0]->useridto);
        $this->assertSame('local_tresipuntmarket', $messages[0]->component);
        $this->assertSame('clientexpiry', $messages[0]->eventtype);
        // Plain text message: the name as written, not HTML-escaped.
        $this->assertStringContainsString('Soon & Co', $messages[0]->subject);
        $this->assertStringNotContainsString('&amp;', $messages[0]->subject . $messages[0]->fullmessage);
        $url = '/local/tresipuntmarket/panel/origin_client.php?id=' . $soon->get('id');
        $this->assertStringContainsString($url, $messages[0]->fullmessage);
        $sink->clear();

        $this->run_task();
        $this->assertCount(0, $sink->get_messages());
        $this->assertSame(self::NOW, (int)client_manager::get((int)$soon->get('id'))->get('timeexpirynotified'));

        // Renewing gives a new token, which is warned about again when it is close.
        $this->setAdminUser();
        $soon = client_manager::get((int)$soon->get('id'));
        client_manager::renew($soon, 0);
        $this->assertSame(0, (int)$soon->get('timeexpirynotified'));
        $sink->close();
    }

    /**
     * With 0 days the warning is off.
     *
     * @return void
     */
    public function test_off(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->mock_clock_with_frozen(self::NOW);
        set_config(client_manager::SETTING_EXPIRYWARN, 0, share::COMPONENT);
        $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_client([
            'timeexpires' => self::NOW + DAYSECS,
        ]);
        $sink = $this->redirectMessages();

        $this->run_task();

        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }
}
