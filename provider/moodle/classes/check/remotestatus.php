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
use core\clock;
use core\di;
use local_tresipuntmarket\check\base;
use local_tresipuntmarket\local\catalog\catalog;
use moodle_url;
use tresipuntmarket_moodle\moodle;

/**
 * Check: what the remote site said in the last connection test of a Moodle catalogue (moodle::get_origin_status()).
 *
 * - The access of this site expires within moodle::EXPIRY_WARN_DAYS: a warning, an error once expired.
 * - The catalogue opens the courses embedded and the remote site does not allow frame embedding: a warning, as enrol_lti
 *   shows a link to open each course in a new window instead of the course.
 *
 * It reads only this site. Without a test, or with a remote site older than the catalogue provider, which says neither,
 * there is nothing to say (not applicable).
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remotestatus extends base {
    /** @var string Component of the strings. */
    private const COMPONENT = 'tresipuntmarket_moodle';

    /** @var int Launch container of mod_lti: embedded without blocks (LTI_LAUNCH_CONTAINER_EMBED_NO_BLOCKS). */
    private const EMBEDDED_NO_BLOCKS = 3;

    /** @var int[] Launch containers of mod_lti that open the course inside the page: embedded, with or without blocks. */
    private const EMBEDDED = [catalog::LAUNCH_EMBED, self::EMBEDDED_NO_BLOCKS];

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
        return get_string('check_remotestatus', self::COMPONENT, format_string($this->catalog->get('name')));
    }

    /**
     * Link to fix it: the catalogue form, where the token is entered again and the connection tested.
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
     * Works out the result.
     *
     * @return result
     */
    protected function compute_result(): result {
        $status = moodle::get_origin_status((int)$this->catalog->get('id'));
        $known = $status !== null &&
            (array_key_exists('tokenvaliduntil', $status) || array_key_exists('frameembedding', $status));
        if (!$known) {
            return new result(result::NA, get_string('check_remotestatus_none', self::COMPONENT));
        }

        $problems = [];
        $worst = result::OK;
        $validuntil = (int)($status['tokenvaliduntil'] ?? 0);
        $expiry = moodle::get_expiry($validuntil);
        if ($expiry) {
            $expired = $validuntil <= di::get(clock::class)->time();
            $problems[] = $expired ? get_string('check_remotestatus_expired', self::COMPONENT, $expiry->date) :
                get_string('check_remotestatus_expiring', self::COMPONENT, $expiry);
            $worst = $expired ? result::ERROR : result::WARNING;
        }
        if (array_key_exists('frameembedding', $status) && !$status['frameembedding'] && $this->opens_embedded()) {
            $problems[] = get_string('check_remotestatus_frames', self::COMPONENT);
            $worst = $worst === result::ERROR ? result::ERROR : result::WARNING;
        }

        $when = userdate((int)$status['time'], get_string('strftimedatetimeshort', 'core_langconfig'));
        if (!$problems) {
            return new result(result::OK, get_string('check_remotestatus_ok', self::COMPONENT, $when));
        }
        return new result($worst, implode(' ', $problems), $this->get_help());
    }

    /**
     * Whether the catalogue opens its courses inside the page, as mod_lti decides it (lti_get_launch_container()):
     * by default, the container of the tool, and without one, embedded without blocks.
     *
     * @return bool
     */
    private function opens_embedded(): bool {
        global $DB;
        $container = (int)$this->catalog->get('launchcontainer');
        if (!$container || $container === catalog::LAUNCH_DEFAULT) {
            $typeid = (int)$this->catalog->get('ltitypeid');
            $container = $typeid ? (int)$DB->get_field('lti_types_config', 'value', [
                'typeid' => $typeid,
                'name' => 'launchcontainer',
            ]) : 0;
        }
        if (!$container || $container === catalog::LAUNCH_DEFAULT) {
            $container = self::EMBEDDED_NO_BLOCKS;
        }
        return in_array($container, self::EMBEDDED, true);
    }

    /**
     * Title of the check when it has a problem.
     *
     * @return string
     */
    public function get_problem_title(): string {
        return get_string('check_remotestatus_problem', self::COMPONENT);
    }

    /**
     * Help to fix the check.
     *
     * @return string
     */
    public function get_help(): string {
        return get_string('check_remotestatus_help', self::COMPONENT);
    }
}
