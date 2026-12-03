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
use core\check\result;
use local_tresipuntmarket\local\catalog\catalog;

/**
 * Check of tresipuntmarket: general or about one catalogue.
 *
 * Besides the result of the Check API, each check can give a help in plain words that the Health tab of the
 * panel shows under "How to fix it".
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends check {
    /** @var catalog|null Catalogue the check is about, null for the general ones. */
    protected ?catalog $catalog;

    /** @var result|null Result, worked out once. */
    private ?result $result = null;

    /**
     * Constructor.
     *
     * @param catalog|null $catalog Catalogue the check is about, null for a general check
     */
    public function __construct(?catalog $catalog = null) {
        $this->catalog = $catalog;
        $this->component = 'local_tresipuntmarket';
    }

    /**
     * Short name of the check, without namespace.
     *
     * @return string
     */
    protected function get_short_name(): string {
        $parts = explode('\\', static::class);
        return end($parts);
    }

    /**
     * Id of the check, unique in the plugin: catalogue checks carry the catalogue id.
     *
     * @return string
     */
    public function get_id(): string {
        $prefix = $this->catalog ? 'catalog' . $this->catalog->get('id') . '_' : '';
        return $prefix . $this->get_short_name();
    }

    /**
     * Name of the check, with the name of its catalogue.
     *
     * @return string
     */
    public function get_name(): string {
        $catalogname = $this->catalog ? format_string($this->catalog->get('name')) : '';
        return get_string('check_' . $this->get_short_name(), 'local_tresipuntmarket', $catalogname);
    }

    /**
     * Catalogue the check is about.
     *
     * @return catalog|null
     */
    public function get_catalog(): ?catalog {
        return $this->catalog;
    }

    /**
     * Result of the check, worked out once per request.
     *
     * @return result
     */
    final public function get_result(): result {
        if ($this->result === null) {
            $this->result = $this->compute_result();
        }
        return $this->result;
    }

    /**
     * Works out the result of the check.
     *
     * @return result
     */
    abstract protected function compute_result(): result;

    /**
     * Title of the check when it has a problem, in the Health tab: the problem, not the thing checked.
     *
     * @return string
     */
    public function get_problem_title(): string {
        return $this->get_name();
    }

    /**
     * What the panel says under the title of a check with a problem. By default, the summary of its result, the one
     * Reports > System status shows.
     *
     * @return string HTML
     */
    public function get_problem_summary(): string {
        return (string)$this->get_result()->get_summary();
    }

    /**
     * Help to fix the check, in HTML. Empty when there is nothing to explain.
     *
     * @return string
     */
    public function get_help(): string {
        return '';
    }
}
