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

namespace local_tresipuntmarket\check\origin;

use action_link;
use context_system;
use core\check\result;
use html_writer;
use local_tresipuntmarket\check\base;
use local_tresipuntmarket\local\origin\share;
use local_tresipuntmarket\local\origin\site_setup;
use moodle_url;

/**
 * Check of the catalogue provider (Provider › Health, and Reports › System status while "Share my courses" is on).
 *
 * Each check lists what it finds, each thing with its status, a sentence, and the page that fixes it: the result is
 * the worst status, its summary the sentences of the problems (or the summary of a check without problems), "Fix" the
 * page of the first problem and the help every problem with its link. Information (status info) is said, but it is
 * not a problem. Its id and the key of its name are origin_<group>: check_origin_site...
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class origin_check extends base {
    /** @var string[] Groups of Provider › Health, in order: the short names of the checks. */
    public const GROUPS = ['site', 'role', 'frames', 'offer', 'clients', 'access', 'tasks'];

    /** @var int[] Weight of each status, to keep the worst. */
    private const WEIGHT = [
        result::OK => 0,
        result::NA => 0,
        result::INFO => 1,
        result::UNKNOWN => 2,
        result::WARNING => 3,
        result::ERROR => 4,
        result::CRITICAL => 5,
    ];

    /** @var array[]|null What the check found, once per request (see find_issues()). */
    private ?array $issues = null;

    /**
     * Constructor: a check of the site, about no catalogue.
     */
    public function __construct() {
        parent::__construct(null);
    }

    /**
     * Short name, with the prefix of the provider: origin_site...
     *
     * @return string
     */
    protected function get_short_name(): string {
        return 'origin_' . $this->get_group();
    }

    /**
     * Group of Provider › Health the check belongs to (GROUPS): the name of its class.
     *
     * @return string
     */
    public function get_group(): string {
        $parts = explode('\\', static::class);
        return end($parts);
    }

    /**
     * What the check finds, in the order to read it, each one with
     * - status: a status of result (OK is never one: a check without problems returns none);
     * - message: what happens, in a sentence (HTML);
     * - url (moodle_url|null) and label (string): the page that fixes it, if the user can go there.
     *
     * @return array[]
     */
    abstract protected function find_issues(): array;

    /**
     * Summary when nothing is wrong: what is fine, with its figures. Empty to say only the information found.
     *
     * @return string
     */
    abstract protected function get_ok_summary(): string;

    /**
     * A string that counts clients, in the singular when there is one: «1 client has…», not «1 clients have…».
     *
     * @param string $key String of the plural; its singular is the same key ending in "_one", with the same $a
     * @param int $count How many
     * @param mixed $a What the string takes; the count itself when null
     * @return string
     */
    protected static function get_count_string(string $key, int $count, $a = null): string {
        return get_string($count === 1 ? $key . '_one' : $key, 'local_tresipuntmarket', $a ?? $count);
    }

    /**
     * What the check found, once.
     *
     * @return array[] See find_issues()
     */
    public function get_issues(): array {
        if ($this->issues === null) {
            $this->issues = $this->find_issues();
        }
        return $this->issues;
    }

    /**
     * Problems: what the check found except the information, worst first.
     *
     * @return array[] See find_issues()
     */
    public function get_problems(): array {
        $problems = array_values(array_filter(
            $this->get_issues(),
            static fn(array $issue) => self::WEIGHT[$issue['status']] > self::WEIGHT[result::INFO]
        ));
        // The sort of PHP 8 is stable: the problems of the same status keep the order of the check.
        usort($problems, static fn($a, $b) => self::WEIGHT[$b['status']] <=> self::WEIGHT[$a['status']]);
        return $problems;
    }

    /**
     * Works out the result.
     *
     * @return result
     */
    protected function compute_result(): result {
        $issues = $this->get_issues();
        $status = result::OK;
        foreach ($issues as $issue) {
            if (self::WEIGHT[$issue['status']] > self::WEIGHT[$status]) {
                $status = $issue['status'];
            }
        }
        if ($status === result::OK || $status === result::INFO) {
            $info = array_column($issues, 'message');
            $summary = trim($this->get_ok_summary() . ' ' . implode(' ', $info));
            return new result($status, $summary);
        }
        return new result($status, implode(' ', array_column($this->get_problems(), 'message')), $this->get_help());
    }

    /**
     * Link to fix the first problem.
     *
     * @return action_link|null
     */
    public function get_action_link(): ?action_link {
        foreach ($this->get_problems() as $problem) {
            if (!empty($problem['url'])) {
                return new action_link($problem['url'], $problem['label']);
            }
        }
        return null;
    }

    /**
     * A second link, for Provider › Health: by default, none.
     *
     * @return action_link|null
     */
    public function get_secondary_link(): ?action_link {
        return null;
    }

    /**
     * Title of the check when it has a problem.
     *
     * @return string
     */
    public function get_problem_title(): string {
        return get_string('check_' . $this->get_short_name() . '_problem', 'local_tresipuntmarket');
    }

    /**
     * Help: what the check is about, and each problem with the link that fixes it.
     *
     * @return string HTML
     */
    public function get_help(): string {
        $items = '';
        foreach ($this->get_problems() as $problem) {
            $link = !empty($problem['url']) ? ' ' . html_writer::link($problem['url'], $problem['label']) : '';
            $items .= html_writer::tag('li', $problem['message'] . $link);
        }
        $help = html_writer::tag('p', get_string('check_' . $this->get_short_name() . '_help', 'local_tresipuntmarket'));
        return $items === '' ? $help : $help . html_writer::tag('ul', $items);
    }

    /**
     * One thing found.
     *
     * @param string $status Status of result
     * @param string $message What happens (HTML)
     * @param moodle_url|null $url Page that fixes it
     * @param string $label Text of the link
     * @return array
     */
    protected static function issue(string $status, string $message, ?moodle_url $url = null, string $label = ''): array {
        return ['status' => $status, 'message' => $message, 'url' => $url, 'label' => $label];
    }

    /**
     * Whether the user can change the settings of the whole site (moodle/site:config): without it, what only that
     * fixes is said without a link.
     *
     * @return bool
     */
    protected static function can_configure(): bool {
        return has_capability('moodle/site:config', context_system::instance());
    }

    /**
     * Page of the provider.
     *
     * @param string $page File in panel/ (origin_setup.php...)
     * @param array $params Parameters
     * @return moodle_url
     */
    protected static function panel_url(string $page, array $params = []): moodle_url {
        return new moodle_url('/local/tresipuntmarket/panel/' . $page, $params);
    }

    /**
     * "Prepare this site" or "Review and repair the configuration", whichever the site needs, for those who can.
     *
     * @return array [moodle_url|null, string label]
     */
    protected static function setup_link(): array {
        if (!self::can_configure()) {
            return [null, ''];
        }
        $prepared = site_setup::get_prepared() !== null;
        return [self::panel_url('origin_setup.php'), get_string($prepared ? 'check_origin_fix_repair' :
            'check_origin_fix_prepare', 'local_tresipuntmarket')];
    }

    /**
     * Whether the table of the clients exists: between deploying the code and running the upgrade it does not.
     *
     * @return bool
     */
    protected static function has_clients_table(): bool {
        return share::is_origin_installed();
    }
}
