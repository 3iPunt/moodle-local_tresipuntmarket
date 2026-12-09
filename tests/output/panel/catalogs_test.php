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

namespace local_tresipuntmarket\output\panel;

use core\check\result;
use local_tresipuntmarket\check\general\share;
use local_tresipuntmarket\check\manager;

/**
 * Tests of the Catalogues tab with the guide (Panel-Guia) and of the Health check of "Share my courses".
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\output\panel\catalogs
 * @covers      \local_tresipuntmarket\output\panel\guide
 * @covers      \local_tresipuntmarket\check\general\share
 */
final class catalogs_test extends \advanced_testcase {
    /**
     * Access of the site administrator.
     *
     * @return access
     */
    private function site_access(): access {
        $access = new access();
        $access->mode = access::MODE_SITE;
        $access->context = \context_system::instance();
        return $access;
    }

    /**
     * With no catalogue, the site administrator sees the guide instead of the empty list, and no "How does it work?".
     *
     * @return void
     */
    public function test_guide_instead_of_an_empty_list(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'catalogs']));
        $output = $PAGE->get_renderer('local_tresipuntmarket');

        $tab = new catalogs($this->site_access());
        $data = $tab->export_for_template($output);
        $this->assertTrue($data['showguide']);
        $this->assertFalse($data['hashelp']);
        $this->assertFalse($data['nocatalogs']);
        $this->assertCount(4, $data['guide']['bringsteps']);
        $this->assertCount(4, $data['guide']['sharesteps']);

        $html = $output->render($tab);
        $this->assertStringContainsString('data-region="tpm-guide"', $html);
        $this->assertStringContainsString('<ol class="tpm-guide-steps"', $html);
        $this->assertStringContainsString(get_string('panel_guide_flow_title', 'local_tresipuntmarket'), $html);
        // Sharing is the catalogue provider: the guide opens its Summary.
        $this->assertStringContainsString('/local/tresipuntmarket/panel/origin.php', $html);
        $this->assertStringNotContainsString('data-action="tpm-guide-open"', $html);
        $this->assertStringNotContainsString('<template', $html);
        $this->assertStringNotContainsString('tpm-panel-empty', $html);
    }

    /**
     * With catalogues, the list stays and the guide waits in a template for the modal.
     *
     * @return void
     */
    public function test_how_does_it_work_with_catalogues(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/local/tresipuntmarket/panel/index.php', ['tab' => 'catalogs']));
        $output = $PAGE->get_renderer('local_tresipuntmarket');
        /** @var \local_tresipuntmarket_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $generator->create_catalog(['enabled' => 0]);

        $tab = new catalogs($this->site_access());
        $data = $tab->export_for_template($output);
        $this->assertFalse($data['showguide']);
        $this->assertTrue($data['hashelp']);

        $html = $output->render($tab);
        $this->assertStringContainsString('data-action="tpm-guide-open"', $html);
        $this->assertStringContainsString('<template data-region="tpm-guide-template">', $html);
        $this->assertStringContainsString('data-region="tpm-catalog-row"', $html);
    }

    /**
     * Without the permission of the site administration, the guide does not offer the Settings tab.
     *
     * @return void
     */
    public function test_share_button_needs_the_settings(): void {
        global $PAGE;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $data = (new guide())->export_for_template($PAGE->get_renderer('local_tresipuntmarket'));
        $this->assertFalse($data['canshare']);
    }

    /**
     * The check of "Share my courses" is no longer in the Health of "Your catalogues" (the provider has its own), and
     * still says what is missing, the first thing first.
     *
     * @return void
     */
    public function test_share_check(): void {
        $this->resetAfterTest();
        $isshare = fn($check) => $check instanceof share;

        set_config('share_enabled', 0, 'local_tresipuntmarket');
        $this->assertEmpty(array_filter(manager::get_general_checks(false), $isshare));

        set_config('share_enabled', 1, 'local_tresipuntmarket');
        set_config('share_category', 0, 'local_tresipuntmarket');
        set_config('enablewebservices', 0);
        $this->assertEmpty(array_filter(manager::get_general_checks(false), $isshare));

        $check = new share();
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
        $this->assertStringContainsString('section=optionalsubsystems', $check->get_action_link()->url->out(false));
        $help = $check->get_help();
        $this->assertStringContainsString(get_string('check_share_category', 'local_tresipuntmarket'), $help);
        $this->assertStringContainsString(guide::SHARE_ANCHOR, $help);

        // With the category chosen but nothing published in it, the check sends to the category.
        $category = $this->getDataGenerator()->create_category();
        $this->getDataGenerator()->create_course(['category' => $category->id]);
        set_config('share_category', $category->id, 'local_tresipuntmarket');
        $check = new share();
        $this->assertSame(0, share::count_published_courses($category));
        $this->assertStringContainsString(
            '/course/management.php?categoryid=' . $category->id,
            $check->get_help()
        );
        $this->assertStringNotContainsString(get_string('check_share_category', 'local_tresipuntmarket'), $check->get_help());
    }
}
