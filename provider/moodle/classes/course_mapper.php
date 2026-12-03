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

namespace tresipuntmarket_moodle;

use local_tresipuntmarket\content;

/**
 * Courses of a remote Moodle site as contents of the catalogue.
 *
 * The id of a content is the UUID of the published course: enrol_lti launches it with the custom parameter
 * "id=<uuid>". It is the same in both modes, so changing the mode of a catalogue keeps the usage of its courses.
 *
 * Nothing that reaches the page carries the token: images and summaries point to pluginfile.php of the remote
 * site, which serves course images without login unless the site forces it.
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_mapper {
    /** @var string UUID v4 as enrol_lti creates them. */
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** @var string Short name of the optional course custom field with the duration, in minutes. */
    public const DURATION_FIELD = 'tmarket_duration';

    /**
     * Whether a value is a UUID enrol_lti can launch.
     *
     * @param string $value Value
     * @return bool
     */
    public static function is_uuid(string $value): bool {
        return preg_match(self::UUID_PATTERN, $value) === 1;
    }

    /**
     * Content from a course of the origin services of Tresipunt Market (local_tresipuntmarket_origin_*).
     *
     * @param array $course Course as the origin services return it
     * @param string $baseurl URL of the remote site
     * @return content|null Null if it has no valid UUID
     */
    public static function from_origin(array $course, string $baseurl): ?content {
        $uuid = trim((string)($course['uuid'] ?? ''));
        if (!self::is_uuid($uuid)) {
            return null;
        }
        $duration = (int)($course['duration'] ?? 0);
        return self::build($uuid, [
            'courseid' => (int)($course['courseid'] ?? 0),
            'name' => (string)($course['name'] ?? ''),
            'shortname' => (string)($course['shortname'] ?? ''),
            'summary' => (string)($course['summary'] ?? ''),
            'image' => (string)($course['imageurl'] ?? ''),
            'lang' => (string)($course['lang'] ?? ''),
            'categoryid' => (int)($course['categoryid'] ?? 0),
            'categoryname' => (string)($course['categoryname'] ?? ''),
            'duration' => $duration > 0 ? $duration : null,
            'activities' => (int)($course['activities'] ?? 0),
        ], $baseurl);
    }

    /**
     * Value of a custom field of a course of the core web services (the UUID, the duration).
     *
     * @param array $course Course as core_course_get_courses_by_field returns it
     * @param string $field Short name of the custom field
     * @return string The value, trimmed; empty if the course has none
     */
    public static function get_custom_field(array $course, string $field): string {
        foreach ((array)($course['customfields'] ?? []) as $customfield) {
            if ((string)($customfield['shortname'] ?? '') === $field) {
                return trim((string)($customfield['valueraw'] ?? $customfield['value'] ?? ''));
            }
        }
        return '';
    }

    /**
     * Content from a course of the core web services, if its custom field holds a UUID.
     *
     * @param array $course Course as core_course_get_courses_by_field returns it
     * @param string $field Short name of the custom field with the UUID
     * @param string $baseurl URL of the remote site
     * @return content|null Null if the field is empty or not a UUID
     */
    public static function from_core(array $course, string $field, string $baseurl): ?content {
        $uuid = self::get_custom_field($course, $field);
        if (!self::is_uuid($uuid)) {
            return null;
        }

        $image = '';
        foreach ((array)($course['overviewfiles'] ?? []) as $file) {
            if (strpos((string)($file['mimetype'] ?? ''), 'image/') === 0 && !empty($file['fileurl'])) {
                $image = (string)$file['fileurl'];
                break;
            }
        }
        if ($image === '' && preg_match('#^https?://#i', (string)($course['courseimage'] ?? ''))) {
            $image = (string)$course['courseimage'];
        }

        $minutes = self::get_custom_field($course, self::DURATION_FIELD);
        return self::build($uuid, [
            'courseid' => (int)($course['id'] ?? 0),
            'name' => (string)($course['fullname'] ?? $course['displayname'] ?? ''),
            'shortname' => (string)($course['shortname'] ?? ''),
            'summary' => (string)($course['summary'] ?? ''),
            'image' => $image,
            'lang' => (string)($course['lang'] ?? ''),
            'categoryid' => (int)($course['categoryid'] ?? 0),
            'categoryname' => (string)($course['categoryname'] ?? ''),
            'duration' => is_numeric($minutes) && (float)$minutes > 0 ? (int)round((float)$minutes * 60) : null,
            'activities' => 0,
        ], $baseurl);
    }

    /**
     * Build the content.
     *
     * @param string $uuid UUID of the published course
     * @param array $data courseid, name, shortname, summary, image, lang, categoryid, categoryname, duration and
     *                    activities
     * @param string $baseurl URL of the remote site
     * @return content|null Null without a name
     */
    private static function build(string $uuid, array $data, string $baseurl): ?content {
        $name = self::plain($data['name']);
        if ($name === '') {
            return null;
        }
        $lang = clean_param(str_replace('-', '_', trim($data['lang'])), PARAM_SAFEDIR);
        $categoryid = $data['categoryid'] > 0 ? (string)$data['categoryid'] : '';

        return new content(
            $uuid,
            $name,
            // What enrol_lti needs to launch it (moodle::get_lti_custom_parameters()).
            ['custom' => ['id' => $uuid]],
            self::public_urls(clean_text($data['summary'], FORMAT_HTML), $baseurl),
            self::public_urls($data['image'], $baseurl),
            $lang !== '' ? $lang : null,
            $data['duration'],
            $categoryid !== '' ? self::plain($data['categoryname']) : null,
            $categoryid !== '' ? $categoryid : null,
            [
                'uuid' => $uuid,
                'courseid' => $data['courseid'],
                // The core mode searches it here (moodle::core_match()).
                'shortname' => self::plain($data['shortname']),
                'activities' => $data['activities'],
                'url' => $data['courseid'] > 0 ? $baseurl . '/course/view.php?id=' . $data['courseid'] : '',
            ]
        );
    }

    /**
     * Text without tags or entities, as the catalogue shows names.
     *
     * @param string $text Formatted text
     * @return string
     */
    private static function plain(string $text): string {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(clean_param($text, PARAM_TEXT));
    }

    /**
     * Files of the remote site as pluginfile.php URLs: the web service ones need the token, which the page must not
     * get. Course images and summary files are served without login unless the remote site forces it.
     *
     * @param string $text Text or URL
     * @param string $baseurl URL of the remote site
     * @return string
     */
    private static function public_urls(string $text, string $baseurl): string {
        if ($baseurl === '') {
            return $text;
        }
        return str_replace($baseurl . '/webservice/pluginfile.php/', $baseurl . '/pluginfile.php/', $text);
    }
}
