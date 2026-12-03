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

namespace local_tresipuntmarket\tests;

use local_tresipuntmarket\content;
use local_tresipuntmarket\deploy\deploy_options;
use local_tresipuntmarket\provider;
use local_tresipuntmarket\search\filter_set;
use local_tresipuntmarket\search\provider_result;
use local_tresipuntmarket\search\search_filter;
use stdClass;

/**
 * Connector for tests: an in-memory catalogue, launched by "id=<content id>" like enrol_lti.
 *
 * It is not installed as a subplugin, so tests create it directly with its catalogue ("phpunitfake").
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_provider extends provider {
    /** @var array[] Activities each deployment creates; one "complete" activity if empty. */
    public static array $activities = [];

    /** @var bool Whether after_deploy() fails, to test the rollback. */
    public static bool $failafterdeploy = false;

    /**
     * Connector name of the catalogues of this fixture.
     *
     * @return string
     */
    public static function get_provider_name(): string {
        return 'phpunitfake';
    }

    /**
     * A content of the in-memory catalogue.
     *
     * @param string $id Content id
     * @return content
     */
    public static function make_content(string $id): content {
        return new content($id, 'Content ' . $id, [], '<p>Summary of ' . $id . '</p>', null, 'en', 600, 'Skills', '1');
    }

    /**
     * Every content matches.
     *
     * @param search_filter $filter Filter
     * @return provider_result
     */
    public function search(search_filter $filter): provider_result {
        return provider_result::from_items([self::make_content('a'), self::make_content('b')]);
    }

    /**
     * Contents by id.
     *
     * @param string[] $ids Content ids
     * @return content[]
     */
    public function get_contents_by_ids(array $ids): array {
        return array_map([self::class, 'make_content'], $ids);
    }

    /**
     * No filters.
     *
     * @param search_filter $currentfilter Filter
     * @return filter_set
     */
    public function get_available_filters(search_filter $currentfilter): filter_set {
        return filter_set::from_raw_values([], [], [], $currentfilter);
    }

    /**
     * Launch by id, as enrol_lti expects.
     *
     * @param content $content Content
     * @param string $mode Mode
     * @return string[]
     */
    public function get_lti_custom_parameters(content $content, string $mode): array {
        return ['id' => $content->get_id(), 'mode' => $mode];
    }

    /**
     * Activities set by the test, or the default one.
     *
     * @param content $content Content
     * @param deploy_options $options Options
     * @return array[]
     */
    public function get_deploy_activities(content $content, deploy_options $options): array {
        return self::$activities ?: parent::get_deploy_activities($content, $options);
    }

    /**
     * Fail on demand, after the course and its activities exist.
     *
     * @param stdClass $course Course
     * @param content $content Content
     * @param deploy_options $options Options
     * @param int[] $cmids Activities
     * @return void
     */
    protected function after_deploy(stdClass $course, content $content, deploy_options $options, array $cmids): void {
        if (self::$failafterdeploy) {
            throw new \moodle_exception('invalidcourseid', 'local_tresipuntmarket');
        }
    }
}
