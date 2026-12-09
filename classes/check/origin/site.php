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

use core\check\result;
use local_tresipuntmarket\local\origin\site_setup;
use moodle_url;

/**
 * Check: the settings of the site the client sites need to read the catalogue and open the courses: web services,
 * REST, the web service "Tresipunt Market", "Publish as LTI tool" and the LTI authentication.
 *
 * They are steps of "Prepare this site" (site_setup), which is the fix: "Prepare this site" the first time, "Review
 * and repair the configuration" after. Without moodle/site:config there is no link, only the sentence.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site extends origin_check {
    /** @var string[] Steps of site_setup this check looks at: the parts of the site in Provider › Health. */
    public const PARTS = ['webservices', 'rest', 'service', 'enrollti', 'authlti'];

    /**
     * The parts of the site, each with whether it is fine.
     *
     * @return array[] id (PARTS), label (string), ok (bool) and fixurl (moodle_url|null: the page of Moodle where it
     *                 is done by hand), in the order of PARTS
     */
    public function get_parts(): array {
        $steps = [];
        foreach (site_setup::get_steps() as $step) {
            $steps[$step->get_id()] = $step;
        }
        $parts = [];
        foreach (self::PARTS as $id) {
            $step = $steps[$id] ?? null;
            $parts[] = [
                'id' => $id,
                'label' => get_string('check_origin_site_part_' . $id, 'local_tresipuntmarket'),
                'ok' => $step && $step->is_ok(),
                'fixurl' => $step ? $step->get_fix_url() : null,
            ];
        }
        return $parts;
    }

    /**
     * What is missing: one error with every part missing.
     *
     * @return array[]
     */
    protected function find_issues(): array {
        $missing = array_filter($this->get_parts(), static fn(array $part) => !$part['ok']);
        if (!$missing) {
            return [];
        }
        $message = get_string('check_origin_site_missing', 'local_tresipuntmarket', implode(', ', array_column($missing, 'label')));
        [$url, $label] = self::setup_link();
        if (!$url) {
            $message .= ' ' . get_string('check_origin_noconfig', 'local_tresipuntmarket');
        }
        return [self::issue(result::ERROR, $message, $url, $label)];
    }

    /**
     * Summary when every part is fine.
     *
     * @return string
     */
    protected function get_ok_summary(): string {
        return get_string('check_origin_site_ok', 'local_tresipuntmarket');
    }

    /**
     * The page of Moodle of the first part missing, to do it by hand.
     *
     * @return \action_link|null
     */
    public function get_secondary_link(): ?\action_link {
        if (!self::can_configure()) {
            return null;
        }
        foreach ($this->get_parts() as $part) {
            if (!$part['ok'] && $part['fixurl'] instanceof moodle_url) {
                return new \action_link($part['fixurl'], get_string('check_origin_fix_byhand', 'local_tresipuntmarket'));
            }
        }
        return null;
    }
}
