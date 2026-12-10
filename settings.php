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

/**
 * Settings for local_tresipuntmarket plugin.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_tresipuntmarket\plugininfo\tresipuntmarket;

defined('MOODLE_INTERNAL') || die();

global $ADMIN, $CFG;

// The category and its two pages are added for every user, not only with moodle/site:config: the core includes this
// file for anyone, and a role that manages the catalogues or searches them without configuring the site needs the
// links, and the panel page in the tree, because admin_externalpage_setup() denies the pages it does not find. Each
// page asks for its own capability, in the system context.
// Moodle 4.5 adds "Local plugins" only with moodle/site:config (later versions, for everyone): without it, the category
// goes straight under "Plugins", which every user has, instead of failing with "parent does not exist".
$ADMIN->add($ADMIN->locate('localplugins') ? 'localplugins' : 'modules', new admin_category(
    'local_tresipuntmarket',
    get_string('pluginname', 'local_tresipuntmarket')
));

// Management panel: health, catalogues, usage, errors, audit and, with moodle/site:config, these settings.
$ADMIN->add('local_tresipuntmarket', new admin_externalpage(
    'local_tresipuntmarket_panel',
    get_string('panel_title', 'local_tresipuntmarket'),
    new moodle_url('/local/tresipuntmarket/panel/index.php'),
    'local/tresipuntmarket:managecatalogs'
));

// Catalogue provider: every page of panel/origin*.php hangs from it. Only once the upgrade has installed its capability
// and its tables: before, has_capability() with a capability that does not exist warns on every admin page.
if (\local_tresipuntmarket\output\panel\access::is_origin_available()) {
    $ADMIN->add('local_tresipuntmarket', new admin_externalpage(
        'local_tresipuntmarket_origin',
        get_string('origin_nav_origin', 'local_tresipuntmarket'),
        new moodle_url('/local/tresipuntmarket/panel/origin.php'),
        \local_tresipuntmarket\output\panel\access::ORIGIN_CAPABILITY
    ));
}

// Search of the catalogues. Teachers reach it from the menu of their category.
$ADMIN->add('local_tresipuntmarket', new admin_externalpage(
    'local_tresipuntmarket_index',
    get_string('search', 'local_tresipuntmarket'),
    new moodle_url('/local/tresipuntmarket/index.php'),
    'local/tresipuntmarket:view'
));

if ($hassiteconfig) {
    // Settings of the plugin.
    $settings = new admin_settingpage(
        'local_tresipuntmarket_settings',
        get_string('settings')
    );

    // The panel shows this page in its Settings tab, with these headings as sections.
    $settings->add(new admin_setting_heading(
        'local_tresipuntmarket/catalogheading',
        get_string('settings_catalog', 'local_tresipuntmarket'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'local_tresipuntmarket/perpage',
        get_string('perpage', 'local_tresipuntmarket'),
        get_string('perpage_desc', 'local_tresipuntmarket'),
        9,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'local_tresipuntmarket/limit',
        get_string('limit', 'local_tresipuntmarket'),
        get_string('limit_desc', 'local_tresipuntmarket'),
        10,
        PARAM_INT
    ));

    $settings->add(new admin_setting_heading(
        'local_tresipuntmarket/completionheading',
        get_string('settings_completion', 'local_tresipuntmarket'),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_tresipuntmarket/enablecompletiononimport',
        get_string('enablecompletiononimport', 'local_tresipuntmarket'),
        get_string('enablecompletiononimport_desc', 'local_tresipuntmarket'),
        0
    ));

    // The installed course formats.
    $courseformats = core_component::get_plugin_list('format');
    $formatoptions = [];
    foreach ($courseformats as $formatname => $path) {
        if (in_array($formatname, ['social', 'singleactivity'])) {
            continue;
        }
        $formatoptions[$formatname] = get_string('pluginname', 'format_' . $formatname);
    }

    // Completion condition on the imported activity.
    $settings->add(new admin_setting_configcheckbox(
        'local_tresipuntmarket/enablegradecompletion',
        get_string('enablegradecompletion', 'local_tresipuntmarket'),
        get_string('enablegradecompletion_desc', 'local_tresipuntmarket'),
        0
    ));

    // Minimum grade to mark the activity as complete when completion by grade is enabled.
    // The deployed activity is graded out of lti_deployer::GRADE_MAX (100), so a value above it could never be reached.
    $settings->add(new class (
        'local_tresipuntmarket/minimumpassinggrade',
        get_string('minimumpassinggrade', 'local_tresipuntmarket'),
        get_string('minimumpassinggrade_desc', 'local_tresipuntmarket'),
        '50',
        PARAM_FLOAT
    ) extends admin_setting_configtext {
        /**
         * Accept a number from 0 to the maximum grade of the deployed activity, with "." as decimal separator.
         *
         * @param string $data Submitted value
         * @return bool|string True if valid, otherwise the error message
         */
        public function validate($data) {
            $maxgrade = \local_tresipuntmarket\deploy\lti_deployer::GRADE_MAX;
            if (!preg_match('/^\d+(\.\d+)?$/', (string)$data) || (float)$data > $maxgrade) {
                return get_string('validateerror', 'admin');
            }
            return true;
        }
    });

    $settings->add(new admin_setting_heading(
        'local_tresipuntmarket/importheading',
        get_string('settings_import', 'local_tresipuntmarket'),
        ''
    ));

    // Course formats allowed on import.
    // Checkboxes, as in the design: the value is stored as with a multiselect, the chosen keys joined by commas.
    $settings->add(new admin_setting_configmulticheckbox(
        'local_tresipuntmarket/import_formats',
        get_string('import_formats', 'local_tresipuntmarket'),
        get_string('import_formats_desc', 'local_tresipuntmarket'),
        ['topics' => 1],
        $formatoptions
    ));

    $settings->add(new admin_setting_heading(
        'local_tresipuntmarket/errorlogheading',
        get_string('settings_errorlog', 'local_tresipuntmarket'),
        ''
    ));

    // Days the error log keeps its rows; the scheduled task cleanup_errorlog removes the older ones.
    $settings->add(new class (
        'local_tresipuntmarket/errorretention',
        get_string('errorretention', 'local_tresipuntmarket'),
        get_string('errorretention_desc', 'local_tresipuntmarket'),
        '90',
        PARAM_INT
    ) extends admin_setting_configtext {
        /**
         * Accept a whole number of days from 1 to 365: the log is not an archive.
         *
         * @param string $data Submitted value
         * @return bool|string True if valid, otherwise the error message
         */
        public function validate($data) {
            $data = trim((string)$data);
            $max = \local_tresipuntmarket\local\log\error_logger::MAX_RETENTION_DAYS;
            if (!preg_match('/^\d+$/', $data) || (int)$data < 1 || (int)$data > $max) {
                return get_string('errorretention_invalid', 'local_tresipuntmarket', $max);
            }
            return true;
        }
    });

    $ADMIN->add('local_tresipuntmarket', $settings);

    // Catalogue provider: what its assistants use, so they do not ask the same each time. Provider › Settings shows
    // this page with these headings as sections. Nothing here changes the site: "Prepare this site" does.
    $origin = new admin_settingpage(
        'local_tresipuntmarket_origin_settings',
        get_string('origin_settings', 'local_tresipuntmarket')
    );

    // Share my courses: this site as a catalogue of other sites (origin). The origin web service reads share_enabled
    // and share_category with these names; Provider › Health checks what else other sites need.
    $origin->add(new class (
        'local_tresipuntmarket/shareheading',
        get_string('settings_share', 'local_tresipuntmarket'),
        get_string('settings_share_desc', 'local_tresipuntmarket')
    ) extends admin_setting_heading {
        /**
         * The heading with the anchor that "Share my courses" of the guide of the panel opens.
         *
         * @param mixed $data Unused
         * @param string $query Search query
         * @return string HTML
         */
        public function output_html($data, $query = '') {
            $anchor = \local_tresipuntmarket\output\panel\guide::SHARE_ANCHOR;
            return html_writer::span('', 'tpm-share-anchor', ['id' => $anchor]) . parent::output_html($data, $query);
        }
    });

    $origin->add(new admin_setting_configcheckbox(
        'local_tresipuntmarket/share_enabled',
        get_string('share_enabled', 'local_tresipuntmarket'),
        get_string('share_enabled_desc', 'local_tresipuntmarket'),
        0
    ));

    // Category whose visible courses, and those of its subcategories, are offered. 0 until one is chosen.
    // A plain select, as in the design: the autocomplete of Moodle turned "None" into a chip that could not be removed.
    $origin->add(new class (
        'local_tresipuntmarket/share_category',
        get_string('share_category', 'local_tresipuntmarket'),
        get_string('share_category_desc', 'local_tresipuntmarket'),
        0,
        null
    ) extends admin_setting_configselect {
        /**
         * The categories, after a first option for none, loaded only when the page is shown or saved.
         *
         * @return bool
         */
        public function load_choices() {
            if (is_array($this->choices)) {
                return true;
            }
            $this->choices = [0 => get_string('share_category_none', 'local_tresipuntmarket')] +
                core_course_category::make_categories_list('', 0, ' / ');
            return true;
        }

        /**
         * Warns when the site shares its courses but the category is missing.
         *
         * @param mixed $data Current value
         * @param string $query Search query
         * @return string HTML
         */
        public function output_html($data, $query = '') {
            $categoryid = (int)$data;
            if (
                get_config('local_tresipuntmarket', 'share_enabled') &&
                (!$categoryid || !core_course_category::get($categoryid, IGNORE_MISSING, true))
            ) {
                $this->description = html_writer::div(
                    get_string('share_category_missing', 'local_tresipuntmarket'),
                    'alert alert-warning tpm-share-warning',
                    ['role' => 'alert']
                ) . $this->description;
            }
            return parent::output_html($data, $query);
        }
    });

    $origin->add(new admin_setting_heading(
        'local_tresipuntmarket/originaccessheading',
        get_string('origin_settings_access', 'local_tresipuntmarket'),
        ''
    ));

    // Months a new token lasts; renewing it gives the same months again.
    $origin->add(new class (
        'local_tresipuntmarket/' . \local_tresipuntmarket\local\origin\client_manager::SETTING_EXPIRY,
        get_string('origin_expiry', 'local_tresipuntmarket'),
        get_string('origin_expiry_desc', 'local_tresipuntmarket'),
        \local_tresipuntmarket\local\origin\client::EXPIRY_DEFAULT,
        null
    ) extends admin_setting_configselect {
        /**
         * The months of client::EXPIRY_MONTHS, without expiry last.
         *
         * @return bool
         */
        public function load_choices() {
            if (is_array($this->choices)) {
                return true;
            }
            $this->choices = [];
            foreach (\local_tresipuntmarket\local\origin\client::EXPIRY_MONTHS as $months) {
                $this->choices[$months] = $months ? get_string('origin_expiry_months', 'local_tresipuntmarket', $months) :
                    get_string('origin_expiry_never', 'local_tresipuntmarket');
            }
            return true;
        }
    });

    // Days of the warning before a token expires (task notify_client_expiry), and who gets it.
    $origin->add(new admin_setting_configtext(
        'local_tresipuntmarket/' . \local_tresipuntmarket\local\origin\client_manager::SETTING_EXPIRYWARN,
        get_string('origin_expirywarn', 'local_tresipuntmarket'),
        get_string('origin_expirywarn_desc', 'local_tresipuntmarket'),
        \local_tresipuntmarket\local\origin\client_manager::EXPIRYWARN_DEFAULT,
        PARAM_INT
    ));

    $origin->add(new class (
        'local_tresipuntmarket/' . \local_tresipuntmarket\local\origin\client_manager::SETTING_EXPIRYNOTIFY,
        get_string('origin_expirynotify', 'local_tresipuntmarket'),
        get_string('origin_expirynotify_desc', 'local_tresipuntmarket'),
        \local_tresipuntmarket\local\origin\client_manager::EXPIRYNOTIFY_DEFAULT,
        PARAM_RAW_TRIMMED
    ) extends admin_setting_configtext {
        /**
         * Accept "admins" and user ids separated by commas.
         *
         * @param string $data Submitted value
         * @return bool|string True if valid, otherwise the error message
         */
        public function validate($data) {
            $data = trim((string)$data);
            if ($data !== '' && !preg_match('/^\s*(admins|\d+)\s*(,\s*(admins|\d+)\s*)*$/i', $data)) {
                return get_string('origin_expirynotify_invalid', 'local_tresipuntmarket');
            }
            return true;
        }
    });

    $origin->add(new admin_setting_configtext(
        'local_tresipuntmarket/' . \local_tresipuntmarket\local\origin\client_manager::SETTING_INACTIVEDAYS,
        get_string('origin_inactivedays', 'local_tresipuntmarket'),
        get_string('origin_inactivedays_desc', 'local_tresipuntmarket'),
        \local_tresipuntmarket\local\origin\client_manager::INACTIVEDAYS_DEFAULT,
        PARAM_INT
    ));

    $origin->add(new admin_setting_heading(
        'local_tresipuntmarket/originpublishheading',
        get_string('origin_settings_publish', 'local_tresipuntmarket'),
        get_string('origin_settings_publish_desc', 'local_tresipuntmarket')
    ));

    // Roles of whoever opens a course: 0 is the first role of the archetype, as the form of enrol_lti proposes it.
    $roles = [
        \local_tresipuntmarket\local\origin\course_preparer::SETTING_ROLEINSTRUCTOR => 'editingteacher',
        \local_tresipuntmarket\local\origin\course_preparer::SETTING_ROLELEARNER => 'student',
    ];
    foreach ($roles as $name => $archetype) {
        $origin->add(new class (
            'local_tresipuntmarket/' . $name,
            get_string($name, 'local_tresipuntmarket'),
            get_string($name . '_desc', 'local_tresipuntmarket'),
            0,
            null,
            $archetype
        ) extends admin_setting_configselect {
            /** @var string Archetype of the default role. */
            private string $archetype;

            /**
             * Constructor.
             *
             * @param string $name Setting
             * @param string $visiblename Label
             * @param string $description Description
             * @param int $defaultsetting Default
             * @param array|null $choices Loaded later
             * @param string $archetype Archetype of the default role
             */
            public function __construct($name, $visiblename, $description, $defaultsetting, $choices, string $archetype) {
                $this->archetype = $archetype;
                parent::__construct($name, $visiblename, $description, $defaultsetting, $choices);
            }

            /**
             * The default, with the name of its role, then the roles that can be given in a course.
             *
             * @return bool
             */
            public function load_choices() {
                if (is_array($this->choices)) {
                    return true;
                }
                $names = role_fix_names(get_all_roles(), null, ROLENAME_ALIAS, true);
                $default = get_archetype_roles($this->archetype);
                $defaultname = $default ? ($names[reset($default)->id] ?? '') : '';
                $this->choices = [0 => get_string('origin_roledefault', 'local_tresipuntmarket', $defaultname)];
                foreach (get_roles_for_contextlevels(CONTEXT_COURSE) as $roleid) {
                    if (isset($names[$roleid])) {
                        $this->choices[$roleid] = $names[$roleid];
                    }
                }
                return true;
            }
        });
    }

    $origin->add(new admin_setting_configselect(
        'local_tresipuntmarket/' . \local_tresipuntmarket\local\origin\course_preparer::SETTING_PROVISIONING,
        get_string('origin_provisioning', 'local_tresipuntmarket'),
        get_string('origin_provisioning_desc', 'local_tresipuntmarket'),
        \local_tresipuntmarket\local\origin\course_preparer::PROVISIONING_AUTO,
        [
            \local_tresipuntmarket\local\origin\course_preparer::PROVISIONING_AUTO =>
                get_string('origin_provisioning_auto', 'local_tresipuntmarket'),
            \local_tresipuntmarket\local\origin\course_preparer::PROVISIONING_PROMPT =>
                get_string('origin_provisioning_prompt', 'local_tresipuntmarket'),
        ]
    ));

    // As the form of enrol_lti proposes them: grades on, only with completion off, enrolments in step on.
    $checkboxes = [
        \local_tresipuntmarket\local\origin\course_preparer::SETTING_GRADESYNC => 1,
        \local_tresipuntmarket\local\origin\course_preparer::SETTING_GRADESYNCCOMPLETION => 0,
        \local_tresipuntmarket\local\origin\course_preparer::SETTING_MEMBERSYNC => 1,
    ];
    foreach ($checkboxes as $name => $default) {
        $origin->add(new admin_setting_configcheckbox(
            'local_tresipuntmarket/' . $name,
            get_string($name, 'local_tresipuntmarket'),
            get_string($name . '_desc', 'local_tresipuntmarket'),
            $default
        ));
    }

    $origin->add(new admin_setting_heading(
        'local_tresipuntmarket/originidentityheading',
        get_string('origin_settings_identity', 'local_tresipuntmarket'),
        get_string('origin_settings_identity_desc', 'local_tresipuntmarket')
    ));

    $origin->add(new admin_setting_configtext(
        'local_tresipuntmarket/' . \local_tresipuntmarket\local\origin\site_setup::SETTING_NAME,
        get_string('origin_name', 'local_tresipuntmarket'),
        get_string('origin_name_desc', 'local_tresipuntmarket'),
        '',
        PARAM_TEXT
    ));

    // A textarea: one or two lines that the client sites show under the name of their catalogue.
    $origin->add(new class (
        'local_tresipuntmarket/' . \local_tresipuntmarket\local\origin\site_setup::SETTING_DESCRIPTION,
        get_string('origin_description', 'local_tresipuntmarket'),
        get_string('origin_description_desc', 'local_tresipuntmarket'),
        '',
        PARAM_TEXT,
        '60',
        '3'
    ) extends admin_setting_configtextarea {
        /**
         * Accept up to site_setup::DESCRIPTION_MAX characters.
         *
         * @param string $data Submitted value
         * @return bool|string True if valid, otherwise the error message
         */
        public function validate($data) {
            $valid = parent::validate($data);
            if ($valid !== true) {
                return $valid;
            }
            if (core_text::strlen(trim((string)$data)) > \local_tresipuntmarket\local\origin\site_setup::DESCRIPTION_MAX) {
                return get_string('origin_description_toolong', 'local_tresipuntmarket');
            }
            return true;
        }
    });

    // The colour, with AA contrast on white, as the catalogues of the panel ask for it.
    $origin->add(new class (
        'local_tresipuntmarket/' . \local_tresipuntmarket\local\origin\site_setup::SETTING_COLOR,
        get_string('origin_color', 'local_tresipuntmarket'),
        get_string('origin_color_desc', 'local_tresipuntmarket'),
        ''
    ) extends admin_setting_configcolourpicker {
        /**
         * Save "#rrggbb" with AA contrast on white, or nothing.
         *
         * @param string $data Submitted value
         * @return string Empty if saved, otherwise the error message
         */
        public function write_setting($data) {
            $data = strtolower(trim((string)$data));
            if ($data !== '') {
                if (!preg_match('/^#[0-9a-f]{6}$/', $data)) {
                    return get_string('validateerror', 'admin');
                }
                $ratio = \local_tresipuntmarket\local\catalog\catalog::get_contrast_ratio($data, '#ffffff');
                if ($ratio < 4.5) {
                    return get_string('origin_color_lowcontrast', 'local_tresipuntmarket', format_float($ratio, 2));
                }
            }
            return $this->config_write($this->name, $data) ? '' : get_string('errorsetting', 'admin');
        }
    });

    $ADMIN->add('local_tresipuntmarket', $origin);

    $ADMIN->add('local_tresipuntmarket', new admin_category(
        'tresipuntmarketplugins',
        get_string('subplugintype_tresipuntmarket_plural', 'local_tresipuntmarket')
    ));

    $plugins = core_plugin_manager::instance()->get_plugins_of_type('tresipuntmarket');
    foreach ($plugins as $plugin) {
        /** @var tresipuntmarket $plugin */
        $plugin->load_settings($ADMIN, 'tresipuntmarketplugins', $hassiteconfig);
    }
}
