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
use stdClass;

/**
 * Whether a course is ready for the catalogue (the traffic light of "Courses offered"), from course_readiness.
 *
 * Blockers keep the course out of the catalogue; warnings let it in, but worse.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class readiness implements templatable {
    /** @var string Level: in the catalogue, with everything. */
    public const LEVEL_READY = 'ready';

    /** @var string Level: in the catalogue, with something missing. */
    public const LEVEL_WARNING = 'warning';

    /** @var string Level: not in the catalogue. */
    public const LEVEL_BLOCKED = 'blocked';

    /** @var string Offer: published and its publication enabled. */
    public const OFFER_OFFERED = 'offered';

    /** @var string Offer: published, its publication disabled (it keeps its UUID). */
    public const OFFER_WITHDRAWN = 'withdrawn';

    /** @var string Offer: not published. */
    public const OFFER_NOTOFFERED = 'notoffered';

    /** @var string[] What keeps a course out of the catalogue, in the order to fix it. */
    public const BLOCKERS = ['notpublished', 'disabled', 'outofdates', 'notvisible'];

    /** @var string[] What a course of the catalogue lacks, in the order to show it. */
    public const WARNINGS = ['noduration', 'noimage', 'nosummary', 'nolang', 'noactivities'];

    /** @var int Course. */
    private int $courseid;

    /** @var string[] Blockers of BLOCKERS. */
    private array $blockers;

    /** @var string[] Warnings of WARNINGS. */
    private array $warnings;

    /** @var stdClass|null Its publication: see get_instance(). */
    private ?stdClass $instance;

    /**
     * Constructor.
     *
     * @param int $courseid Course
     * @param string[] $blockers Blockers, of BLOCKERS
     * @param string[] $warnings Warnings, of WARNINGS
     * @param stdClass|null $instance Its publication, see get_instance()
     */
    public function __construct(int $courseid, array $blockers, array $warnings, ?stdClass $instance) {
        $this->courseid = $courseid;
        $this->blockers = array_values(array_intersect(self::BLOCKERS, $blockers));
        $this->warnings = array_values(array_intersect(self::WARNINGS, $warnings));
        $this->instance = $instance;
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
     * Level of the traffic light: blocked with a blocker, warning with a warning, ready otherwise.
     *
     * @return string One of the LEVEL_* constants
     */
    public function get_level(): string {
        if ($this->blockers) {
            return self::LEVEL_BLOCKED;
        }
        return $this->warnings ? self::LEVEL_WARNING : self::LEVEL_READY;
    }

    /**
     * What keeps the course out of the catalogue.
     *
     * @return string[] Of BLOCKERS, in their order
     */
    public function get_blockers(): array {
        return $this->blockers;
    }

    /**
     * What the course lacks.
     *
     * @return string[] Of WARNINGS, in their order
     */
    public function get_warnings(): array {
        return $this->warnings;
    }

    /**
     * Whether the course is offered, withdrawn or not offered.
     *
     * @return string One of the OFFER_* constants
     */
    public function get_offer_state(): string {
        if (!$this->instance) {
            return self::OFFER_NOTOFFERED;
        }
        return (int)$this->instance->status === ENROL_INSTANCE_ENABLED ? self::OFFER_OFFERED : self::OFFER_WITHDRAWN;
    }

    /**
     * Its publication: the LTI 1.3 tool at course level, the oldest one if there are several (TPM-040).
     *
     * @return stdClass|null id (of the enrol instance), toolid, uuid, status, enrolstartdate and enrolenddate; null
     *                       if the course is not published
     */
    public function get_instance(): ?stdClass {
        return $this->instance;
    }

    /**
     * A blocker or a warning in words.
     *
     * @param string $code Of BLOCKERS or WARNINGS
     * @return string
     */
    public static function get_message(string $code): string {
        return get_string('origin_ready_' . $code, share::COMPONENT);
    }

    /**
     * Data for the template of the traffic light.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $describe = static fn(string $code): array => ['code' => $code, 'message' => self::get_message($code)];
        return [
            'courseid' => $this->courseid,
            'level' => $this->get_level(),
            'ready' => $this->get_level() === self::LEVEL_READY,
            'warning' => $this->get_level() === self::LEVEL_WARNING,
            'blocked' => $this->get_level() === self::LEVEL_BLOCKED,
            'offerstate' => $this->get_offer_state(),
            'blockers' => array_map($describe, $this->blockers),
            'warnings' => array_map($describe, $this->warnings),
        ];
    }
}
