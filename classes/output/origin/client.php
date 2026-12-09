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
 * Record of a client (Prov-Cliente-acceso, -alcance, -lti and -actividad): its header with the state and the
 * actions, and four sections, one per page (?id=&section=).
 *
 * The token is never here: only its last four characters. Shape of $data:
 * - id (int), name (string), url (?string), contact (?string) and state (client::get_state());
 * - section (string): access, scope, lti or activity;
 * - urls (array): back (list), record (origin_client.php, the sections add id and section), action (where the
 *   actions post: suspend=<id>, reactivate=<id> or regenerate=<id> with sesskey, and the confirmations of revoke and
 *   renew), user (?, profile of the service user), audit (?, its changes in the audit: only with :managecatalogs) and
 *   editip (?, where "Change" of the IP goes);
 * - sesskey (string);
 * - access (array, section access): tokenhint (string, 4 characters), created (int), createdby (string), lastaccess
 *   (int, 0 for never), lastip (string), expires (int, 0 for none), iprestriction (string, '' for none), username
 *   (string), rolename (string) and usercreated (bool, the wizard created the user);
 * - scope (array, section scope): data of output/origin/client_scope, without clientid, actionurl and sesskey;
 * - lti (array, section lti): complete (bool), since (int, when it was completed), created (int, when the URL was
 *   made) and registrationurl (?string, only while pending);
 * - activity (array, section activity): lastaccess (int), lastip (string), launches30, learners30 and learnerstotal
 *   (?int, null without the standard log), weeks (array[], the last 8, each with start (int) and count (int)) and top
 *   (array[], the courses opened most in 30 days, each with name (string) and count (int));
 * - graceoptions and gracedefault (optional): for the confirmation of "Renew", see confirm;
 * - formid (string, optional): id of single use of the form of "Renew" (single_use::issue()), see confirm.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client implements named_templatable, renderable {
    /** @var string[] Sections of the record, in order. */
    public const SECTIONS = ['access', 'scope', 'lti', 'activity'];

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
        return 'local_tresipuntmarket/origin_client';
    }

    /**
     * URL as a string.
     *
     * @param string $key Key of $data['urls']
     * @param array $params Parameters to add
     * @return string
     */
    private function url(string $key, array $params = []): string {
        $url = $this->data['urls'][$key] ?? '';
        if ($url === '' || $url === null) {
            return '';
        }
        $url = $url instanceof moodle_url ? new moodle_url($url) : new moodle_url((string) $url);
        $url->params($params);
        return $url->out(false);
    }

    /**
     * Confirmation of revoke or renew, for data-confirm.
     *
     * @param string $type revoke or renew
     * @return string
     */
    private function confirm(string $type): string {
        $d = $this->data;
        return (new confirm([
            'type' => $type,
            'clientid' => (int) $d['id'],
            'clientname' => (string) $d['name'],
            'actionurl' => $this->url('action'),
            'cancelurl' => $this->url('record', ['id' => (int) $d['id']]),
            'sesskey' => (string) ($d['sesskey'] ?? ''),
            'graceoptions' => $d['graceoptions'] ?? confirm::GRACE_OPTIONS,
            'gracedefault' => $d['gracedefault'] ?? confirm::GRACE_DEFAULT,
            'formid' => (string) ($d['formid'] ?? ''),
        ]))->get_json();
    }

    /**
     * Section "Access": the token by its last characters, the IP, the service user.
     *
     * @return array
     */
    private function access(): array {
        $c = helper::COMPONENT;
        $a = (array) ($this->data['access'] ?? []);
        $expiry = helper::expiry((int) ($a['expires'] ?? 0));
        $lastaccess = (int) ($a['lastaccess'] ?? 0);
        $lastip = (string) ($a['lastip'] ?? '');
        $ip = (string) ($a['iprestriction'] ?? '');
        return [
            'tokenhint' => '••••' . (string) ($a['tokenhint'] ?? ''),
            'hastoken' => !empty($a['tokenhint']),
            'created' => get_string('origin_client_created_by', $c, (object) [
                'date' => helper::datetime((int) ($a['created'] ?? 0)),
                'user' => (string) ($a['createdby'] ?? ''),
            ]),
            'lastaccess' => $lastaccess && $lastip !== '' ? get_string('origin_client_lastaccess_from', $c, (object) [
                'when' => helper::ago($lastaccess),
                'ip' => $lastip,
            ]) : helper::ago($lastaccess),
            'expiry' => $expiry,
            'iptext' => $ip !== '' ? get_string('origin_client_ip_only', $c, $ip) : get_string('origin_client_ip_none', $c),
            'usertext' => get_string('origin_client_user_desc', $c, (object) [
                'user' => (string) ($a['username'] ?? ''),
                'role' => (string) ($a['rolename'] ?? ''),
            ]),
            'usercreated' => !empty($a['usercreated']),
            'userurl' => $this->url('user'),
            'editipurl' => $this->url('editip'),
        ];
    }

    /**
     * Section "LTI connection": pending with its URL, or active since a date.
     *
     * @return array
     */
    private function lti(): array {
        $c = helper::COMPONENT;
        $l = (array) ($this->data['lti'] ?? []);
        $complete = !empty($l['complete']);
        $name = (string) $this->data['name'];
        $url = (string) ($l['registrationurl'] ?? '');
        $copyable = null;
        if (!$complete && $url !== '') {
            $copyable = kit::copyable(
                'tpm-origin-lti-url-' . (int) $this->data['id'],
                get_string('origin_kit_registration', $c),
                $url,
                get_string('origin_lti_url_help', $c)
            );
        }
        $created = helper::date((int) ($l['created'] ?? 0));
        return [
            'complete' => $complete,
            'pending' => !$complete,
            'since' => $complete ? get_string('origin_lti_active_since', $c, helper::date((int) ($l['since'] ?? 0))) : '',
            'pendingtext' => get_string('origin_lti_pending_desc', $c, $created),
            'copyable' => $copyable,
            'regenerate' => [
                'title' => get_string('origin_lti_regenerate_title', $c, $name),
                'question' => get_string('origin_lti_regenerate_question', $c),
                'label' => get_string('origin_lti_regenerate', $c),
            ],
            'todotitle' => get_string('origin_kit_todo', $c, $name),
        ];
    }

    /**
     * Section "Activity": figures, launches by week and the courses opened most.
     *
     * @return array
     */
    private function activity(): array {
        $c = helper::COMPONENT;
        $a = (array) ($this->data['activity'] ?? []);
        $lastaccess = (int) ($a['lastaccess'] ?? 0);
        $lastip = (string) ($a['lastip'] ?? '');
        $nolog = get_string('origin_summary_fig_nolog', $c);
        $last30 = get_string('origin_summary_fig_last30', $c);
        $launches = isset($a['launches30']) ? (int) $a['launches30'] : null;
        $learners = isset($a['learners30']) ? (int) $a['learners30'] : null;
        $total = isset($a['learnerstotal']) ? (int) $a['learnerstotal'] : null;

        $weeks = [];
        $max = 1;
        foreach ($a['weeks'] ?? [] as $week) {
            $max = max($max, (int) ((array) $week)['count']);
        }
        $count = count($a['weeks'] ?? []);
        foreach (array_values($a['weeks'] ?? []) as $i => $week) {
            $week = (array) $week;
            $weeks[] = [
                'label' => userdate((int) $week['start'], get_string('strftimedateshort', 'langconfig')),
                'count' => (int) $week['count'],
                'percent' => (int) round((int) $week['count'] * 100 / $max),
                'recent' => $i >= $count - 4,
            ];
        }
        $top = [];
        foreach ($a['top'] ?? [] as $course) {
            $course = (array) $course;
            $top[] = ['name' => (string) $course['name'], 'count' => format_float((int) $course['count'], 0, true)];
        }

        return [
            'figures' => [
                ['label' => get_string('origin_clients_col_lastaccess', $c), 'value' => helper::ago($lastaccess),
                    'sub' => $lastip !== '' ? get_string('origin_client_from_ip', $c, $lastip) : ''],
                ['label' => get_string('origin_summary_fig_launches', $c), 'value' => helper::figure($launches),
                    'sub' => $launches === null ? $nolog : $last30],
                ['label' => get_string('origin_summary_fig_learners', $c), 'value' => helper::figure($learners),
                    'sub' => $learners === null ? $nolog : ($total === null ? $last30
                        : get_string('origin_client_learners_total', $c, format_float($total, 0, true)))],
            ],
            'weeks' => $weeks,
            'hasweeks' => !empty($weeks) && $launches !== null,
            'top' => $top,
            'hastop' => !empty($top),
            'nolog' => $launches === null,
            'auditurl' => $this->url('audit'),
        ];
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
        $id = (int) $d['id'];
        $name = (string) $d['name'];
        $state = in_array($d['state'] ?? '', helper::CLIENT_STATES) ? $d['state'] : 'active';
        $section = in_array($d['section'] ?? '', self::SECTIONS) ? $d['section'] : 'access';
        $sesskey = (string) ($d['sesskey'] ?? '');

        $sections = [];
        foreach (self::SECTIONS as $key) {
            $sections[] = [
                'id' => $key,
                'label' => get_string('origin_client_section_' . $key, $c),
                'url' => $this->url('record', ['id' => $id, 'section' => $key]),
                'active' => $key === $section,
            ];
        }

        $subtitle = array_filter([helper::domain($d['url'] ?? ''), trim((string) ($d['contact'] ?? ''))]);
        $context = [
            'id' => $id,
            'name' => $name,
            'subtitle' => implode(' · ', $subtitle),
            'badge' => helper::badge($state),
            'state' => $state,
            'revoked' => $state === 'revoked',
            'canrenew' => $state !== 'revoked',
            'cansuspend' => in_array($state, ['active', 'pending']),
            'canreactivate' => $state === 'suspended',
            'canrevoke' => $state !== 'revoked',
            'renewconfirm' => $state !== 'revoked' ? $this->confirm('renew') : '',
            'revokeconfirm' => $state !== 'revoked' ? $this->confirm('revoke') : '',
            'renewurl' => $this->url('record', ['id' => $id, 'confirm' => 'renew']),
            'revokeurl' => $this->url('record', ['id' => $id, 'confirm' => 'revoke']),
            'suspendask' => [
                'title' => get_string('origin_client_suspend_title', $c, $name),
                'question' => get_string('origin_client_suspend_question', $c),
                'label' => get_string('origin_client_suspend', $c),
            ],
            'backurl' => $this->url('back'),
            'actionurl' => $this->url('action'),
            'sesskey' => $sesskey,
            'sections' => $sections,
            'isaccess' => $section === 'access',
            'isscope' => $section === 'scope',
            'islti' => $section === 'lti',
            'isactivity' => $section === 'activity',
        ];
        if ($section === 'access') {
            $context['access'] = $this->access();
        } else if ($section === 'scope') {
            $scope = (array) ($d['scope'] ?? []) + [
                'clientid' => $id,
                'actionurl' => $this->url('action'),
                'cancelurl' => $this->url('record', ['id' => $id, 'section' => 'scope']),
                'sesskey' => $sesskey,
            ];
            $context['scope'] = (new client_scope($scope))->export_for_template($output);
        } else if ($section === 'lti') {
            $context['lti'] = $this->lti();
        } else {
            $context['activity'] = $this->activity();
        }
        return $context;
    }
}
