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

use context_system;
use moodle_url;

/**
 * What the events of "Prepare this site" and "Review and repair" (site_prepared, site_repaired) share.
 *
 * They are logged in the system context, with each step and how it ended in other[steps]. The changes of settings of
 * the core are, besides, in the config changes report of Moodle (add_to_config_log()).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait site_event_trait {
    /**
     * Create the event of a run of site_setup.
     *
     * @param setup_result $result Result of the run
     * @return self
     */
    public static function create_from_result(setup_result $result): self {
        $steps = [];
        foreach ($result->get_steps() as $step) {
            $steps[$step->get_id()] = $step->get_status();
        }
        return self::create(['context' => context_system::instance(), 'other' => ['steps' => $steps]]);
    }

    /**
     * Event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Check the event data.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['steps']) || !is_array($this->other['steps'])) {
            throw new \coding_exception('The steps must be set in other[steps].');
        }
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        $class = static::class;
        return get_string('event_' . substr($class, strrpos($class, '\\') + 1), 'local_tresipuntmarket');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' " . static::DESCRIPTION . ' this site as a catalogue provider.';
    }

    /**
     * Summary of the provider.
     *
     * @return moodle_url
     */
    public function get_url() {
        return new moodle_url('/local/tresipuntmarket/panel/origin.php');
    }

    /**
     * Nothing in "other" is mapped on restore.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
