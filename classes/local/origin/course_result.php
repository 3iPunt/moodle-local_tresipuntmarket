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

/**
 * How preparing, offering or withdrawing one course ended (course_preparer).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_result {
    /** @var string Action: published as an LTI 1.3 tool. */
    public const ACTION_PUBLISH = 'publish';

    /** @var string Action: made visible. */
    public const ACTION_VISIBLE = 'visible';

    /** @var string Action: duration saved. */
    public const ACTION_DURATION = 'duration';

    /** @var string Action: language forced. */
    public const ACTION_LANG = 'lang';

    /** @var string Action: publication enabled. */
    public const ACTION_OFFER = 'offer';

    /** @var string Action: publication disabled. */
    public const ACTION_WITHDRAW = 'withdraw';

    /** @var int Course. */
    private int $courseid;

    /** @var bool Whether it worked. */
    private bool $success;

    /** @var string[] What was done, of the ACTION_* constants. */
    private array $done;

    /** @var string Why it failed, ready to show. */
    private string $error;

    /** @var readiness|null The traffic light after it, if it worked. */
    private ?readiness $readiness;

    /**
     * Constructor.
     *
     * @param int $courseid Course
     * @param bool $success Whether it worked
     * @param string[] $done What was done
     * @param string $error Why it failed, ready to show
     * @param readiness|null $readiness The traffic light after it
     */
    public function __construct(int $courseid, bool $success, array $done = [], string $error = '', ?readiness $readiness = null) {
        $this->courseid = $courseid;
        $this->success = $success;
        $this->done = array_values($done);
        $this->error = $error;
        $this->readiness = $readiness;
    }

    /**
     * Course.
     *
     * @return int
     */
    public function get_courseid(): int {
        return $this->courseid;
    }

    /**
     * Whether it worked.
     *
     * @return bool
     */
    public function is_success(): bool {
        return $this->success;
    }

    /**
     * What was done.
     *
     * @return string[] Of the ACTION_* constants; empty if nothing was missing
     */
    public function get_done(): array {
        return $this->done;
    }

    /**
     * Why it failed, ready to show.
     *
     * @return string
     */
    public function get_error(): string {
        return $this->error;
    }

    /**
     * The traffic light after it, if it worked.
     *
     * @return readiness|null
     */
    public function get_readiness(): ?readiness {
        return $this->readiness;
    }
}
