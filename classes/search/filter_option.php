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

namespace local_tresipuntmarket\search;

/**
 * Filter option value object.
 *
 * Represents a single selectable option in a filter.
 *
 * Example:
 *  - value: "en"
 *  - label: "English"
 *  - selected: true
 *
 * IMPORTANT:
 * Values are always strings to keep consistency with HTTP, JS and Mustache.
 *
 * @package    local_tresipuntmarket
 * @copyright  2025 3ipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class filter_option {
    /**
     * @var string Option value (used in requests).
     */
    protected string $value;

    /**
     * @var string Human-readable label.
     */
    protected string $label;

    /**
     * @var bool Whether this option is currently selected.
     */
    protected bool $selected;

    /**
     * Constructor.
     *
     * @param string $value
     * @param string $label
     * @param bool $selected
     */
    public function __construct(string $value, string $label, bool $selected = false) {
        $this->value = $value;
        $this->label = $label;
        $this->selected = $selected;
    }

    /**
     * Get option value.
     *
     * @return string
     */
    public function get_value(): string {
        return $this->value;
    }

    /**
     * Get option label.
     *
     * @return string
     */
    public function get_label(): string {
        return $this->label;
    }

    /**
     * Whether this option is selected.
     *
     * @return bool
     */
    public function is_selected(): bool {
        return $this->selected;
    }

    /**
     * Mark option as selected or not.
     *
     * @param bool $selected
     * @return self
     */
    public function set_selected(bool $selected): self {
        $this->selected = $selected;
        return $this;
    }

    /**
     * Export as plain array (Mustache / WebService safe).
     *
     * @return array{
     *   value: string,
     *   label: string,
     *   selected: bool
     * }
     */
    public function to_array(): array {
        return [
            'value'    => $this->value,
            'label'    => $this->label,
            'selected' => $this->selected,
        ];
    }
}
