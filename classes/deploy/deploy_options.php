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

namespace local_tresipuntmarket\deploy;

use core_course_category;
use moodle_exception;

defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once($CFG->dirroot . '/course/lib.php');


/**
 * Deployment options value object.
 *
 * This class validates:
 * - Input contract (type, required fields, consistency)
 * - Moodle state (category exists, format exists)
 *
 * It intentionally performs Moodle-aware validation.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deploy_options {
    /** @var int Destination course category id */
    private int $categoryid;

    /** @var string Deployment type (single|multi) */
    private string $type;

    /** @var string|null Course format (only for multi) */
    private ?string $format;

    /**
     * Constructor.
     *
     * @param int         $categoryid Destination category id
     * @param string      $type       Deployment type: single|multi
     * @param string|null $format     Course format (required for multi)
     *
     * @throws moodle_exception If any validation fails
     */
    public function __construct(int $categoryid, string $type, ?string $format = null) {

        if ($categoryid <= 0) {
            throw new moodle_exception('nocategory', 'local_tresipuntmarket');
        }

        // Category must exist.
        try {
            core_course_category::get($categoryid);
        } catch (\Throwable $e) {
            throw new moodle_exception('invalidcategory', 'local_tresipuntmarket');
        }

        if (!in_array($type, ['single', 'multi'], true)) {
            throw new moodle_exception('invalidtype', 'local_tresipuntmarket');
        }

        if ($type === 'single') {
            // Single deployments do not accept a format.
            $format = null;
        }

        if ($type === 'multi') {
            if (empty($format)) {
                throw new moodle_exception('missingformat', 'local_tresipuntmarket');
            }

            // The web service takes any format name: only the ones the administrator allows are accepted here.
            if (!in_array($format, self::get_allowed_formats(), true)) {
                throw new moodle_exception('invalidformat', 'local_tresipuntmarket');
            }
        }

        $this->categoryid = $categoryid;
        $this->type = $type;
        $this->format = $format;
    }

    /**
     * Course formats a multi-activity deployment can use.
     *
     * The ones selected in the "import_formats" setting ("topics" if none is) that are enabled in the site.
     * "singleactivity" is never valid here: a multi-activity course needs sections.
     *
     * @return string[] Format names
     * @throws \dml_exception
     */
    public static function get_allowed_formats(): array {
        $setting = get_config('local_tresipuntmarket', 'import_formats');
        // Same default as the import form (classes/form/import_form.php).
        $selected = !empty($setting) ? explode(',', $setting) : ['topics'];

        $enabled = get_sorted_course_formats(true);

        return array_values(array_filter(
            $selected,
            static fn(string $format): bool => $format !== 'singleactivity' && in_array($format, $enabled, true)
        ));
    }

    /**
     * Get destination category id.
     *
     * @return int
     */
    public function get_categoryid(): int {
        return $this->categoryid;
    }

    /**
     * Get deployment type.
     *
     * @return string single|multi
     */
    public function get_type(): string {
        return $this->type;
    }

    /**
     * Check if deployment type is single.
     *
     * @return bool
     */
    public function is_single(): bool {
        return $this->type === 'single';
    }

    /**
     * Check if deployment type is multi.
     *
     * @return bool
     */
    public function is_multi(): bool {
        return $this->type === 'multi';
    }

    /**
     * Get course format.
     *
     * @return string|null
     */
    public function get_format(): ?string {
        return $this->format;
    }
}
