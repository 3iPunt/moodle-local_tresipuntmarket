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

use context_system;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\local\origin\site_setup;
use local_tresipuntmarket\local\origin\setup_options;
use local_tresipuntmarket\local\origin\summary;

/**
 * Tests of the names of clients and courses as the pages of the provider hand them to the templates and to the
 * JavaScript that puts them in the titles of core/modal.
 *
 * A name typed with entities ("&lt;b&gt;x&lt;/b&gt;", "&lt;img src=x onerror=…&gt;") must never come out as markup: the
 * names are formatted but not decoded, so the entities stay and the templates escape them again.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\output\origin\page
 * @covers      \local_tresipuntmarket\local\origin\share
 * @covers      \local_tresipuntmarket\local\origin\client
 */
final class plain_names_test extends \advanced_testcase {
    /** @var string A name typed with entities that would be a tag once decoded. */
    private const ENTITIES = '&lt;b&gt;x&lt;/b&gt;';

    /** @var string The same, as an image with a handler. */
    private const IMAGE = '&lt;img src=x onerror=alert(1)&gt;';

    /**
     * Names are formatted but not decoded: the entities stay, tags go, and "&", "<" and ">" in plain names stay.
     *
     * @return void
     */
    public function test_plain(): void {
        $this->resetAfterTest();
        $this->assertSame(self::ENTITIES, page::plain(self::ENTITIES));
        $this->assertSame(self::IMAGE, page::plain(self::IMAGE));
        $this->assertSame('x', page::plain('<b>x</b>'));
        $this->assertSame('A & B', page::plain('A & B'));
        $this->assertSame('Excel > Advanced', page::plain('Excel > Advanced'));
        $this->assertSame('Level < 2', page::plain(' Level < 2 '));
        $this->assertSame(page::plain('A & B'), share::format_plain('A & B', context_system::instance()));
    }

    /**
     * A client and a course named with entities: the record, the confirmation that origin_confirm opens in a modal,
     * the list of courses and the Summary give them escaped, and the HTML has no tag of theirs.
     *
     * @return void
     */
    public function test_names_come_out_escaped(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        site_setup::run(new setup_options(0, 'Shared courses'));
        /** @var \local_tresipuntmarket_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        $client = $generator->create_client(['name' => self::ENTITIES, 'registration' => 'draft']);
        $course = $generator->create_published_course(['category' => share::get_category()->id, 'fullname' => self::IMAGE]);

        $name = $client->get_plain_name();
        $this->assertSame(self::ENTITIES, $name);

        // The context that origin_confirm reads from data-confirm and puts as the title of a core/modal.
        $confirm = new confirm(['type' => 'revoke', 'clientid' => (int)$client->get('id'), 'clientname' => $name]);
        $context = json_decode($confirm->get_json(), true);
        $this->assertStringContainsString('«' . self::ENTITIES . '»', $context['title']);
        $this->assertStringNotContainsString('<b>', $context['title']);
        $html = $PAGE->get_renderer('local_tresipuntmarket')->render($confirm);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&amp;lt;b&amp;gt;x&amp;lt;/b&amp;gt;', $html);

        // The rows of Offered courses, whose name origin_courses puts in the title of "Prepare".
        $item = page::get_course_items([(int)$course->id => $course], [])[(int)$course->id];
        $this->assertSame(self::IMAGE, $item['fullname']);
        $tree = page::get_offer_tree();
        $this->assertSame(self::IMAGE, $tree['courses'][0]['name']);

        // The warnings of the Summary.
        $pending = array_column(summary::get_attention(), null, 'type')[summary::ATTENTION_PENDING];
        $this->assertSame(self::ENTITIES, $pending['items'][0]['name']);
        $this->assertStringNotContainsString('<img', json_encode([$item, $tree, $pending], JSON_UNESCAPED_SLASHES));
    }
}
