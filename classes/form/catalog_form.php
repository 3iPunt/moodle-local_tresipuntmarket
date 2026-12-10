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

use html_writer;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\output\panel\catalog_source;
use local_tresipuntmarket\search\provider_cache;
use moodle_url;
use stdClass;

/**
 * Form of a catalogue: identity, scope (Workplace), connection, LTI tool and status.
 *
 * Custom data:
 * - provider (stdClass): provider of the catalogue, from catalog_source::get_providers();
 * - catalog (catalog|null): catalogue being edited, null for a new one;
 * - tenants (string[]): tenants of the site, empty outside Workplace;
 * - ltitools (string[]): LTI 1.3 site tools.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog_form extends \moodleform {
    /** @var int Longest short description, in characters. */
    public const DESCRIPTION_MAX = 160;

    /** @var string Prefix of the connection fields, so their names never clash with the others. */
    public const CONFIG_PREFIX = 'config_';

    /**
     * Definition.
     */
    protected function definition() {
        global $OUTPUT;
        $mform = $this->_form;
        $provider = $this->_customdata['provider'];
        /** @var catalog|null $catalog */
        $catalog = $this->_customdata['catalog'] ?? null;
        $tenants = $this->_customdata['tenants'] ?? [];
        $ltitools = $this->_customdata['ltitools'] ?? [];
        $component = 'local_tresipuntmarket';

        $mform->addElement('hidden', 'id', $catalog ? (int)$catalog->get('id') : 0);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'provider', $provider->name);
        $mform->setType('provider', PARAM_PLUGIN);

        // Identity.
        $mform->addElement('header', 'identity', get_string('panel_form_identity', $component));
        $mform->setExpanded('identity');

        $mform->addElement('text', 'name', get_string('panel_form_name', $component), ['size' => 50, 'maxlength' => 255]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        // HTML without files: bold, links and the like for a line or two under the name.
        $mform->addElement(
            'editor',
            'description_editor',
            get_string('panel_form_description', $component),
            ['rows' => 4],
            self::get_description_options()
        );
        $mform->setType('description_editor', PARAM_RAW);
        $mform->addHelpButton('description_editor', 'panel_form_description', $component);

        $mform->addElement(
            'advcheckbox',
            'showname',
            get_string('panel_form_showname', $component),
            get_string('panel_form_showname_label', $component)
        );
        $mform->setDefault('showname', 1);
        $mform->addHelpButton('showname', 'panel_form_showname', $component);

        $mform->addElement(
            'filemanager',
            'logo',
            get_string('panel_form_logo', $component),
            null,
            catalog_source::get_logo_options()
        );
        $mform->addHelpButton('logo', 'panel_form_logo', $component);

        $mform->addElement(
            'text',
            'primarycolor',
            get_string('panel_form_color', $component),
            ['size' => 10, 'maxlength' => 7, 'placeholder' => '#F84015', 'data-region' => 'tpm-panel-color-input',
            'autocomplete' => 'off',
            'spellcheck' => 'false']
        );
        $mform->setType('primarycolor', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('primarycolor', 'panel_form_color', $component);

        $preview = $OUTPUT->render_from_template('local_tresipuntmarket/panel_color_preview', [
            'name' => $catalog ? format_string($catalog->get('name')) : '',
            'description' => $catalog ? $catalog->get_formatted_description() : '',
            'logourl' => $catalog ? catalog_source::get_logo_url($catalog) : $provider->logourl,
        ]);
        $mform->addElement('static', 'colorpreview', '', $preview);

        // Scope: only in Workplace.
        if ($tenants) {
            $mform->addElement('header', 'scopeheader', get_string('panel_form_scope', $component));
            $mform->setExpanded('scopeheader');
            $scope = [
                $mform->createElement('radio', 'scope', '', get_string('panel_scope_all', $component), 'all'),
                $mform->createElement('radio', 'scope', '', get_string('panel_form_scope_tenants', $component), 'tenants'),
            ];
            $mform->addGroup(
                $scope,
                'scopegroup',
                get_string('panel_form_scope_who', $component),
                html_writer::empty_tag('br'),
                false
            );
            $mform->setDefault('scope', 'all');
            $mform->addElement(
                'autocomplete',
                'tenantids',
                get_string('panel_form_tenants', $component),
                $tenants,
                ['multiple' => true, 'noselectionstring' => get_string('panel_form_tenants_none', $component)]
            );
            $mform->addHelpButton('tenantids', 'panel_form_tenants', $component);
            $mform->hideIf('tenantids', 'scope', 'neq', 'tenants');
        }

        // Connection: the fields of the provider.
        $mform->addElement('header', 'connection', get_string('panel_form_connection', $component));
        $mform->setExpanded('connection');
        foreach ($provider->definition as $field) {
            $this->add_connection_field($field, $catalog && $field->type === 'password' && $catalog->has_secret($field->name));
        }
        $test = $OUTPUT->render_from_template('local_tresipuntmarket/panel_form_test', [
            'catalogid' => $catalog ? (int)$catalog->get('id') : 0,
            'provider' => $provider->name,
        ]);
        $mform->addElement('static', 'testconnection', '', $test);

        // How long its courses are kept before asking its platform again: a big remote catalogue wants longer.
        $mform->addElement('duration', 'cachettl', get_string('panel_form_cachettl', $component), [
            'optional' => false,
            'defaultunit' => HOURSECS,
            'units' => [MINSECS, HOURSECS, DAYSECS],
        ]);
        $mform->setDefault('cachettl', provider_cache::DEFAULT_TTL);
        $mform->addHelpButton('cachettl', 'panel_form_cachettl', $component);

        // LTI tool.
        $mform->addElement('header', 'ltitool', get_string('panel_form_ltitool', $component));
        $mform->setExpanded('ltitool');
        $mform->addElement(
            'select',
            'ltitypeid',
            get_string('panel_form_ltitool_select', $component),
            ['' => get_string('choosedots')] + $ltitools
        );
        $mform->setType('ltitypeid', PARAM_INT);
        $mform->addRule('ltitypeid', null, 'required', null, 'client');
        $createurl = new moodle_url(
            '/mod/lti/typessettings.php',
            ['action' => 'add', 'sesskey' => sesskey(), 'returnto' => 'toolconfigure']
        );
        // Manage tools takes the registration URL of a provider (dynamic registration); the other link adds a tool by hand.
        $mform->addElement('static', 'ltitoolhelp', '', get_string(
            'panel_form_ltitool_help',
            $component,
            (object)[
                'manage' => (new moodle_url('/mod/lti/toolconfigure.php'))->out(false),
                'create' => $createurl->out(false),
            ]
        ));

        // How the courses open: it depends on the source (some do not let themselves be embedded), so it goes by
        // catalogue. After the import, each activity can still change it in its own settings.
        $mform->addElement('select', 'launchcontainer', get_string('panel_form_launchcontainer', $component), [
            catalog::LAUNCH_DEFAULT => get_string('panel_form_launchcontainer_default', $component),
            catalog::LAUNCH_WINDOW => get_string('panel_form_launchcontainer_window', $component),
            catalog::LAUNCH_EMBED => get_string('panel_form_launchcontainer_embed', $component),
        ]);
        $mform->setType('launchcontainer', PARAM_INT);
        $mform->setDefault('launchcontainer', catalog::LAUNCH_DEFAULT);
        $mform->addHelpButton('launchcontainer', 'panel_form_launchcontainer', $component);

        // Status.
        $mform->addElement('header', 'statusheader', get_string('panel_form_status', $component));
        $mform->setExpanded('statusheader');
        $mform->addElement(
            'advcheckbox',
            'enabled',
            get_string('panel_form_enabled', $component),
            get_string('panel_form_enabled_desc', $component)
        );
        $mform->setDefault('enabled', 1);

        $this->add_action_buttons(true, get_string($catalog ? 'savechanges' : 'panel_form_create', $catalog ? 'core' : $component));
    }

    /**
     * Fills the form with a saved catalogue (secrets excepted) and prepares the draft area of its logo.
     *
     * @param catalog $catalog Saved catalogue
     */
    public function set_catalog(catalog $catalog): void {
        $provider = $this->_customdata['provider'];
        $draftitemid = file_get_submitted_draft_itemid('logo');
        file_prepare_draft_area(
            $draftitemid,
            \context_system::instance()->id,
            'local_tresipuntmarket',
            'cataloglogo',
            (int)$catalog->get('id'),
            catalog_source::get_logo_options()
        );
        $data = [
            'name' => $catalog->get('name'),
            'description_editor' => [
                'text' => (string)$catalog->get('description'),
                'format' => (int)$catalog->get('descriptionformat'),
            ],
            'showname' => (int)$catalog->get('showname'),
            'cachettl' => (int)$catalog->get('cachettl'),
            'primarycolor' => (string)$catalog->get('primarycolor'),
            'ltitypeid' => (int)$catalog->get('ltitypeid'),
            'launchcontainer' => (int)$catalog->get('launchcontainer'),
            'scope' => (string)$catalog->get('scope') === 'tenants' ? 'tenants' : 'all',
            'tenantids' => $catalog->get_tenant_ids(),
            'enabled' => (int)$catalog->get('enabled'),
            'logo' => $draftitemid,
        ];
        $saved = (array)$catalog->get('config');
        foreach ($provider->definition as $field) {
            if ($field->type !== 'password' && array_key_exists($field->name, $saved)) {
                $data[self::CONFIG_PREFIX . $field->name] = $saved[$field->name];
            }
        }
        $this->set_data($data);
    }

    /**
     * Adds a field of the connection of the provider.
     *
     * A password field never shows the saved value: left empty, the saved one is kept.
     *
     * @param stdClass $field Field from get_config_definition()
     * @param bool $saved Whether the catalogue has a saved value for this secret
     */
    private function add_connection_field(stdClass $field, bool $saved): void {
        $mform = $this->_form;
        $component = 'local_tresipuntmarket';
        $name = self::CONFIG_PREFIX . $field->name;
        $attributes = ['data-tpm-config' => $field->name, 'data-tpm-type' => $field->type];
        switch ($field->type) {
            case 'password':
                $attributes['autocomplete'] = 'new-password';
                if ($saved) {
                    $attributes['placeholder'] = get_string('panel_form_secret_saved', $component);
                }
                $mform->addElement('password', $name, $field->label, $attributes + ['size' => 40]);
                $mform->setType($name, PARAM_RAW_TRIMMED);
                $mform->addElement('static', $name . '_note', '', get_string($saved ? 'panel_form_secret_keep' :
                    'panel_form_secret_new', $component));
                break;
            case 'select':
                $mform->addElement('select', $name, $field->label, $field->options, $attributes);
                $mform->setType($name, PARAM_RAW);
                break;
            case 'int':
                $mform->addElement('text', $name, $field->label, $attributes + ['size' => 6]);
                $mform->setType($name, PARAM_INT);
                break;
            case 'url':
                $mform->addElement('text', $name, $field->label, $attributes + ['size' => 50]);
                $mform->setType($name, PARAM_URL);
                break;
            default:
                $mform->addElement('text', $name, $field->label, $attributes + ['size' => 40]);
                $mform->setType($name, PARAM_TEXT);
        }
        if ($field->default !== '' && $field->type !== 'password') {
            $mform->setDefault($name, $field->default);
        }
        if ($field->required && !$saved) {
            $mform->addRule($name, null, 'required', null, 'client');
        }
        // A key has its own note (saved encrypted, empty keeps it): one help per field, not two.
        if ($field->help !== '' && $field->type !== 'password') {
            $mform->addElement('static', $name . '_help', '', s($field->help));
        }
        // Only shown for some values of another field of the connection: ['mode', 'eq', 'origin']. The note of a key
        // and the help of the other fields go with their field.
        if (count($field->hideif ?? []) === 3) {
            [$other, $condition, $value] = array_values($field->hideif);
            foreach ([$name, $name . '_note', $name . '_help'] as $element) {
                if ($mform->elementExists($element)) {
                    $mform->hideIf($element, self::CONFIG_PREFIX . $other, $condition, $value);
                }
            }
        }
    }

    /**
     * Validation.
     *
     * @param array $data Submitted data
     * @param array $files Files
     * @return array Errors
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $component = 'local_tresipuntmarket';
        $provider = $this->_customdata['provider'];
        $catalog = $this->_customdata['catalog'] ?? null;

        if (trim((string)($data['name'] ?? '')) === '') {
            $errors['name'] = get_string('required');
        }
        // The limit is on what is read, not on the markup.
        if (\core_text::strlen(self::description_text($data['description_editor']['text'] ?? '')) > self::DESCRIPTION_MAX) {
            $errors['description_editor'] = get_string('maximumchars', '', self::DESCRIPTION_MAX);
        }
        if ((int)($data['cachettl'] ?? 0) < 0) {
            $errors['cachettl'] = get_string('validateerror', 'admin');
        }
        $color = trim((string)($data['primarycolor'] ?? ''));
        if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $errors['primarycolor'] = get_string('panel_form_color_invalid', $component);
        }
        if (($data['scope'] ?? 'all') === 'tenants' && empty($data['tenantids'])) {
            $errors['tenantids'] = get_string('panel_form_tenants_required', $component);
        }
        foreach ($provider->definition as $field) {
            $name = self::CONFIG_PREFIX . $field->name;
            $value = trim((string)($data[$name] ?? ''));
            $saved = $field->type === 'password' && $catalog && $catalog->has_secret($field->name);
            if ($field->required && $value === '' && !$saved) {
                $errors[$name] = get_string('required');
            } else if ($field->type === 'password' && preg_match('/\s/u', $value)) {
                // Keys and tokens never have spaces: a pasted sentence must not replace the saved key.
                $errors[$name] = get_string('panel_form_secret_spaces', $component);
            } else if ($field->type === 'url' && $value !== '' && !preg_match('#^https?://[^\s/$.?\#].[^\s]*$#i', $value)) {
                $errors[$name] = get_string('panel_form_url_invalid', $component);
            }
        }
        if (empty($data['ltitypeid']) || !array_key_exists((int)$data['ltitypeid'], $this->_customdata['ltitools'] ?? [])) {
            $errors['ltitypeid'] = get_string('panel_form_ltitool_required', $component);
        }

        // The rules of the catalogue API, with the connection fields under the names of this form.
        $rename = ['scope' => 'scopegroup', 'provider' => 'name'];
        foreach (catalog_manager::validate_data($this->build_catalog_data((object)$data), $catalog) as $field => $message) {
            $key = isset($provider->definition[$field]) ? self::CONFIG_PREFIX . $field : ($rename[$field] ?? $field);
            if (!isset($errors[$key]) && $this->_form->elementExists($key)) {
                $errors[$key] = $message;
            }
        }
        return $errors;
    }

    /**
     * Data of the catalogue from the submitted form, ready for catalog_source::save().
     *
     * @return stdClass|null
     */
    public function get_catalog_data(): ?stdClass {
        $data = $this->get_data();
        return $data ? $this->build_catalog_data($data) : null;
    }

    /**
     * Data of the catalogue from the values of the form, as the catalogue API takes it.
     *
     * @param stdClass $data Values of the form
     * @return stdClass
     */
    private function build_catalog_data(stdClass $data): stdClass {
        $provider = $this->_customdata['provider'];
        $config = [];
        $secrets = [];
        foreach ($provider->definition as $field) {
            $value = $data->{self::CONFIG_PREFIX . $field->name} ?? '';
            if ($field->type === 'password') {
                // Empty keeps the saved secret.
                $secrets[$field->name] = trim((string)$value);
            } else {
                $config[$field->name] = is_string($value) ? trim($value) : $value;
            }
        }
        $color = trim((string)($data->primarycolor ?? ''));
        $scope = ($data->scope ?? 'all') === 'tenants' ? 'tenants' : 'all';
        $description = (string)($data->description_editor['text'] ?? '');
        return (object)[
            'provider' => $provider->name,
            'name' => trim((string)($data->name ?? '')),
            // An editor left empty still sends a paragraph: no text is no description.
            'description' => self::description_text($description) === '' ? '' : trim($description),
            'descriptionformat' => (int)($data->description_editor['format'] ?? FORMAT_HTML),
            'showname' => (int)!empty($data->showname),
            'cachettl' => max(0, (int)($data->cachettl ?? provider_cache::DEFAULT_TTL)),
            'primarycolor' => $color === '' ? null : strtoupper($color),
            'ltitypeid' => (int)($data->ltitypeid ?? 0),
            'launchcontainer' => (int)($data->launchcontainer ?? catalog::LAUNCH_DEFAULT),
            'scope' => $scope,
            'tenantids' => $scope === 'tenants' ? array_map('intval', (array)($data->tenantids ?? [])) : [],
            'enabled' => (int)!empty($data->enabled),
            'config' => $config,
            'secrets' => $secrets,
            'logo' => (int)($data->logo ?? 0),
        ];
    }

    /**
     * Options of the editor of the description: no files, cleaned, in the system context.
     *
     * @return array
     */
    public static function get_description_options(): array {
        return ['maxfiles' => 0, 'noclean' => false, 'autosave' => false, 'context' => \context_system::instance()];
    }

    /**
     * Text of a description as it reads, without markup or spare spaces.
     *
     * @param string $html Description
     * @return string
     */
    private static function description_text(string $html): string {
        return trim(html_to_text($html, 0, false));
    }
}
