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

use context_coursecat;
use core\check\result;
use local_tresipuntmarket\local\origin\course_preparer;
use local_tresipuntmarket\local\origin\course_readiness;
use local_tresipuntmarket\local\origin\readiness;
use local_tresipuntmarket\local\origin\share;
use stdClass;

/**
 * Check: the offer. A category is shared ("Share my courses" on), some course is offered, and how many of the courses
 * offered are not ready (the traffic light of Courses offered: hidden, or without duration, image, summary, language or
 * activities), with "See the courses".
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class offer extends origin_check {
    /** @var array|null Courses offered and those not ready, once: [int[] offered, int[] notready]. */
    private ?array $counts = null;

    /**
     * What is wrong with the offer.
     *
     * @return array[]
     */
    protected function find_issues(): array {
        $component = 'local_tresipuntmarket';
        $category = $this->get_category();
        if (!$category) {
            [$url, $label] = self::setup_link();
            $message = get_string('check_origin_offer_nocategory', $component);
            if (!$url) {
                $message .= ' ' . get_string('check_origin_noconfig', $component);
            }
            return [self::issue(result::ERROR, $message, $url, $label)];
        }
        [$offered, $notready] = $this->get_counts();
        $courses = self::panel_url('origin_courses.php');
        $label = get_string('check_origin_fix_courses', $component);
        if (!$offered) {
            $message = get_string('check_origin_offer_none', $component, $this->get_category_name($category));
            return [self::issue(result::WARNING, $message, $courses, $label)];
        }
        if ($notready) {
            $message = get_string('check_origin_offer_notready', $component, (object)[
                'offered' => count($offered),
                'notready' => count($notready),
                'category' => $this->get_category_name($category),
            ]);
            $url = self::panel_url('origin_courses.php', ['filter' => 'notready']);
            return [self::issue(result::WARNING, $message, $url, $label)];
        }
        return [];
    }

    /**
     * Summary when every course offered is ready.
     *
     * @return string
     */
    protected function get_ok_summary(): string {
        $category = $this->get_category();
        if (!$category) {
            return '';
        }
        [$offered] = $this->get_counts();
        return get_string('check_origin_offer_ok', 'local_tresipuntmarket', (object)[
            'offered' => count($offered),
            'category' => $this->get_category_name($category),
        ]);
    }

    /**
     * The category shared, while "Share my courses" is on.
     *
     * @return stdClass|null id, name and path
     */
    private function get_category(): ?stdClass {
        return share::is_enabled() ? share::get_category() : null;
    }

    /**
     * Name of a category, ready to show.
     *
     * @param stdClass $category Category: id and name
     * @return string
     */
    private function get_category_name(stdClass $category): string {
        $context = context_coursecat::instance((int)$category->id, IGNORE_MISSING);
        return format_string($category->name, true, $context ? ['context' => $context] : []);
    }

    /**
     * Courses of the shared tree that are offered, and those of them that are not ready, as the Summary counts them.
     *
     * @return array [int[] offered, int[] notready]
     */
    private function get_counts(): array {
        if ($this->counts === null) {
            $offered = [];
            $notready = [];
            foreach (course_readiness::for_courses(course_preparer::get_shared_course_ids()) as $courseid => $readiness) {
                if ($readiness->get_offer_state() !== readiness::OFFER_OFFERED) {
                    continue;
                }
                $offered[] = $courseid;
                if ($readiness->get_level() !== readiness::LEVEL_READY) {
                    $notready[] = $courseid;
                }
            }
            $this->counts = [$offered, $notready];
        }
        return $this->counts;
    }
}
