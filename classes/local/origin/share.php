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

use context;
use moodle_exception;
use stdClass;

/**
 * "Share my courses": this site acts as a catalogue (origin) for other sites with Tresipunt Market.
 *
 * - The settings local_tresipuntmarket/share_enabled (off by default) and local_tresipuntmarket/share_category (the
 *   category whose visible courses, and those of its subcategories, are shared) turn it on.
 * - Each client site calls the external service "Tresipunt Market" with its own token, of a user with
 *   local/tresipuntmarket:consume, so the access of one client can be removed without touching the others.
 * - Only courses published as LTI 1.3 tools with the LTI enrolment are shared (published_courses): the client
 *   launches them with the custom parameter "id=<uuid>".
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class share {
    /** @var string Component of the settings and strings. */
    public const COMPONENT = 'local_tresipuntmarket';

    /** @var string Setting: whether this site shares its courses. */
    public const SETTING_ENABLED = 'share_enabled';

    /** @var string Setting: id of the category shared, with its subcategories. */
    public const SETTING_CATEGORY = 'share_category';

    /** @var string Permission of the user of the token of each client site. */
    public const CAPABILITY = 'local/tresipuntmarket:consume';

    /** @var string Name of the external service of the client sites (db/services.php). */
    public const SERVICE_NAME = 'Tresipunt Market';

    /** @var string Short name of that external service (db/services.php). */
    public const SERVICE_SHORTNAME = 'local_tresipuntmarket';

    /** @var int First version with the tables of the catalogue provider (its step in db/upgrade.php). */
    public const ORIGIN_VERSION = 2026120401;

    /**
     * Whether the upgrade that installs the catalogue provider has run, so its tables exist.
     *
     * Between deploying the code and running the upgrade they do not, and what runs on every request (the LTI gate,
     * the navigation, the services) must go on as before. It reads the version of the plugin, which Moodle keeps in its
     * cache of the settings: no query about the structure of the database on each request.
     *
     * @return bool
     */
    public static function is_origin_installed(): bool {
        return (int)get_config(self::COMPONENT, 'version') >= self::ORIGIN_VERSION;
    }

    /**
     * A name as plain text for whatever escapes it (a template, s()): formatted (filters, tags stripped) but not
     * escaped, and without decoding the entities typed in it. "&lt;b&gt;" stays as typed, so it never turns into
     * markup, not even where JavaScript takes the text as HTML; "A & B" and "Excel > Advanced" stay as they are.
     *
     * @param string $text Text as stored, not formatted
     * @param context $context Context of the filters
     * @return string
     */
    public static function format_plain(string $text, context $context): string {
        return trim(strip_tags(format_string($text, true, ['context' => $context, 'escape' => false])));
    }

    /**
     * Whether "Share my courses" is on.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return !empty(get_config(self::COMPONENT, self::SETTING_ENABLED));
    }

    /**
     * Category shared, if it is set and still exists.
     *
     * @return stdClass|null id, name and path of the category
     */
    public static function get_category(): ?stdClass {
        global $DB;

        $id = (int)get_config(self::COMPONENT, self::SETTING_CATEGORY);
        if ($id <= 0) {
            return null;
        }
        return $DB->get_record('course_categories', ['id' => $id], 'id, name, path') ?: null;
    }

    /**
     * Whether LTI launches can reach this site: the LTI enrolment and the LTI authentication are both enabled.
     *
     * @return bool
     */
    public static function is_lti_available(): bool {
        return enrol_is_enabled('lti') && is_enabled_auth('lti');
    }

    /**
     * Check that the user can read the shared courses, and that this site shares them.
     *
     * The caller validates the context first (external_api::validate_context()).
     *
     * @param context $context System context
     * @return stdClass The shared category
     * @throws moodle_exception origin_notsharing, origin_nocategory or origin_ltidisabled, so the client site can
     *                          tell its administrator what to fix
     */
    public static function require_access(context $context): stdClass {
        require_capability(self::CAPABILITY, $context);
        if (!self::is_enabled()) {
            throw new moodle_exception('origin_notsharing', self::COMPONENT);
        }
        $category = self::get_category();
        if (!$category) {
            throw new moodle_exception('origin_nocategory', self::COMPONENT);
        }
        if (!self::is_lti_available()) {
            throw new moodle_exception('origin_ltidisabled', self::COMPONENT);
        }
        return $category;
    }
}
