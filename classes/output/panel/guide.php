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

use context_system;
use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use moodle_url;

/**
 * How the catalogues work (Panel-Guia): this site as destination, which brings courses from others, and as origin,
 * which shares its own. The Catalogues tab shows it in a modal and, with no catalogue yet, instead of the list.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guide implements named_templatable, renderable {
    /** @var string Name of the provider that reads another Moodle (the "Moodle" connector). */
    public const MOODLE_PROVIDER = 'moodle';

    /** @var string Anchor of the "Share my courses" section in Provider › Settings. */
    public const SHARE_ANCHOR = 'local_tresipuntmarket_share';

    /** @var string Connector of GoodHabitz by Tresipunt (tresipuntmarket_goodhabitz). */
    public const GOODHABITZ_PROVIDER = 'goodhabitz';

    /** @var string Page of Tresipunt about GoodHabitz by Tresipunt, for the sites without its connector. */
    public const GOODHABITZ_URL = 'https://tresipunt.com/es/goodhabitz/';

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/panel_guide';
    }

    /**
     * URL of the "Share my courses" section, in Provider › Settings: the shared category is chosen there.
     *
     * Before the upgrade that installs the provider, or for whoever does not manage it, the same settings in the site
     * administration.
     *
     * @return moodle_url
     */
    public static function get_share_url(): moodle_url {
        if (access::can_manage_origin()) {
            return new moodle_url(access::get_origin_url('settings'), [], self::SHARE_ANCHOR);
        }
        return new moodle_url('/admin/settings.php', ['section' => 'local_tresipuntmarket_origin_settings'], self::SHARE_ANCHOR);
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_tresipuntmarket';
        $providers = catalog_source::get_providers();

        // Providers other than another Moodle (an external one such as a content vendor), with their own name and
        // logo: this plugin does not name any of them.
        $vendors = [];
        foreach ($providers as $name => $provider) {
            // GoodHabitz by Tresipunt has a box of its own, below.
            if ($name === self::MOODLE_PROVIDER || $name === self::GOODHABITZ_PROVIDER || !$provider->cancreate) {
                continue;
            }
            $label = s($provider->label);
            $vendors[] = [
                'label' => $provider->label,
                'iconurl' => $provider->iconurl,
                'hasicon' => $provider->iconurl !== '',
                'url' => (new moodle_url('/local/tresipuntmarket/panel/catalog.php', ['provider' => $name]))->out(false),
                'text' => get_string('panel_guide_vendor', $component, $label),
                'linktext' => get_string('panel_guide_vendor_link', $component, $provider->label),
            ];
        }
        $intro = get_string('panel_guide_intro_vendor', $component, $vendors ? s($vendors[0]['label']) : 'GoodHabitz');

        // GoodHabitz by Tresipunt (decided by the developer, 02/12/2026): always the page of Tresipunt that offers it;
        // with its connector installed, also the button to create the catalogue, for whoever can create catalogues.
        $goodhabitz = $providers[self::GOODHABITZ_PROVIDER] ?? null;
        $createurl = new moodle_url('/local/tresipuntmarket/panel/catalog.php', ['provider' => self::GOODHABITZ_PROVIDER]);
        $goodhabitzbox = [
            'infourl' => self::GOODHABITZ_URL,
            'logourl' => $goodhabitz && $goodhabitz->iconurl !== '' ? $goodhabitz->iconurl :
                $output->image_url('tresipunt_logo', $component)->out(false),
            'iswide' => !$goodhabitz || $goodhabitz->iconurl === '',
            'createurl' => $goodhabitz && $goodhabitz->cancreate ? $createurl->out(false) : '',
        ];

        $moodle = $providers[self::MOODLE_PROVIDER] ?? null;
        $workplace = catalog_source::is_workplace();

        // Steps of a side: title and text of each, from panel_guide_<side><n> and its _desc.
        $steps = function (string $side, array $params = []) use ($component): array {
            $list = [];
            for ($n = 1; $n <= 4; $n++) {
                $key = 'panel_guide_' . $side . $n;
                $desc = $params[$n] ?? [$key . '_desc', null];
                $list[] = [
                    'number' => $n,
                    'title' => get_string($key, $component),
                    'text' => get_string($desc[0], $component, $desc[1]),
                    'last' => $n === 4,
                ];
            }
            return $list;
        };
        $ltitoolsurl = (new moodle_url('/mod/lti/toolconfigure.php'))->out(false);
        $bring4 = $workplace ? 'panel_guide_bring4_desc_workplace' : 'panel_guide_bring4_desc';

        $title = get_string('pluginname', $component);
        $words = explode(' ', \core_text::strtolower($title), 2);
        return [
            'title' => $title,
            // The wordmark of the panel header, "tresipunt" and "market" in orange, on the dark hero.
            'wordmark' => ['first' => $words[0], 'second' => $words[1] ?? ''],
            'iconurl' => $output->image_url('icon', $component)->out(false),
            'intro' => $intro,
            // The other site is a kind of provider (Moodle): its icon.
            'originiconurl' => $moodle ? $moodle->iconurl : '',
            'hasoriginicon' => $moodle && $moodle->iconurl !== '',
            'destinationlogourl' => $output->image_url('icon', $component)->out(false),
            'createurl' => (new moodle_url('/local/tresipuntmarket/panel/catalog.php'))->out(false),
            // Sharing is the catalogue provider: its Summary, for whoever manages it; otherwise its settings, which are
            // a page of the site administration.
            'shareurl' => access::can_manage_origin() ? access::get_origin_url('summary')->out(false) :
                self::get_share_url()->out(false),
            'canshare' => access::can_manage_origin() || has_capability('moodle/site:config', context_system::instance()),
            'bringsteps' => $steps('bring', [2 => ['panel_guide_bring2_desc', $ltitoolsurl], 4 => [$bring4, null]]),
            'sharesteps' => $steps('share'),
            'vendors' => $vendors,
            'hasvendors' => !empty($vendors),
            'goodhabitz' => $goodhabitzbox,
        ];
    }
}
