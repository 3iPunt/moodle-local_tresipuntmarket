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

namespace local_tresipuntmarket\local\catalog;

/**
 * Tests of the catalogue persistent: encrypted secrets, settings and colours.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_tresipuntmarket\local\catalog\catalog
 */
final class catalog_test extends \advanced_testcase {
    /**
     * Secrets are stored encrypted, read back in clear and merged: an empty value keeps the stored one.
     *
     * @return void
     */
    public function test_secrets_are_encrypted_and_merged(): void {
        global $DB;
        $this->resetAfterTest();

        /** @var \local_tresipuntmarket_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');
        // Made up at runtime: no credential-looking literal in the repository.
        $apikey = 'k' . random_string(16);
        $token = 't' . random_string(16);
        $newkey = 'n' . random_string(16);
        $catalog = $generator->create_catalog(['secrets' => ['api_key' => $apikey, 'token' => $token]]);

        $stored = $DB->get_field(catalog::TABLE, 'secrets', ['id' => $catalog->get('id')]);
        $this->assertStringNotContainsString($apikey, $stored);
        $this->assertStringNotContainsString($token, $stored);
        $this->assertSame($stored, $catalog->get('secrets'), 'get() never returns the secrets in clear');

        // A fresh read from the database decrypts them.
        $catalog = new catalog($catalog->get('id'));
        $this->assertSame($apikey, $catalog->get_secret('api_key'));
        $this->assertTrue($catalog->has_secret('token'));
        $this->assertFalse($catalog->has_secret('missing'));
        $this->assertNull($catalog->get_secret('missing'));

        // Empty values keep the stored ones; a new value replaces only its own secret.
        $catalog->set('secrets', ['api_key' => '', 'token' => null]);
        $this->assertSame($apikey, $catalog->get_secret('api_key'));
        $catalog->set('secrets', ['api_key' => $newkey]);
        $catalog->update();

        $catalog = new catalog($catalog->get('id'));
        $this->assertSame($newkey, $catalog->get_secret('api_key'));
        $this->assertSame($token, $catalog->get_secret('token'));
        $this->assertEqualsCanonicalizing([$newkey, $token], $catalog->get_secret_values());
    }

    /**
     * Secrets that cannot be decrypted give a clear error, and new values repair them.
     *
     * @return void
     */
    public function test_unreadable_secrets(): void {
        global $DB;
        $this->resetAfterTest();

        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')
            ->create_catalog(['secrets' => ['api_key' => 'k' . random_string(16)]]);
        $DB->set_field(catalog::TABLE, 'secrets', 'sodium:bm90IHJlYWxseSBlbmNyeXB0ZWQ=', ['id' => $catalog->get('id')]);

        $catalog = new catalog($catalog->get('id'));
        $this->assertFalse($catalog->has_secret('api_key'));
        try {
            $catalog->get_secret('api_key');
            $this->fail('An unreadable secret must throw');
        } catch (\moodle_exception $e) {
            $this->assertSame('catalogsecretsunreadable', $e->errorcode);
        }

        $again = 'a' . random_string(16);
        $catalog->set('secrets', ['api_key' => $again]);
        $this->assertSame($again, $catalog->get_secret('api_key'));
    }

    /**
     * Settings are an array outside and JSON inside, with scalar values only.
     *
     * @return void
     */
    public function test_config_roundtrip(): void {
        global $DB;
        $this->resetAfterTest();

        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog([
            'config' => ['api_url' => 'https://catalogue.example.com/', 'timeout' => 10, 'nested' => ['x' => 1]],
        ]);

        $json = $DB->get_field(catalog::TABLE, 'config', ['id' => $catalog->get('id')]);
        $this->assertSame(['api_url' => 'https://catalogue.example.com/', 'timeout' => 10], json_decode($json, true));

        $catalog = new catalog($catalog->get('id'));
        $this->assertSame('https://catalogue.example.com/', $catalog->get('config')['api_url']);
        $this->assertSame(10, $catalog->get_config_value('timeout'));
        $this->assertSame('default', $catalog->get_config_value('missing', 'default'));
    }

    /**
     * The text on the primary colour is the one with more contrast, and the colour must be #rrggbb.
     *
     * @return void
     */
    public function test_colours(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket');

        $this->assertEqualsWithDelta(21.0, catalog::get_contrast_ratio('#ffffff', '#000000'), 0.01);

        $this->assertSame(catalog::TEXT_DARK, $generator->create_catalog(['primarycolor' => '#FFEE00'])->get_text_on_primary());
        $this->assertSame(catalog::TEXT_LIGHT, $generator->create_catalog(['primarycolor' => '#0f6cbf'])->get_text_on_primary());
        $this->assertSame('#ffee00', $generator->create_catalog(['primarycolor' => '#FFEE00'])->get_primary_color());

        $themecolour = $generator->create_catalog();
        $this->assertNull($themecolour->get_primary_color());
        $this->assertNull($themecolour->get_text_on_primary());

        $invalid = new catalog(0, (object)['provider' => 'phpunitfake', 'name' => 'Bad', 'primarycolor' => '#abc']);
        $this->assertFalse($invalid->is_valid());
        $this->assertArrayHasKey('primarycolor', $invalid->get_errors());
    }

    /**
     * Without an uploaded logo, the catalogue of a connector that is not installed still has one.
     *
     * @return void
     */
    public function test_logo_fallback(): void {
        $this->resetAfterTest();
        $catalog = $this->getDataGenerator()->get_plugin_generator('local_tresipuntmarket')->create_catalog();

        $this->assertFalse($catalog->has_custom_logo());
        $this->assertStringEndsWith('/local/tresipuntmarket/pix/icon.svg', $catalog->get_logo_url()->out(false));
    }
}
