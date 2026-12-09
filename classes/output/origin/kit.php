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

namespace local_tresipuntmarket\output\origin;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use moodle_url;

/**
 * Kit for the client (Prov-Kit-bloque, Prov-Kit, Prov-Movil-kit, Prov-Kit-oscuro): the address of this site, the
 * token and the LTI registration URL, each with "Copy", the steps the client has to follow and "Copy everything".
 *
 * The token is only drawn here, in the response of the POST that creates it (the wizard or "Renew"): it is never
 * kept, logged nor put in a URL. Shape of $data (client_kit::export_for_template() of the backend):
 * - clientname (string);
 * - siteurl (string): address of this site;
 * - token (string): the whole token, only in memory;
 * - registrationurl (?string): LTI registration URL, null when the registration is complete (after "Renew");
 * - clienturl (string|moodle_url): record of the client;
 * - copyall (string, optional): data and instructions in plain text, client_kit::get_copy_all_text(); without it,
 *   get_copy_all_text() of this class.
 * client_kit::export_for_template() gives siteurl, token, registrationurl ('' when complete), clientname and copyall.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class kit implements named_templatable, renderable {
    /** @var array Data, see the class comment. */
    private array $data;

    /**
     * Constructor.
     *
     * @param array $data Data, see the class comment
     */
    public function __construct(array $data) {
        $this->data = $data;
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/origin_kit';
    }

    /**
     * Context of a field with "Copy" (local_tresipuntmarket/origin_copyable).
     *
     * @param string $id Id of the element with the value, unique in the page
     * @param string $label Label
     * @param string $value Value
     * @param string $help Help under the value, '' for none
     * @param bool $secret Whether it is only shown now (the token)
     * @return array
     */
    public static function copyable(
        string $id,
        string $label,
        string $value,
        string $help = '',
        bool $secret = false
    ): array {
        $c = helper::COMPONENT;
        return [
            'id' => $id,
            'label' => $label,
            'value' => $value,
            'help' => $help,
            'secret' => $secret,
            'copylabel' => get_string('origin_kit_copy_label', $c, $label),
            'copiedmessage' => get_string('origin_kit_copied_message', $c, $label),
        ];
    }

    /**
     * Steps the client has to follow.
     *
     * @return array[] Each with n, title and text
     */
    private function steps(): array {
        $keys = empty($this->data['registrationurl']) ? ['token', 'test'] : ['tool', 'catalog', 'test'];
        $steps = [];
        foreach ($keys as $i => $key) {
            $steps[] = [
                'n' => $i + 1,
                'title' => get_string('origin_kit_step_' . $key, helper::COMPONENT),
                'text' => get_string('origin_kit_step_' . $key . '_desc', helper::COMPONENT),
            ];
        }
        return $steps;
    }

    /**
     * Data and instructions in plain text, for "Copy everything", in the language of whoever creates the kit.
     *
     * @return string
     */
    public function get_copy_all_text(): string {
        $c = helper::COMPONENT;
        $d = $this->data;
        $lines = [get_string('origin_kit_data', $c, (string) ($d['clientname'] ?? '')), ''];
        $lines[] = get_string('origin_kit_siteurl', $c) . ': ' . ($d['siteurl'] ?? '');
        $lines[] = get_string('origin_kit_token', $c) . ': ' . ($d['token'] ?? '');
        if (!empty($d['registrationurl'])) {
            $lines[] = get_string('origin_kit_registration', $c) . ': ' . $d['registrationurl'];
        }
        $lines[] = '';
        $lines[] = get_string('origin_kit_todo', $c, (string) ($d['clientname'] ?? ''));
        foreach ($this->steps() as $step) {
            $lines[] = $step['n'] . '. ' . $step['title'] . ': ' . $step['text'];
        }
        return implode("\n", $lines);
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $c = helper::COMPONENT;
        $d = $this->data;
        $name = (string) ($d['clientname'] ?? '');
        $token = (string) ($d['token'] ?? '');
        $uniqid = 'tpm-origin-kit-' . random_string(6);

        $fields = [
            self::copyable($uniqid . '-site', get_string('origin_kit_siteurl', $c), (string) ($d['siteurl'] ?? '')),
            self::copyable(
                $uniqid . '-token',
                get_string('origin_kit_token', $c),
                $token,
                get_string('origin_kit_token_help', $c, \core_text::substr($token, -4)),
                true
            ),
        ];
        if (!empty($d['registrationurl'])) {
            $fields[] = self::copyable(
                $uniqid . '-lti',
                get_string('origin_kit_registration', $c),
                (string) $d['registrationurl'],
                get_string('origin_kit_registration_help', $c)
            );
        }
        $clienturl = $d['clienturl'] ?? '';

        return [
            'uniqid' => $uniqid,
            'clientname' => $name,
            'renew' => empty($d['registrationurl']),
            'alert' => get_string('origin_kit_onlynow', $c, $name),
            'datatitle' => get_string('origin_kit_data', $c, $name),
            'fields' => $fields,
            'todotitle' => get_string('origin_kit_todo', $c, $name),
            'steps' => $this->steps(),
            'copyall' => (string) ($d['copyall'] ?? '') ?: $this->get_copy_all_text(),
            'clienturl' => $clienturl instanceof moodle_url ? $clienturl->out(false) : (string) $clienturl,
        ];
    }
}
