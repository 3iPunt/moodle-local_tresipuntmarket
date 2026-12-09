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

use core\output\renderer_base;
use core\output\templatable;
use moodle_url;

/**
 * What a client site needs to read this catalogue: the address of this site, its token and, while its LTI registration
 * is a draft, the registration URL.
 *
 * It only lives in memory, in the response that creates the client or renews its token: the token is shown once and
 * is neither kept nor logged anywhere by Tresipunt Market.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client_kit implements templatable {
    /** @var string Address of this site. */
    private string $siteurl;

    /** @var string The token, in full. */
    private string $token;

    /** @var moodle_url|null Registration URL, null when the registration is complete. */
    private ?moodle_url $registrationurl;

    /** @var string Name of the client, ready to show. */
    private string $clientname;

    /**
     * Constructor.
     *
     * @param string $siteurl Address of this site
     * @param string $token The token
     * @param moodle_url|null $registrationurl Registration URL, null when the registration is complete
     * @param string $clientname Name of the client, ready to show
     */
    public function __construct(string $siteurl, string $token, ?moodle_url $registrationurl, string $clientname) {
        $this->siteurl = $siteurl;
        $this->token = $token;
        $this->registrationurl = $registrationurl;
        $this->clientname = $clientname;
    }

    /**
     * Address of this site.
     *
     * @return string
     */
    public function get_siteurl(): string {
        return $this->siteurl;
    }

    /**
     * The token, in full. Only for the response that shows the kit.
     *
     * @return string
     */
    public function get_token(): string {
        return $this->token;
    }

    /**
     * Registration URL, null when the registration is complete.
     *
     * @return moodle_url|null
     */
    public function get_registrationurl(): ?moodle_url {
        return $this->registrationurl;
    }

    /**
     * Name of the client, ready to show.
     *
     * @return string
     */
    public function get_clientname(): string {
        return $this->clientname;
    }

    /**
     * Everything the client needs in one text, for "Copy all": the data and the instructions, in the language of who
     * creates the kit.
     *
     * @return string
     */
    public function get_copy_all_text(): string {
        global $SITE;
        $a = (object)[
            'provider' => self::plain(site_setup::get_identity()->name ?: format_string($SITE->fullname)),
            'client' => self::plain($this->clientname),
            'siteurl' => $this->siteurl,
            'token' => $this->token,
            'registrationurl' => $this->registrationurl ? $this->registrationurl->out(false) : '',
        ];
        $key = $this->registrationurl ? 'origin_kit_copytext' : 'origin_kit_copytext_registered';
        return get_string($key, share::COMPONENT, $a);
    }

    /**
     * Data for the template of the kit.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return [
            'siteurl' => $this->siteurl,
            'token' => $this->token,
            'registrationurl' => $this->registrationurl ? $this->registrationurl->out(false) : '',
            'hasregistration' => $this->registrationurl !== null,
            'clientname' => $this->clientname,
            'copyall' => $this->get_copy_all_text(),
        ];
    }

    /**
     * Text without tags or entities, for a plain text to copy.
     *
     * @param string $text Formatted text
     * @return string
     */
    private static function plain(string $text): string {
        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
