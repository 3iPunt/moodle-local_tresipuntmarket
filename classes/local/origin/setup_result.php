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

/**
 * How a run of "Prepare this site" or "Review and repair" ended: each step with done, already or failed.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_result implements templatable {
    /** @var setup_step[] Steps run, in order. */
    private array $steps;

    /** @var bool Whether it was the first preparation (site_prepared) or a repair (site_repaired). */
    private bool $first;

    /**
     * Constructor.
     *
     * @param setup_step[] $steps Steps run, in order
     * @param bool $first Whether it was the first preparation
     */
    public function __construct(array $steps, bool $first) {
        $this->steps = array_values($steps);
        $this->first = $first;
    }

    /**
     * Steps run, in order.
     *
     * @return setup_step[]
     */
    public function get_steps(): array {
        return $this->steps;
    }

    /**
     * Whether some step failed.
     *
     * @return bool
     */
    public function has_failures(): bool {
        foreach ($this->steps as $step) {
            if ($step->get_status() === setup_step::STATUS_FAILED) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether it was the first preparation of the site.
     *
     * @return bool
     */
    public function is_first(): bool {
        return $this->first;
    }

    /**
     * Number of steps that ended each way.
     *
     * @return int[] done, already and failed
     */
    public function get_counts(): array {
        $counts = [setup_step::STATUS_DONE => 0, setup_step::STATUS_ALREADY => 0, setup_step::STATUS_FAILED => 0];
        foreach ($this->steps as $step) {
            if (isset($counts[$step->get_status()])) {
                $counts[$step->get_status()]++;
            }
        }
        return $counts;
    }

    /**
     * Data for the template of the result.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return [
            'first' => $this->first,
            'hasfailures' => $this->has_failures(),
            'counts' => $this->get_counts(),
            'steps' => array_map(static fn(setup_step $step) => $step->export_for_template($output), $this->steps),
        ];
    }
}
