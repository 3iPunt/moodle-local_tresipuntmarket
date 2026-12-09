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

namespace local_tresipuntmarket\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

use context_system;
use core_user;
use html_writer;
use local_tresipuntmarket\local\origin\client;
use local_tresipuntmarket\local\origin\client_manager;
use local_tresipuntmarket\output\origin\client_wizard;
use moodle_exception;

/**
 * Steps 1 and 2 of the wizard "New client" (Prov-Cliente-nuevo-1, -2): who it is, and its access. One form with a
 * header per step (step1 and step2, the fieldsets id_step1 and id_step2 that origin_client_wizard shows one at a time).
 * What it does is client_manager::create().
 *
 * Custom data:
 * - offercount (int): courses of the whole offer, for "Whole offer (24 courses)";
 * - defaultexpiry (int): months of Provider › Settings (client_manager::get_default_expiry());
 * - expirywarn (int): days before the expiry the warning goes;
 * - canpickuser (bool): the user can choose an existing user (it asks for moodle/site:config, and the search of users
 *   for moodle/user:viewalldetails), so "Use one that already exists" shows.
 *
 * The hidden formid is the id of single use of the form (single_use): the page sets it.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class origin_client_form extends \moodleform {
    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $c = 'local_tresipuntmarket';
        $default = (int)($this->_customdata['defaultexpiry'] ?? client::EXPIRY_DEFAULT);
        $warn = (int)($this->_customdata['expirywarn'] ?? client_manager::EXPIRYWARN_DEFAULT);
        $note = fn(string $name, string $text) => $mform->addElement(
            'static',
            $name,
            '',
            html_writer::span($text, 'tpm-panel-muted small')
        );
        // The wizard shows one step at a time: the headers are not folded.
        $mform->setDisableShortforms(true);
        $mform->addElement('hidden', 'formid');
        $mform->setType('formid', PARAM_ALPHANUM);

        // Step 1: who it is.
        $mform->addElement('header', 'step1', get_string('origin_wizard_step1', $c));
        $mform->addElement('text', 'name', get_string('origin_wizard_name', $c), ['maxlength' => 255]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('required'), 'required', null, 'client');
        $note('namehelp', get_string('origin_wizard_name_help', $c));

        $mform->addElement('text', 'url', get_string('origin_wizard_url', $c), ['maxlength' => 1333]);
        $mform->setType('url', PARAM_URL);
        $note('urlhelp', get_string('origin_wizard_url_help', $c));

        $mform->addElement('text', 'contact', get_string('origin_wizard_contact', $c), ['maxlength' => 255]);
        $mform->setType('contact', PARAM_TEXT);
        $note('contacthelp', get_string('origin_wizard_contact_help', $c));

        // Step 2: access.
        $mform->addElement('header', 'step2', get_string('origin_wizard_step2', $c));
        $mform->addElement(
            'radio',
            'usermode',
            get_string('origin_wizard_user', $c),
            get_string('origin_wizard_user_new', $c),
            client_manager::USERMODE_NEW
        );
        $note('usernewhelp', get_string('origin_wizard_user_new_help', $c));
        if (!empty($this->_customdata['canpickuser'])) {
            $mform->addElement(
                'radio',
                'usermode',
                '',
                get_string('origin_wizard_user_existing', $c),
                client_manager::USERMODE_EXISTING
            );
            $context = context_system::instance();
            $mform->addElement('autocomplete', 'userid', get_string('origin_wizard_user_choose', $c), [], [
                'ajax' => 'core_user/form_user_selector',
                'multiple' => false,
                'noselectionstring' => get_string('origin_wizard_user_none', $c),
                'valuehtmlcallback' => static function ($userid) use ($context): string {
                    $user = core_user::get_user((int)$userid);
                    return $user ? fullname($user, has_capability('moodle/site:viewfullnames', $context)) : '';
                },
            ]);
            $mform->setType('userid', PARAM_INT);
            $mform->hideIf('userid', 'usermode', 'neq', client_manager::USERMODE_EXISTING);
            $note('userexistinghelp', get_string('origin_wizard_user_existing_help', $c));
        }
        $mform->setDefault('usermode', client_manager::USERMODE_NEW);

        $options = [];
        foreach (client_wizard::EXPIRY_OPTIONS as $months) {
            $label = $months ? get_string('origin_expiry_months', $c, $months) : get_string('origin_expiry_never', $c);
            $options[$months] = $months === $default ? get_string('origin_wizard_expiry_default', $c, $label) : $label;
        }
        $mform->addElement('select', 'expirymonths', get_string('origin_wizard_expiry', $c), $options);
        $mform->setType('expirymonths', PARAM_INT);
        $mform->setDefault('expirymonths', $default);
        // The wizard rewrites this line with the date of the months chosen (data-region, origin_client_wizard).
        $help = client_wizard::expiry_help(client_wizard::EXPIRY_OPTIONS, $warn);
        $mform->addElement('static', 'expiryhelp', '', html_writer::span(
            $help[$default] ?? '',
            'tpm-panel-muted small',
            ['data-region' => 'tpm-origin-expiryhelp', 'aria-live' => 'polite']
        ));

        $mform->addElement(
            'advcheckbox',
            'iprestrict',
            get_string('origin_wizard_ip', $c),
            get_string('origin_wizard_ip_enable', $c)
        );
        $mform->addElement('text', 'iprestriction', get_string('origin_wizard_ip_address', $c), ['maxlength' => 255]);
        $mform->setType('iprestriction', PARAM_RAW_TRIMMED);
        $mform->hideIf('iprestriction', 'iprestrict', 'notchecked');
        $note('iphelp', get_string('origin_wizard_ip_help', $c));

        $mform->addElement(
            'radio',
            'scope',
            get_string('origin_scope_title', $c),
            get_string('origin_scope_all_count', $c, (int)($this->_customdata['offercount'] ?? 0)),
            client::SCOPE_ALL
        );
        $note('scopeallhelp', get_string('origin_wizard_scope_all_help', $c));
        $mform->addElement('radio', 'scope', '', get_string('origin_wizard_scope_selection', $c), client::SCOPE_SELECTION);
        $note('scopeselectionhelp', get_string('origin_wizard_scope_selection_help', $c));
        $mform->setDefault('scope', client::SCOPE_ALL);

        $mform->addElement('static', 'tokennote', '', html_writer::div(
            get_string('origin_wizard_tokennote', $c),
            'tpm-origin-note tpm-origin-note-warning',
            ['role' => 'note']
        ));

        $this->add_action_buttons(true, get_string('origin_wizard_submit', $c));
    }

    /**
     * The user chosen can be a service user; the IP is written when it is asked for.
     *
     * @param array $data Submitted data
     * @param array $files Files
     * @return array Errors
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $c = 'local_tresipuntmarket';
        if (trim((string)($data['name'] ?? '')) === '') {
            $errors['name'] = get_string('required');
        }
        if (($data['usermode'] ?? '') === client_manager::USERMODE_EXISTING) {
            $userid = (int)($data['userid'] ?? 0);
            if (!$userid) {
                $errors['userid'] = get_string('origin_wizard_user_required', $c);
            } else {
                try {
                    client_manager::require_allowed_user($userid);
                } catch (moodle_exception $e) {
                    $errors['userid'] = $e->getMessage();
                }
            }
        }
        if (!empty($data['iprestrict']) && trim((string)($data['iprestriction'] ?? '')) === '') {
            $errors['iprestriction'] = get_string('origin_client_invalidip', $c);
        }
        if (!in_array((int)($data['expirymonths'] ?? -1), client_wizard::EXPIRY_OPTIONS, true)) {
            $errors['expirymonths'] = get_string('required');
        }
        return $errors;
    }
}
