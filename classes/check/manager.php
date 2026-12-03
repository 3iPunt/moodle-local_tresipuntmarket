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

namespace local_tresipuntmarket\check;

use core\check\check;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\output\panel\catalog_source;

/**
 * Checks of tresipuntmarket: general ones and, for each active catalogue, its own and its provider's.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /**
     * Checks for Reports > System status: all of them except the cron, which Moodle already lists.
     *
     * A failing catalogue or provider must not break the report, so its errors are only sent to debugging.
     *
     * @return check[]
     */
    public static function get_status_checks(): array {
        $checks = self::get_general_checks(false);
        foreach (catalog_source::get_all() as $catalog) {
            if ($catalog->get('enabled')) {
                $checks = array_merge($checks, self::get_catalog_checks($catalog));
            }
        }
        return $checks;
    }

    /**
     * General checks, with those of "Share my courses" when it is on.
     *
     * @param bool $withcron Include the cron check of Moodle (only in the panel: the status report has it already)
     * @return check[]
     */
    public static function get_general_checks(bool $withcron = true): array {
        $checks = [new \local_tresipuntmarket\check\general\capabilities(), new \local_tresipuntmarket\check\general\cleanup()];
        // The origin side only matters once the site shares its courses.
        if (\local_tresipuntmarket\check\general\share::is_enabled()) {
            $checks[] = new \local_tresipuntmarket\check\general\share();
        }
        if ($withcron && class_exists('\tool_task\check\cronrunning')) {
            $checks[] = new \tool_task\check\cronrunning();
        }
        return $checks;
    }

    /**
     * Checks of a catalogue: connection, LTI tool, recent errors and those of its provider.
     *
     * @param catalog $catalog Catalogue
     * @return check[]
     */
    public static function get_catalog_checks(catalog $catalog): array {
        $checks = [
            new \local_tresipuntmarket\check\catalog\connection($catalog),
            new \local_tresipuntmarket\check\catalog\ltitool($catalog),
            new \local_tresipuntmarket\check\catalog\errors($catalog),
        ];
        try {
            foreach ($catalog->get_provider_instance()->get_status_checks() as $check) {
                if ($check instanceof check) {
                    $checks[] = $check;
                }
            }
        } catch (\Throwable $e) {
            debugging('Status checks of catalogue ' . $catalog->get('id') . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $checks;
    }
}
