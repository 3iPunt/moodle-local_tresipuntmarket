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

namespace local_tresipuntmarket\check\catalog;

use action_link;
use core\check\result;
use local_tresipuntmarket\check\base;
use moodle_url;
use stdClass;

/**
 * Check: the LTI tool of a catalogue exists, is an active LTI 1.3 site tool and has what the launch and the
 * grades need (initiate login URL, keys, redirection URI and grade service).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ltitool extends base {
    /** @var string Problem: the catalogue has no tool. */
    public const PROBLEM_NONE = 'none';

    /** @var string Problem: the tool was deleted. */
    public const PROBLEM_MISSING = 'missing';

    /** @var string Problem: not an LTI 1.3 site tool. */
    public const PROBLEM_TYPE = 'type';

    /** @var string Problem: the tool is pending or rejected. */
    public const PROBLEM_STATE = 'state';

    /** @var string Problem: fields of the tool are empty. */
    public const PROBLEM_INCOMPLETE = 'incomplete';

    /** @var stdClass|null|false Tool of the catalogue (false = not read yet). */
    private $tool = false;

    /** @var array Configuration of the tool. */
    private array $toolconfig = [];

    /** @var string[] Empty fields of the tool. */
    private array $missing = [];

    /**
     * Link to fix it: the tool when it exists, otherwise the catalogue form to choose one.
     *
     * @return action_link|null
     */
    public function get_action_link(): ?action_link {
        $tool = $this->get_tool();
        if ($tool && $this->get_problem() !== self::PROBLEM_TYPE) {
            $url = new moodle_url(
                '/mod/lti/typessettings.php',
                ['action' => 'update', 'id' => $tool->id, 'sesskey' => sesskey(), 'returnto' => 'toolconfigure']
            );
        } else {
            $url = new moodle_url('/local/tresipuntmarket/panel/catalog.php', ['id' => $this->catalog->get('id')]);
        }
        return new action_link($url, get_string('panel_fix', 'local_tresipuntmarket'));
    }

    /**
     * Tool of the catalogue.
     *
     * @return stdClass|null
     */
    private function get_tool(): ?stdClass {
        global $DB, $CFG;
        if ($this->tool === false) {
            require_once($CFG->dirroot . '/mod/lti/locallib.php');
            $typeid = (int)$this->catalog->get('ltitypeid');
            $this->tool = $typeid ? ($DB->get_record('lti_types', ['id' => $typeid]) ?: null) : null;
            $this->toolconfig = $this->tool ? lti_get_type_config($this->tool->id) : [];
        }
        return $this->tool;
    }

    /**
     * Main problem of the tool, or empty when it can be used.
     *
     * @return string One of the PROBLEM_* constants, or ''
     */
    public function get_problem(): string {
        if (!(int)$this->catalog->get('ltitypeid')) {
            return self::PROBLEM_NONE;
        }
        $tool = $this->get_tool();
        if (!$tool) {
            return self::PROBLEM_MISSING;
        }
        if ($tool->ltiversion !== LTI_VERSION_1P3 || (int)$tool->course !== (int)SITEID) {
            return self::PROBLEM_TYPE;
        }
        if ((int)$tool->state !== LTI_TOOL_STATE_CONFIGURED) {
            return self::PROBLEM_STATE;
        }
        return $this->get_missing() ? self::PROBLEM_INCOMPLETE : '';
    }

    /**
     * Empty fields the provider has to give, keyed by the name of the field in the tool.
     *
     * @return string[]
     */
    public function get_missing(): array {
        $tool = $this->get_tool();
        if (!$tool) {
            return [];
        }
        $config = $this->toolconfig;
        $missing = [];
        if (trim((string)$tool->baseurl) === '') {
            $missing['toolurl'] = get_string('toolurl', 'lti');
        }
        if (trim((string)($config['initiatelogin'] ?? '')) === '') {
            $missing['initiatelogin'] = get_string('initiatelogin', 'lti');
        }
        $keytype = $config['keytype'] ?? LTI_JWK_KEYSET;
        $keyfield = $keytype === LTI_RSA_KEY ? 'publickey' : 'publickeyset';
        if (trim((string)($config[$keyfield] ?? '')) === '') {
            $missing['keys'] = get_string($keyfield, 'lti');
        }
        if (trim((string)($config['redirectionuris'] ?? '')) === '') {
            $missing['redirectionuris'] = get_string('redirectionuris', 'lti');
        }
        return $missing;
    }

    /**
     * Whether the tool sends grades back (grade service on and grades accepted).
     *
     * @return bool
     */
    public function sends_grades(): bool {
        $config = $this->toolconfig;
        if (isset($config['acceptgrades']) && (int)$config['acceptgrades'] === LTI_SETTING_NEVER) {
            return false;
        }
        return !empty($config['ltiservice_gradesynchronization']);
    }

    /**
     * Works out the result.
     *
     * @return result
     */
    protected function compute_result(): result {
        $problem = $this->get_problem();
        $tool = $this->get_tool();
        $toolname = $tool ? format_string($tool->name) : '';
        switch ($problem) {
            case self::PROBLEM_NONE:
                return new result(result::ERROR, get_string('check_ltitool_none', 'local_tresipuntmarket'), $this->get_help());
            case self::PROBLEM_MISSING:
                return new result(result::ERROR, get_string('check_ltitool_missing', 'local_tresipuntmarket'), $this->get_help());
            case self::PROBLEM_TYPE:
                return new result(
                    result::ERROR,
                    get_string('check_ltitool_type', 'local_tresipuntmarket', $toolname),
                    $this->get_help()
                );
            case self::PROBLEM_STATE:
                return new result(
                    result::ERROR,
                    get_string('check_ltitool_state', 'local_tresipuntmarket', $toolname),
                    $this->get_help()
                );
            case self::PROBLEM_INCOMPLETE:
                $a = (object)['tool' => $toolname, 'fields' => implode(', ', $this->get_missing())];
                $key = $this->sends_grades() ? 'check_ltitool_incomplete' : 'check_ltitool_incomplete_grades';
                return new result(result::ERROR, get_string($key, 'local_tresipuntmarket', $a), $this->get_help());
        }
        if (!$this->sends_grades()) {
            return new result(
                result::WARNING,
                get_string('check_ltitool_nogrades', 'local_tresipuntmarket', $toolname),
                $this->get_help()
            );
        }
        return new result(result::OK, get_string('check_ltitool_ok', 'local_tresipuntmarket', $toolname));
    }

    /**
     * Title of the check when it has a problem.
     *
     * @return string
     */
    public function get_problem_title(): string {
        switch ($this->get_problem()) {
            case self::PROBLEM_NONE:
                $key = 'check_ltitool_problem_none';
                break;
            case self::PROBLEM_INCOMPLETE:
                $key = 'check_ltitool_problem';
                break;
            case '':
                // Usable, but it does not send the grades back.
                $key = 'check_ltitool_problem_grades';
                break;
            default:
                $key = 'check_ltitool_problem_unusable';
        }
        return get_string($key, 'local_tresipuntmarket');
    }

    /**
     * Help to fix the check: the drawing of which value goes from one site to the other.
     *
     * @return string
     */
    public function get_help(): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('local_tresipuntmarket/panel_lti_help', $this->get_help_context());
    }

    /**
     * Context of the LTI help.
     *
     * @return array
     */
    public function get_help_context(): array {
        $tool = $this->get_tool();
        $problem = $this->get_problem();
        $missing = $this->get_missing();
        $catalogname = format_string($this->catalog->get('name'));
        $toolname = $tool ? format_string($tool->name) : $catalogname;
        $keytype = $this->toolconfig['keytype'] ?? LTI_JWK_KEYSET;

        $row = function (string $label, bool $tocampus, bool $missing): array {
            return ['label' => $label, 'tocampus' => $tocampus, 'toprovider' => !$tocampus, 'missing' => $missing];
        };
        $fromprovider = [
            $row(get_string('toolurl', 'lti'), true, isset($missing['toolurl'])),
            $row(get_string('initiatelogin', 'lti'), true, isset($missing['initiatelogin'])),
            $row(get_string($keytype === LTI_RSA_KEY ? 'publickey' : 'publickeyset', 'lti'), true, isset($missing['keys'])),
            $row(get_string('redirectionuris', 'lti'), true, isset($missing['redirectionuris'])),
        ];
        $fromcampus = [
            $row(get_string('tooldetailsplatformid', 'lti'), false, false),
            $row(get_string('clientidadmin', 'lti'), false, false),
            $row(get_string('tooldetailsdeploymentid', 'lti'), false, false),
        ];
        $notool = in_array($problem, [self::PROBLEM_NONE, self::PROBLEM_MISSING, self::PROBLEM_TYPE], true);
        return [
            'catalogname' => $catalogname,
            'toolname' => $toolname,
            'notool' => $notool,
            'hastool' => !$notool,
            'fromprovider' => $fromprovider,
            'fromcampus' => $fromcampus,
            'gradesok' => $tool && $this->sends_grades(),
            'gradesoff' => $tool && !$this->sends_grades(),
            'statepending' => $problem === self::PROBLEM_STATE,
            'toolsurl' => (new moodle_url('/mod/lti/toolconfigure.php'))->out(false),
            'formurl' => (new moodle_url(
                '/local/tresipuntmarket/panel/catalog.php',
                ['id' => $this->catalog->get('id')]
            ))->out(false),
        ];
    }
}
