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
 * Confirmation to revoke the access of a client or to renew its token (Prov-Confirmar-revocar,
 * Prov-Confirmar-renovar).
 *
 * A plain form that posts to the page of the client, so the new kit of "Renew" is drawn in the response of that
 * POST (never after a redirection). The same context works as the body of a core/modal (origin_confirm opens it from
 * the list or the record, reading it from data-confirm, see get_json()) and as the content of a page without
 * JavaScript.
 *
 * Shape of $data:
 * - type (string): revoke or renew;
 * - clientid (int) and clientname (string);
 * - actionurl (string|moodle_url): where it posts, with action=revoke or action=renew, id and sesskey; revoke adds
 *   confirmname (the name typed), renew adds gracemode (later or now) and gracedays;
 * - cancelurl (string|moodle_url): back, for the page without JavaScript;
 * - sesskey (string);
 * - graceoptions (int[], renew): days the current token keeps working, without 0 ("Right now" is the other option);
 *   client_manager::RENEW_GRACE_OPTIONS by default [1, 7, 15, 30];
 * - gracedefault (int, renew): the one chosen, 7 by default (Decision 7);
 * - formid (string, renew): id of single use of the form (single_use::issue()), so reloading the response that draws
 *   the kit does not renew the token again.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class confirm implements named_templatable, renderable {
    /** @var int[] Days of grace offered when renewing, besides "Right now". */
    public const GRACE_OPTIONS = [1, 7, 15, 30];

    /** @var int Days of grace chosen by default (Decision 7). */
    public const GRACE_DEFAULT = 7;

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
        return 'local_tresipuntmarket/origin_confirm_' . $this->type();
    }

    /**
     * Type of confirmation.
     *
     * @return string revoke or renew
     */
    public function type(): string {
        return ($this->data['type'] ?? '') === 'renew' ? 'renew' : 'revoke';
    }

    /**
     * Context without a renderer.
     *
     * @return array
     */
    public function export(): array {
        $c = helper::COMPONENT;
        $d = $this->data;
        $type = $this->type();
        $name = (string) ($d['clientname'] ?? '');
        $id = (int) ($d['clientid'] ?? 0);
        $url = fn($u) => $u instanceof moodle_url ? $u->out(false) : (string) $u;

        $context = [
            'type' => $type,
            'uniqid' => 'tpm-origin-' . $type . '-' . $id,
            'clientid' => $id,
            'clientname' => $name,
            'title' => get_string('origin_confirm_' . $type . '_title', $c, $name),
            'actionurl' => $url($d['actionurl'] ?? ''),
            'cancelurl' => $url($d['cancelurl'] ?? ''),
            'sesskey' => (string) ($d['sesskey'] ?? ''),
        ];
        if ($type === 'revoke') {
            $context['typehint'] = get_string('origin_confirm_revoke_type', $c, $name);
            return $context;
        }

        $context['formid'] = (string) ($d['formid'] ?? '');
        $options = array_values(array_filter(array_map('intval', $d['graceoptions'] ?? self::GRACE_OPTIONS)));
        $default = (int) ($d['gracedefault'] ?? self::GRACE_DEFAULT);
        if (!in_array($default, $options)) {
            $default = $options[0] ?? self::GRACE_DEFAULT;
        }
        $context['graceoptions'] = array_map(fn($days) => [
            'value' => $days,
            'label' => $days === 1 ? get_string('origin_confirm_renew_day', $c)
                : get_string('origin_confirm_renew_days', $c, $days),
            'selected' => $days === $default,
        ], $options);
        return $context;
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return $this->export();
    }

    /**
     * The context as JSON, for the data-confirm attribute of the button that opens it in a modal.
     *
     * @return string
     */
    public function get_json(): string {
        return helper::json($this->export());
    }
}
