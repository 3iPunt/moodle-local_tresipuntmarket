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

namespace tresipuntmarket_moodle\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\contextlist;
use core_privacy\manager;

/**
 * Tests of the privacy provider of the Moodle connector.
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \tresipuntmarket_moodle\privacy\provider
 */
final class provider_test extends \advanced_testcase {
    /**
     * The privacy registry counts the connector as compliant, and it declares the remote site it calls.
     *
     * @return void
     */
    public function test_compliant_and_declares_the_remote_site(): void {
        $this->assertTrue((new manager())->component_is_compliant('tresipuntmarket_moodle'));

        $items = provider::get_metadata(new collection('tresipuntmarket_moodle'))->get_collection();
        $this->assertCount(1, $items);
        $this->assertSame('moodle_remote', reset($items)->get_name());
    }

    /**
     * Nothing is stored for any user.
     *
     * @return void
     */
    public function test_no_user_data(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->assertInstanceOf(contextlist::class, provider::get_contexts_for_userid((int)$user->id));
        $this->assertCount(0, provider::get_contexts_for_userid((int)$user->id));
    }
}
