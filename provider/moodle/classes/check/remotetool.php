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

namespace tresipuntmarket_moodle\check;

use action_link;
use core\check\result;
use local_tresipuntmarket\check\base;
use local_tresipuntmarket\local\catalog\catalog;
use moodle_url;
use tresipuntmarket_moodle\requests\client;

/**
 * Check: the LTI tool of a Moodle catalogue launches its remote site (/enrol/lti/launch.php there).
 *
 * Choosing the tool of another site is easy when several are registered, and nothing else would tell: the courses
 * would be created and would open somewhere else. Whether the tool exists and is complete is checked by the host
 * (local_tresipuntmarket\check\catalog\ltitool); this check reads only this site.
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remotetool extends base {
    /** @var string Component of the strings. */
    private const COMPONENT = 'tresipuntmarket_moodle';

    /** @var string Launch path of enrol_lti in the remote site. */
    public const LAUNCH_PATH = '/enrol/lti/launch.php';

    /**
     * Constructor.
     *
     * @param catalog $catalog Moodle catalogue
     */
    public function __construct(catalog $catalog) {
        parent::__construct($catalog);
        $this->component = self::COMPONENT;
    }

    /**
     * Name of the check.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('check_remotetool', self::COMPONENT, format_string($this->catalog->get('name')));
    }

    /**
     * Link to fix it: the catalogue form, where the tool is chosen.
     *
     * @return action_link|null
     */
    public function get_action_link(): ?action_link {
        return new action_link(
            new moodle_url('/local/tresipuntmarket/panel/catalog.php', ['id' => $this->catalog->get('id')]),
            get_string('panel_fix', 'local_tresipuntmarket')
        );
    }

    /**
     * Launch URL the tool must have: the one of enrol_lti in the remote site.
     *
     * @return string
     */
    public function get_expected_url(): string {
        return client::normalise_url((string)$this->catalog->get_config_value('url', '')) . self::LAUNCH_PATH;
    }

    /**
     * Works out the result.
     *
     * @return result
     */
    protected function compute_result(): result {
        global $DB;

        $typeid = (int)$this->catalog->get('ltitypeid');
        $tool = $typeid ? $DB->get_record('lti_types', ['id' => $typeid], 'id, name, baseurl') : null;
        if (!$tool) {
            // The check of the host already says the catalogue has no usable tool.
            return new result(result::NA, get_string('check_remotetool_notool', self::COMPONENT));
        }

        $a = (object)[
            'tool' => format_string($tool->name),
            'toolurl' => s((string)$tool->baseurl),
            'url' => s($this->get_expected_url()),
        ];
        if (self::same_url((string)$tool->baseurl, $this->get_expected_url())) {
            return new result(result::OK, get_string('check_remotetool_ok', self::COMPONENT, $a));
        }
        return new result(result::WARNING, get_string('check_remotetool_other', self::COMPONENT, $a), $this->get_help());
    }

    /**
     * Whether two URLs are the same, ignoring the case of the scheme and the host and a trailing slash.
     *
     * @param string $first URL
     * @param string $second URL
     * @return bool
     */
    public static function same_url(string $first, string $second): bool {
        $normalise = static function (string $url): string {
            $parts = parse_url(trim($url));
            if (!$parts || empty($parts['host'])) {
                return trim($url);
            }
            $port = isset($parts['port']) ? ':' . $parts['port'] : '';
            return strtolower(($parts['scheme'] ?? 'https') . '://' . $parts['host']) . $port .
                rtrim($parts['path'] ?? '', '/');
        };
        return $normalise($first) === $normalise($second);
    }

    /**
     * Title of the check when it has a problem.
     *
     * @return string
     */
    public function get_problem_title(): string {
        return get_string('check_remotetool_problem', self::COMPONENT);
    }

    /**
     * Help to fix the check.
     *
     * @return string
     */
    public function get_help(): string {
        return get_string('check_remotetool_help', self::COMPONENT, s($this->get_expected_url()));
    }
}
