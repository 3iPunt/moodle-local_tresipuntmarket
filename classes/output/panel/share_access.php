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

namespace local_tresipuntmarket\output\panel;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use local_tresipuntmarket\check\general\share;
use moodle_url;

/**
 * "Access of other sites" in the "Share my courses" settings (V2-Ajustes): one token of the origin service per
 * client site, with the links to create them, the tokens of this service and the next phases.
 *
 * The token form of Moodle reads its fields from the submitted data only, so the service cannot come chosen in the
 * link: the text names it. The token page of Moodle is a report that ignores the service in the link, so the tokens of
 * this service are listed here, without their value, each with the link to revoke it on that page.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class share_access implements named_templatable, renderable {
    /** @var int Tokens listed; the rest are on the token page of Moodle. */
    public const TOKENS_MAX = 50;

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/panel_share_access';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_tresipuntmarket';
        $service = share::get_service();
        $servicename = $service ? format_string($service->name) : get_string('pluginname', $component);
        return [
            'text' => get_string('share_access_desc', $component, (object)[
                'service' => $servicename,
                'capability' => share::CAPABILITY,
            ]),
            'createurl' => (new moodle_url('/admin/webservice/tokens.php', ['action' => 'create']))->out(false),
            'tokensurl' => (new moodle_url('/admin/webservice/tokens.php'))->out(false),
        ] + $this->export_tokens($service ? (int)$service->id : 0);
    }

    /**
     * Permanent tokens of the origin service, newest first. The value of the token is never read.
     *
     * @param int $serviceid Origin service, 0 if it is missing
     * @return array tokens (rows), hastokens and tokensmore
     */
    private function export_tokens(int $serviceid): array {
        global $DB;
        if (!$serviceid) {
            return ['tokens' => [], 'hastokens' => false, 'tokensmore' => false];
        }
        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $records = $DB->get_records_sql(
            "SELECT t.id, t.name, t.timecreated, t.lastaccess, t.validuntil, t.userid, {$userfields}
               FROM {external_tokens} t
               JOIN {user} u ON u.id = t.userid
              WHERE t.externalserviceid = :serviceid AND t.tokentype = :tokentype
           ORDER BY t.timecreated DESC, t.id DESC",
            ['serviceid' => $serviceid, 'tokentype' => EXTERNAL_TOKEN_PERMANENT],
            0,
            self::TOKENS_MAX + 1
        );
        $more = count($records) > self::TOKENS_MAX;
        $records = array_slice($records, 0, self::TOKENS_MAX);
        $component = 'local_tresipuntmarket';
        $now = time();
        $format = get_string('strftimedatetimeshort', 'langconfig');
        $tokens = [];
        foreach ($records as $record) {
            $expired = $record->validuntil && $record->validuntil < $now;
            $tokens[] = [
                'name' => format_string((string)$record->name),
                'user' => fullname($record),
                'userurl' => (new moodle_url('/user/profile.php', ['id' => $record->userid]))->out(false),
                'created' => get_string('share_tokens_created', $component, userdate($record->timecreated, $format)),
                'lastaccess' => $record->lastaccess ? userdate($record->lastaccess, $format) : get_string('never'),
                'validuntil' => $record->validuntil ? userdate($record->validuntil, $format)
                    : get_string('share_tokens_noexpiry', $component),
                'expired' => (bool)$expired,
                'revokeurl' => (new moodle_url('/admin/webservice/tokens.php', ['action' => 'delete', 'tokenid' => $record->id]))
                    ->out(false),
            ];
        }
        return ['tokens' => $tokens, 'hastokens' => (bool)$tokens, 'tokensmore' => $more];
    }
}
