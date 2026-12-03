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

namespace local_tresipuntmarket;

use coding_exception;
use core\exception\moodle_exception;
use dml_exception;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\local\content_id;
use local_tresipuntmarket\local\durations;
use moodle_url;
use stdClass;

/**
 * Content class.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content {
    /** @var string */
    protected string $id;
    /** @var string */
    protected string $name;
    /** @var string|null */
    protected ?string $description;
    /** @var string|null */
    protected ?string $image;
    /** @var string|null */
    protected ?string $language;
    /** @var int|null */
    protected ?int $duration;
    /** @var string|null */
    protected ?string $category;
    /** @var string|null */
    protected ?string $categoryid;
    /** @var array */
    protected array $lti;
    /** @var array */
    protected array $raw;
    /** @var string[]|null */
    protected ?array $tags = null;

    /**
     * Constructor.
     *
     * @param string $id
     * @param string $name
     * @param array $lti
     * @param string|null $description
     * @param string|null $image
     * @param string|null $language
     * @param int|null $duration
     * @param string|null $category
     * @param string|null $categoryid
     * @param array $raw
     * @param array $tags
     */
    public function __construct(
        string $id,
        string $name,
        array $lti,
        ?string $description = null,
        ?string $image = null,
        ?string $language = null,
        ?int $duration = null,
        ?string $category = null,
        ?string $categoryid = null,
        array $raw = [],
        array $tags = []
    ) {
        $this->id = $id;
        $this->name = $name;
        $this->description = $description;
        $this->image = $image;
        $this->language = $language;
        $this->category = $category;
        $this->categoryid = $categoryid;
        $this->lti = $lti;
        $this->raw = $raw;
        $this->duration = $duration;
        $this->tags = $tags;
    }

    /**
     * Get id.
     *
     * @return string
     */
    public function get_id(): string {
        return $this->id;
    }

    /**
     * Get name.
     *
     * @return string
     */
    public function get_name(): string {
        return $this->name;
    }

    /**
     * Get description.
     *
     * @return string
     */
    public function get_description(): ?string {
        return $this->description;
    }

    /**
     * Get image.
     *
     * @return string
     */
    public function get_image(): ?string {
        return $this->image;
    }

    /**
     * Get language.
     *
     * @return string
     */
    public function get_language(): ?string {
        return $this->language;
    }

    /**
     * Get duration in seconds.
     *
     * @return int|null Duration in seconds, or null if unknown.
     */
    public function get_duration_seconds(): ?int {
        if ($this->duration === null || $this->duration <= 0) {
            return null;
        }
        return $this->duration;
    }

    /**
     * Get duration formatted for display, as the duration filter writes it ("1 h 20 min").
     *
     * @return string Empty if unknown
     */
    public function get_duration(): string {
        $seconds = $this->get_duration_seconds();
        if ($seconds === null) {
            return '';
        }
        return durations::format($seconds);
    }

    /**
     * Get category.
     *
     * @return string
     */
    public function get_category(): ?string {
        return $this->category;
    }

    /**
     * Get category ID.
     *
     * @return string
     */
    public function get_category_id(): ?string {
        return $this->categoryid;
    }

    /**
     * Get LTI data.
     *
     * @return array
     */
    public function get_lti(): array {
        return $this->lti;
    }

    /**
     *  Get raw data.
     *
     * @return array
     */
    public function get_raw(): array {
        return $this->raw;
    }

    /**
     * Get Tags.
     *
     * @return string[]|null
     */
    public function get_tags(): ?array {
        return $this->tags;
    }

    /**
     * Get LTI launch URL by mode.
     *
     * Fallback rule:
     * - If requested mode does not exist, fallback to 'complete'.
     *
     * @param string $mode complete|content|test
     * @return string
     * @throws moodle_exception
     */
    public function get_lti_launch_url(string $mode): string {

        if (empty($this->lti) || empty($this->lti['lti13'])) {
            throw new moodle_exception(
                'noltiavailable',
                'local_tresipuntmarket',
                '',
                $this->id
            );
        }

        $mode = strtolower($mode);

        $map = [
            'complete' => 'complete',
            'content'  => 'content_only',
            'test'     => 'test_only',
        ];

        if (!isset($map[$mode])) {
            throw new moodle_exception(
                'invalidltimode',
                'local_tresipuntmarket',
                '',
                $mode
            );
        }

        $key = $map[$mode];

        // 1. Requested mode exists → return it.
        if (!empty($this->lti['lti13'][$key])) {
            return $this->lti['lti13'][$key];
        }

        // 2.Fallback to complete.
        if (!empty($this->lti['lti13']['complete'])) {
            return $this->lti['lti13']['complete'];
        }

        // 3. No valid LTI launch URL at all.
        throw new moodle_exception(
            'noltilaunchexists',
            'local_tresipuntmarket',
            '',
            "{$this->id} ({$mode})"
        );
    }

    /**
     * Courses that use the content: those with an LTI activity whose id number is the given one.
     *
     * Hidden courses are left out for those who cannot see them, and with a category context only the courses under
     * that category are listed (the categories of a Moodle Workplace tenant), so the usage does not reveal the courses
     * of other tenants.
     *
     * @param string $idnumber Id number of the main activity (provider::build_activity_idnumber())
     * @param \context|null $within Category context to limit the courses to, or null for every category
     * @return \stdClass[] Courses with fullname, view_url and timeadded
     * @throws dml_exception
     * @throws moodle_exception
     */
    public function get_usage_courses(string $idnumber, ?\context $within = null): array {
        return self::get_usage_by_idnumbers([$idnumber], $within)[$idnumber];
    }

    /**
     * Courses that use each of some contents, in one query: those with an LTI activity whose id number is one of them.
     *
     * The same courses as get_usage_courses() for each id number: hidden ones left out for those who cannot see them,
     * and with a category context only those under that category. A page of cards reads them once, not once per card.
     *
     * @param string[] $idnumbers Id numbers of the main activities (provider::build_activity_idnumber())
     * @param \context|null $within Category context to limit the courses to, or null for every category
     * @return array[] Courses (fullname, view_url and timeadded) by id number, ordered by name; every id number given
     *                 is a key
     * @throws dml_exception
     * @throws moodle_exception
     */
    public static function get_usage_by_idnumbers(array $idnumbers, ?\context $within = null): array {
        global $DB;

        $idnumbers = array_values(array_unique(array_map('strval', $idnumbers)));
        if (!$idnumbers) {
            return [];
        }
        $usage = array_fill_keys($idnumbers, []);

        [$insql, $params] = $DB->get_in_or_equal($idnumbers, SQL_PARAMS_NAMED, 'idnumber');
        $params['modname'] = 'lti';
        $where = '';
        if ($within instanceof \context_coursecat) {
            $where .= ' AND (cc.id = :categoryid OR ' . $DB->sql_like('cc.path', ':categorypath') . ')';
            $params['categoryid'] = $within->instanceid;
            $params['categorypath'] = '%/' . $within->instanceid . '/%';
        }
        if (!has_capability('moodle/course:viewhiddencourses', $within ?? \context_system::instance())) {
            $where .= ' AND c.visible = 1';
        }

        // The date shown is when the activity was added: the course may hold it twice (multi), so the first one.
        $sql = "SELECT cm.idnumber, c.id, c.fullname, MIN(cm.added) AS timeadded
                  FROM {course} c
                  JOIN {course_categories} cc ON cc.id = c.category
                  JOIN {course_modules} cm ON cm.course = c.id
                  JOIN {modules} m ON m.id = cm.module
                 WHERE m.name = :modname
                   AND cm.idnumber {$insql}
                       {$where}
              GROUP BY cm.idnumber, c.id, c.fullname
              ORDER BY c.fullname, c.id";

        // A course that uses several of the contents comes once for each: a recordset, not get_records_sql().
        $records = $DB->get_recordset_sql($sql, $params);
        foreach ($records as $record) {
            // Only the id number as given: a database that compares without case may return that of another content.
            if (!array_key_exists($record->idnumber, $usage)) {
                continue;
            }
            $course = new stdClass();
            $course->fullname = $record->fullname;
            $course->view_url = (new moodle_url('/course/view.php', ['id' => $record->id]))->out(false);
            $course->timeadded = (int)$record->timeadded;
            $usage[$record->idnumber][] = $course;
        }
        $records->close();

        return $usage;
    }

    /**
     * Courses that use each of some contents of a catalogue, in one query, as to_array() takes them.
     *
     * @param provider $provider Connector of the catalogue of the contents
     * @param content[] $contents Contents
     * @param \context|null $within Context the usage is counted in, catalog_manager::get_usage_context(): null when
     *                              the user has none (Workplace without a tenant category), and then there is no usage
     * @return array[] Courses by content id (see get_usage_courses()); every content is a key
     * @throws dml_exception
     * @throws moodle_exception
     */
    public static function get_usage_for(provider $provider, array $contents, ?\context $within): array {
        $idnumbers = [];
        foreach ($contents as $content) {
            $idnumbers[$content->get_id()] = $provider->build_activity_idnumber($content);
        }
        $byidnumber = $within && $idnumbers ? self::get_usage_by_idnumbers(array_values($idnumbers), $within) : [];

        $usage = [];
        foreach ($idnumbers as $id => $idnumber) {
            $usage[$id] = $byidnumber[$idnumber] ?? [];
        }
        return $usage;
    }

    /**
     * Number of courses that use the content.
     *
     * @param string $idnumber Id number of the main activity
     * @param \context|null $within Category context to limit the courses to
     * @return int
     * @throws dml_exception
     * @throws moodle_exception
     */
    public function get_usage_count(string $idnumber, ?\context $within = null): int {
        return count($this->get_usage_courses($idnumber, $within));
    }

    /**
     * Whether some course uses the content.
     *
     * @param string $idnumber Id number of the main activity
     * @param \context|null $within Category context to limit the courses to
     * @return bool
     * @throws dml_exception
     * @throws moodle_exception
     */
    public function has_usage(string $idnumber, ?\context $within = null): bool {
        return $this->get_usage_count($idnumber, $within) > 0;
    }

    /**
     * Convert content to array.
     *
     * The id is the one of the interface, "<catalogid>:<contentid>"; contentid and catalogid are also given apart.
     * The usage is read once (it used to be read three times per content), or not at all if it is given: a page of
     * contents reads it for all of them with get_usage_for().
     *
     * @param provider $provider Connector of the catalogue the content belongs to
     * @param array|null $usage Courses that use it, from get_usage_for(); null to read them here
     * @return array
     * @throws coding_exception
     * @throws dml_exception
     * @throws moodle_exception
     */
    public function to_array(provider $provider, ?array $usage = null): array {
        $catalog = $provider->get_catalog();
        $catalogid = (int)$catalog->get('id');
        if ($usage === null) {
            // Counted where the user may see courses, not where the catalogue is shared: in Workplace, their tenant.
            $within = catalog_manager::get_usage_context();
            $usage = self::get_usage_for($provider, [$this], $within)[$this->get_id()];
        }

        return [
            'id' => content_id::build($catalogid, $this->get_id()),
            'contentid' => $this->get_id(),
            'catalogid' => $catalogid,
            'name' => $this->get_name(),
            'description' => $this->get_description(),
            'image' => $this->get_image(),
            'language' => $this->get_language(),
            'duration' => $this->get_duration(),
            'duration_seconds' => $this->get_duration_seconds(),
            'category' => $this->get_category(),
            'categoryid' => $this->get_category_id(),

            'tags' => $this->export_tags(),

            'lti' => $this->get_lti(),
            'raw' => json_encode(
                $this->get_raw(),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ),

            'usage_courses' => $usage,
            'usage_count' => count($usage),
            'has_usage' => !empty($usage),
        ];
    }

    /**
     * Build tags structure for export.
     *
     * @param int $maxvisible
     * @return array|null
     * @throws coding_exception
     */
    protected function export_tags(int $maxvisible = 3): ?array {
        $tags = $this->get_tags();

        if (empty($tags)) {
            return null;
        }

        $visible = array_slice($tags, 0, $maxvisible);
        $hidden  = array_slice($tags, $maxvisible);

        return [
            'visible' => array_map(
                static fn(string $tag) => ['name' => $tag],
                $visible
            ),
            'has_more' => !empty($hidden),
            'more_count' => count($hidden),
            'more_text' => implode(', ', $hidden),
            'more_aria' => get_string(
                'more_tags_aria',
                'local_tresipuntmarket',
                count($hidden)
            ),
        ];
    }
}
