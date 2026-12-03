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

namespace local_tresipuntmarket\check\general;

use action_link;
use context_system;
use core\check\result;
use local_tresipuntmarket\check\base;
use local_tresipuntmarket\output\panel\catalog_source;
use moodle_url;

/**
 * Check: some role can use the catalogues (view) and import from them (manage).
 *
 * Site administrators can always; this tells whether anyone else can. In Workplace it is a warning,
 * because tenant administrators need these permissions in the category of their tenant.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class capabilities extends base {
    /** @var string[] Capabilities someone besides the administrators needs. */
    private const CAPABILITIES = ['local/tresipuntmarket:view', 'local/tresipuntmarket:manage'];

    /**
     * Link to define the roles.
     *
     * @return action_link|null
     */
    public function get_action_link(): ?action_link {
        return new action_link(
            new moodle_url('/admin/roles/manage.php'),
            get_string('panel_fix_roles', 'local_tresipuntmarket')
        );
    }

    /**
     * Works out the result.
     *
     * @return result
     */
    protected function compute_result(): result {
        $missing = [];
        foreach (self::CAPABILITIES as $capability) {
            if (!$this->get_roles_with($capability)) {
                $missing[] = $capability;
            }
        }
        if (!$missing) {
            return new result(result::OK, get_string('check_capabilities_ok', 'local_tresipuntmarket'));
        }
        $status = catalog_source::is_workplace() ? result::WARNING : result::INFO;
        return new result(
            $status,
            get_string('check_capabilities_missing', 'local_tresipuntmarket', implode(', ', $missing)),
            $this->get_help()
        );
    }

    /**
     * Roles that allow a capability in their definition.
     *
     * @param string $capability Capability name
     * @return int[] Role ids
     */
    private function get_roles_with(string $capability): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            'role_capabilities',
            'roleid',
            'capability = :capability AND permission = :allow AND contextid = :contextid',
            ['capability' => $capability, 'allow' => CAP_ALLOW, 'contextid' => context_system::instance()->id]
        ));
    }

    /**
     * Title of the check when it has a problem.
     *
     * @return string
     */
    public function get_problem_title(): string {
        return get_string('check_capabilities_problem', 'local_tresipuntmarket');
    }

    /**
     * Help to fix the check.
     *
     * @return string
     */
    public function get_help(): string {
        $key = catalog_source::is_workplace() ? 'check_capabilities_help_workplace' : 'check_capabilities_help';
        return get_string($key, 'local_tresipuntmarket');
    }
}
