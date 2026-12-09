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

namespace local_tresipuntmarket\local\origin;

/**
 * Tests of a client site: its state, the same in PHP and in SQL.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\client
 */
final class client_test extends \advanced_testcase {
    /** @var int A fixed time. */
    private const NOW = 1780308000;

    /**
     * Each state, in the order of get_state(): revoked, suspended, expired, pending and active.
     *
     * @return void
     */
    public function test_states(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::NOW);
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $past = self::NOW - 1;
        $clients = [
            client::STATE_REVOKED => $generator->create_client(['status' => client::STATUS_REVOKED, 'timeexpires' => $past]),
            client::STATE_SUSPENDED => $generator->create_client(['status' => client::STATUS_SUSPENDED, 'timeexpires' => $past]),
            client::STATE_EXPIRED => $generator->create_client(['timeexpires' => $past, 'registration' => 'draft']),
            client::STATE_PENDING => $generator->create_client(['registration' => 'draft']),
            client::STATE_ACTIVE => $generator->create_client(['timeexpires' => self::NOW + DAYSECS]),
            'missing' => $generator->create_client(['registration' => 'none']),
        ];

        [$statesql, $stateparams] = client::get_state_sql('cl', 'reg');
        [$activesql, $activeparams] = client::get_active_sql('cl', 'reg');
        $records = $DB->get_records_sql(
            "SELECT cl.id, {$statesql} AS state, CASE WHEN {$activesql} THEN 1 ELSE 0 END AS active
               FROM {" . client::TABLE . "} cl
          LEFT JOIN {" . lti_registration::TABLE . "} reg ON reg.id = cl.ltiregistrationid",
            $stateparams + $activeparams
        );

        foreach ($clients as $expected => $client) {
            $expected = $expected === 'missing' ? client::STATE_PENDING : $expected;
            $id = (int)$client->get('id');
            $this->assertSame($expected, $client->get_state(), $expected);
            $this->assertSame($expected, $records[$id]->state, "SQL: {$expected}");
            $this->assertSame($expected === client::STATE_ACTIVE, $client->is_active());
            $this->assertSame($expected === client::STATE_ACTIVE ? 1 : 0, (int)$records[$id]->active);
        }
        $this->assertNull($clients['missing']->get_registration_url());
        $this->assertNotNull($clients[client::STATE_PENDING]->get_registration_url());
        $this->assertNull($clients[client::STATE_ACTIVE]->get_registration_url());
    }

    /**
     * The name, formatted; the columns are read with get().
     *
     * @return void
     */
    public function test_name_and_validation(): void {
        $this->resetAfterTest();
        $client = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_client([
            'name' => 'Campus & Norte',
        ]);
        $this->assertSame('Campus &amp; Norte', $client->get_formatted_name());
        $this->assertSame('Campus & Norte', $client->get_plain_name());
        $this->assertSame('Campus & Norte', $client->get('name'));

        $client->set('name', ' ');
        $this->assertFalse($client->is_valid());
        $client->set('name', 'Campus');
        $client->set('expirymonths', 5);
        $this->assertFalse($client->is_valid());
    }
}
