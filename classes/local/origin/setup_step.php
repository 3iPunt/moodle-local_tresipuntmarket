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

use core\output\renderer_base;
use core\output\templatable;
use moodle_url;

/**
 * One step of "Prepare this site" (site_setup): whether it is fine now and, after a run, how it ended.
 *
 * The label and the reason come from the strings origin_step_<id> and origin_step_<id>_reason, so the page, the
 * result and the health checks say the same.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_step implements templatable {
    /** @var string Not run: what get_steps() returns. */
    public const STATUS_PENDING = 'pending';

    /** @var string The run did it. */
    public const STATUS_DONE = 'done';

    /** @var string It was already fine: the run left it as it was. */
    public const STATUS_ALREADY = 'already';

    /** @var string The run tried and failed: see get_error() and get_fix_url(). */
    public const STATUS_FAILED = 'failed';

    /** @var string Id of the step (site_setup::STEPS). */
    private string $id;

    /** @var bool Whether it is fine now. */
    private bool $ok;

    /** @var bool Whether it changes a setting of the whole site, not only of Tresipunt Market. */
    private bool $sitewide;

    /** @var bool Whether it is optional: the site is prepared without it. */
    private bool $optional;

    /** @var moodle_url|null Page of Moodle where it is done by hand. */
    private ?moodle_url $fixurl;

    /** @var string One of the STATUS_* constants. */
    private string $status;

    /**
     * @var string Why it failed or, when it went well, what it left for a decision of the administrator (the step
     * "clients"), ready to show; usually empty unless it failed.
     */
    private string $error;

    /**
     * Constructor.
     *
     * @param string $id Id of the step
     * @param bool $ok Whether it is fine now
     * @param bool $sitewide Whether it changes a setting of the whole site
     * @param bool $optional Whether it is optional
     * @param moodle_url|null $fixurl Page of Moodle where it is done by hand
     * @param string $status One of the STATUS_* constants
     * @param string $error Why it failed, ready to show
     */
    public function __construct(
        string $id,
        bool $ok,
        bool $sitewide,
        bool $optional,
        ?moodle_url $fixurl = null,
        string $status = self::STATUS_PENDING,
        string $error = ''
    ) {
        $this->id = $id;
        $this->ok = $ok;
        $this->sitewide = $sitewide;
        $this->optional = $optional;
        $this->fixurl = $fixurl;
        $this->status = $status;
        $this->error = $error;
    }

    /**
     * The same step after a run.
     *
     * @param string $status STATUS_DONE, STATUS_ALREADY or STATUS_FAILED
     * @param string $error Why it failed or, when it went well, what it left for a decision; ready to show
     * @return self
     */
    public function with_result(string $status, string $error = ''): self {
        $ok = $status === self::STATUS_DONE || $status === self::STATUS_ALREADY;
        return new self($this->id, $ok, $this->sitewide, $this->optional, $this->fixurl, $status, $error);
    }

    /**
     * Id of the step.
     *
     * @return string
     */
    public function get_id(): string {
        return $this->id;
    }

    /**
     * Whether it is fine now.
     *
     * @return bool
     */
    public function is_ok(): bool {
        return $this->ok;
    }

    /**
     * What the step does, in plain words.
     *
     * @return string
     */
    public function get_label(): string {
        return get_string('origin_step_' . $this->id, share::COMPONENT);
    }

    /**
     * Why it is needed, in plain words.
     *
     * @return string
     */
    public function get_reason(): string {
        return get_string('origin_step_' . $this->id . '_reason', share::COMPONENT);
    }

    /**
     * Whether it changes a setting of the whole site.
     *
     * @return bool
     */
    public function is_sitewide(): bool {
        return $this->sitewide;
    }

    /**
     * Whether it is optional.
     *
     * @return bool
     */
    public function is_optional(): bool {
        return $this->optional;
    }

    /**
     * Page of Moodle where it is done by hand.
     *
     * @return moodle_url|null
     */
    public function get_fix_url(): ?moodle_url {
        return $this->fixurl;
    }

    /**
     * How the run ended, or STATUS_PENDING before a run.
     *
     * @return string
     */
    public function get_status(): string {
        return $this->status;
    }

    /**
     * Why it failed or, when it went well, what it left for a decision, ready to show.
     *
     * @return string
     */
    public function get_error(): string {
        return $this->error;
    }

    /**
     * Data for the templates of the setup page and its result.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return [
            'id' => $this->id,
            'ok' => $this->ok,
            'label' => $this->get_label(),
            'reason' => $this->get_reason(),
            'sitewide' => $this->sitewide,
            'optional' => $this->optional,
            'status' => $this->status,
            'done' => $this->status === self::STATUS_DONE,
            'already' => $this->status === self::STATUS_ALREADY,
            'failed' => $this->status === self::STATUS_FAILED,
            'error' => $this->error,
            'fixurl' => $this->fixurl ? $this->fixurl->out(false) : '',
        ];
    }
}
