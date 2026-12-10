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

use context_system;
use core_customfield\field_controller;

/**
 * Tests of "Prepare this site" and "Review and repair the configuration".
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\origin\site_setup
 * @covers      \local_tresipuntmarket\local\origin\setup_step
 * @covers      \local_tresipuntmarket\local\origin\setup_options
 * @covers      \local_tresipuntmarket\local\origin\setup_result
 */
final class site_setup_test extends \advanced_testcase {
    /**
     * A site with nothing of the provider: web services, REST, LTI publishing and LTI authentication off.
     *
     * @return void
     */
    private function reset_site(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablewebservices', 0);
        set_config('webserviceprotocols', '');
        set_config('allowframembedding', 0);
        \core\plugininfo\enrol::enable_plugin('lti', 0);
        \core\plugininfo\auth::enable_plugin('lti', 0);
        unset_config(share::SETTING_ENABLED, share::COMPONENT);
        unset_config(share::SETTING_CATEGORY, share::COMPONENT);
    }

    /**
     * Status of each step of a result, keyed by step.
     *
     * @param setup_result $result Result
     * @return string[]
     */
    private static function statuses(setup_result $result): array {
        $statuses = [];
        foreach ($result->get_steps() as $step) {
            $statuses[$step->get_id()] = $step->get_status();
        }
        return $statuses;
    }

    /**
     * A site without anything: every needed step is missing, and it is not prepared.
     *
     * @return void
     */
    public function test_get_steps_reads_what_is_missing(): void {
        $this->reset_site();

        $steps = site_setup::get_steps();
        $this->assertSame(array_merge(site_setup::STEPS, site_setup::OPTIONAL_STEPS), array_map(
            static fn(setup_step $step) => $step->get_id(),
            $steps
        ));
        $byid = array_combine(array_map(static fn(setup_step $s) => $s->get_id(), $steps), $steps);
        foreach (['webservices', 'rest', 'enrollti', 'authlti', 'role', 'category', 'durationfield'] as $id) {
            $this->assertFalse($byid[$id]->is_ok(), $id);
            $this->assertNotEmpty($byid[$id]->get_label());
            $this->assertNotEmpty($byid[$id]->get_reason());
            $this->assertNotNull($byid[$id]->get_fix_url());
        }
        // The service comes with the plugin, enabled and open to any user with a token.
        $this->assertTrue($byid['service']->is_ok());
        $this->assertTrue($byid['webservices']->is_sitewide());
        $this->assertFalse($byid['role']->is_sitewide());
        $this->assertTrue($byid['frameembedding']->is_optional());
        $this->assertSame(setup_step::STATUS_PENDING, $byid['rest']->get_status());
        $this->assertFalse(site_setup::is_prepared());
        $this->assertNull(site_setup::get_prepared());
        $this->assertCount(7, site_setup::get_broken());
    }

    /**
     * Preparing twice: the first time everything is done, the second time everything was already there.
     *
     * @return void
     */
    public function test_run_twice(): void {
        global $CFG, $DB;
        $this->reset_site();
        $sink = $this->redirectEvents();

        $first = site_setup::run(new setup_options(0, 'Shared courses'));

        $this->assertTrue($first->is_first());
        $this->assertFalse($first->has_failures());
        $statuses = self::statuses($first);
        $this->assertSame(site_setup::STEPS, array_keys($statuses));
        $this->assertSame(setup_step::STATUS_ALREADY, $statuses['service']);
        // No client yet: nothing to put back in their access, and nothing left to decide.
        $this->assertSame(setup_step::STATUS_ALREADY, $statuses['clients']);
        $clients = array_values(array_filter($first->get_steps(), static fn(setup_step $s) => $s->get_id() === 'clients'))[0];
        $this->assertSame('', $clients->get_error());
        unset($statuses['service'], $statuses['clients']);
        $this->assertSame(array_fill_keys(array_keys($statuses), setup_step::STATUS_DONE), $statuses);

        $this->assertSame('1', (string)$CFG->enablewebservices);
        $this->assertContains('rest', explode(',', $CFG->webserviceprotocols));
        $this->assertTrue(enrol_is_enabled('lti'));
        $this->assertTrue(is_enabled_auth('lti'));
        $this->assertTrue(share::is_enabled());
        $category = share::get_category();
        $this->assertSame('Shared courses', $category->name);
        $role = site_setup::get_role();
        $this->assertSame(site_setup::ROLE_SHORTNAME, $role->shortname);
        $this->assertSame('', (string)$role->archetype);
        $this->assertSame([CONTEXT_SYSTEM], array_values(array_map('intval', get_role_contextlevels($role->id))));
        foreach (site_setup::ROLE_CAPABILITIES as $capability) {
            $this->assertTrue($DB->record_exists('role_capabilities', [
                'roleid' => $role->id,
                'capability' => $capability,
                'permission' => CAP_ALLOW,
                'contextid' => context_system::instance()->id,
            ]), $capability);
        }
        $fieldid = course_preparer::get_duration_field();
        $this->assertNotNull($fieldid);
        $this->assertSame('number', field_controller::create($fieldid)->get('type'));
        // The core settings are in the config changes report of Moodle. Its value is a text column: compared with
        // sql_compare_text(), as the database layer requires.
        $value = $DB->sql_compare_text('value') . ' = ' . $DB->sql_compare_text(':value');
        $this->assertTrue($DB->record_exists_select(
            'config_log',
            "name = :name AND {$value}",
            ['name' => 'enablewebservices', 'value' => '1']
        ));
        $this->assertTrue($DB->record_exists_select(
            'config_log',
            "name = :name AND plugin = :plugin AND {$value}",
            ['name' => share::SETTING_CATEGORY, 'plugin' => share::COMPONENT, 'value' => (string)$category->id]
        ));
        // Optional steps not chosen are left out.
        $this->assertEmpty($CFG->allowframembedding);
        $this->assertTrue(site_setup::is_prepared());
        $this->assertSame([], site_setup::get_broken());
        $prepared = site_setup::get_prepared();
        $this->assertSame((int)$category->id, (int)$prepared->options->categoryid);
        $this->assertFalse((bool)$prepared->options->frameembedding);
        // Who prepared it is in the event: the setting keeps no user.
        $this->assertSame(['time', 'options'], array_keys((array)$prepared));

        $second = site_setup::run(new setup_options((int)$category->id));

        $this->assertFalse($second->is_first());
        $this->assertSame(
            array_fill_keys(site_setup::STEPS, setup_step::STATUS_ALREADY),
            self::statuses($second)
        );
        $this->assertSame(
            [setup_step::STATUS_DONE => 0, setup_step::STATUS_ALREADY => 9, setup_step::STATUS_FAILED => 0],
            $second->get_counts()
        );

        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($e) => $e instanceof \local_tresipuntmarket\event\site_prepared ||
                $e instanceof \local_tresipuntmarket\event\site_repaired
        ));
        $this->assertCount(2, $events);
        $this->assertInstanceOf(\local_tresipuntmarket\event\site_prepared::class, $events[0]);
        $this->assertInstanceOf(\local_tresipuntmarket\event\site_repaired::class, $events[1]);
        $this->assertSame(setup_step::STATUS_DONE, $events[0]->other['steps']['role']);
        $this->assertSame(setup_step::STATUS_ALREADY, $events[1]->other['steps']['role']);
        $sink->close();
    }

    /**
     * A step that fails does not stop the others, and the site is not prepared.
     *
     * @return void
     */
    public function test_failed_step_does_not_stop_the_others(): void {
        $this->reset_site();

        // No category chosen and no name for a new one.
        $result = site_setup::run(new setup_options());

        $this->assertTrue($result->has_failures());
        $statuses = self::statuses($result);
        $this->assertSame(setup_step::STATUS_FAILED, $statuses['category']);
        $this->assertSame(setup_step::STATUS_DONE, $statuses['role']);
        $this->assertSame(setup_step::STATUS_DONE, $statuses['durationfield']);
        $failed = array_values(array_filter(
            $result->get_steps(),
            static fn(setup_step $s) => $s->get_status() === setup_step::STATUS_FAILED
        ))[0];
        $this->assertSame(get_string('origin_step_category_missing', share::COMPONENT), $failed->get_error());
        $this->assertFalse($failed->is_ok());
        $this->assertNotNull($failed->get_fix_url());
        $this->assertFalse(site_setup::is_prepared());
        $this->assertSame(['category'], array_map(static fn(setup_step $s) => $s->get_id(), site_setup::get_broken()));
    }

    /**
     * "Review and repair" sees what was switched off after preparing, and puts it back.
     *
     * @return void
     */
    public function test_repair_what_was_switched_off(): void {
        global $CFG;
        $this->reset_site();
        site_setup::run(new setup_options(0, 'Shared courses'));

        \core\plugininfo\webservice::enable_plugin('rest', 0);
        unassign_capability('webservice/rest:use', site_setup::get_role()->id, context_system::instance()->id);

        $this->assertFalse(site_setup::is_prepared());
        $broken = array_map(static fn(setup_step $s) => $s->get_id(), site_setup::get_broken());
        $this->assertSame(['rest', 'role'], $broken);

        $result = site_setup::run(new setup_options());

        $statuses = self::statuses($result);
        $this->assertSame(setup_step::STATUS_DONE, $statuses['rest']);
        $this->assertSame(setup_step::STATUS_DONE, $statuses['role']);
        $this->assertSame(setup_step::STATUS_ALREADY, $statuses['category']);
        $this->assertContains('rest', explode(',', $CFG->webserviceprotocols));
        $this->assertTrue(site_setup::is_prepared());
    }

    /**
     * The optional steps, only when chosen: frame embedding, and the visible courses of the category published.
     *
     * @return void
     */
    public function test_optional_steps(): void {
        global $CFG;
        $this->reset_site();
        $category = $this->getDataGenerator()->create_category(['name' => 'Offer']);
        $sub = $this->getDataGenerator()->create_category(['name' => 'Sub', 'parent' => $category->id]);
        $visible = $this->getDataGenerator()->create_course(['category' => $sub->id]);
        $hidden = $this->getDataGenerator()->create_course(['category' => $category->id, 'visible' => 0]);
        $outside = $this->getDataGenerator()->create_course();

        $result = site_setup::run(new setup_options((int)$category->id, '', true, true));

        $statuses = self::statuses($result);
        $this->assertSame(setup_step::STATUS_DONE, $statuses['frameembedding']);
        $this->assertSame(setup_step::STATUS_DONE, $statuses['publishcourses']);
        $this->assertSame('1', (string)$CFG->allowframembedding);
        $instances = course_readiness::get_instances([$visible->id, $hidden->id, $outside->id]);
        $this->assertSame([(int)$visible->id], array_keys($instances));
        $this->assertSame(ENROL_INSTANCE_ENABLED, $instances[$visible->id]->status);
        $this->assertNotEmpty($instances[$visible->id]->uuid);

        $again = site_setup::run(new setup_options((int)$category->id, '', true, true));
        $this->assertSame(setup_step::STATUS_ALREADY, self::statuses($again)['publishcourses']);
    }

    /**
     * The result and its steps, for the templates.
     *
     * @return void
     */
    public function test_export_for_template(): void {
        global $PAGE;
        $this->reset_site();

        $result = site_setup::run(new setup_options());
        $data = $result->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data['hasfailures']);
        $this->assertTrue($data['first']);
        $this->assertCount(9, $data['steps']);
        $category = array_values(array_filter($data['steps'], static fn($s) => $s['id'] === 'category'))[0];
        $this->assertTrue($category['failed']);
        $this->assertSame(get_string('origin_step_category', share::COMPONENT), $category['label']);
        $this->assertNotEmpty($category['fixurl']);
    }

    /**
     * The identity of the provider: only a valid colour is returned.
     *
     * @return void
     */
    public function test_get_identity(): void {
        $this->resetAfterTest();
        $this->assertSame(['name' => '', 'description' => '', 'color' => ''], (array)site_setup::get_identity());

        set_config(site_setup::SETTING_NAME, ' Campus ', share::COMPONENT);
        set_config(site_setup::SETTING_DESCRIPTION, 'Courses', share::COMPONENT);
        set_config(site_setup::SETTING_COLOR, '#1A2B3C', share::COMPONENT);
        $expected = ['name' => 'Campus', 'description' => 'Courses', 'color' => '#1a2b3c'];
        $this->assertSame($expected, (array)site_setup::get_identity());

        set_config(site_setup::SETTING_COLOR, 'red', share::COMPONENT);
        $this->assertSame('', site_setup::get_identity()->color);
    }
}
