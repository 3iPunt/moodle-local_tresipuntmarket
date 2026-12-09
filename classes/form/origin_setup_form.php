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

use core_course_category;
use html_writer;

/**
 * "Prepare this site" (Prov-Preparar): the category to share, when none is set yet, and the optional steps, which
 * come unticked (Decision 7: publishing exposes courses and has to be explicit). What it does is site_setup::run().
 *
 * Custom data:
 * - category (string|null): name of the shared category, null when none is set (the form asks for one);
 * - preselect (int): category proposed, the one configured if it still exists;
 * - frameembedding (bool): offer "Allow frame embedding" (it is off);
 * - unpublished (int|null): visible courses of the shared category not published yet, null without a category.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class origin_setup_form extends \moodleform {
    /** @var string Use a category that exists. */
    public const CATEGORY_EXISTING = 'existing';

    /** @var string Create a new category. */
    public const CATEGORY_NEW = 'new';

    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $c = 'local_tresipuntmarket';
        $category = $this->_customdata['category'] ?? null;
        $unpublished = $this->_customdata['unpublished'] ?? null;

        $mform->addElement('hidden', 'mode', 'prepare');
        $mform->setType('mode', PARAM_ALPHA);

        if ($category === null) {
            $choices = core_course_category::make_categories_list();
            $mform->addElement(
                'radio',
                'categorymode',
                get_string('origin_step_category', $c),
                get_string('origin_setup_category_existing', $c),
                self::CATEGORY_EXISTING
            );
            $mform->addElement('radio', 'categorymode', '', get_string('origin_setup_category_new', $c), self::CATEGORY_NEW);
            $mform->setDefault('categorymode', $choices ? self::CATEGORY_EXISTING : self::CATEGORY_NEW);

            $mform->addElement(
                'autocomplete',
                'categoryid',
                get_string('origin_setup_category_search', $c),
                [0 => ''] + $choices,
                ['noselectionstring' => get_string('origin_setup_category_none', $c)]
            );
            $mform->setType('categoryid', PARAM_INT);
            $preselect = (int)($this->_customdata['preselect'] ?? 0);
            if ($preselect && isset($choices[$preselect])) {
                $mform->setDefault('categoryid', $preselect);
            }
            $mform->hideIf('categoryid', 'categorymode', 'neq', self::CATEGORY_EXISTING);

            $mform->addElement('text', 'newcategoryname', get_string('origin_setup_category_name', $c), ['maxlength' => 255]);
            $mform->setType('newcategoryname', PARAM_TEXT);
            $mform->hideIf('newcategoryname', 'categorymode', 'neq', self::CATEGORY_NEW);
            $mform->addElement('static', 'categoryreason', '', html_writer::span(
                get_string('origin_step_category_reason', $c),
                'tpm-panel-muted small'
            ));
        } else {
            $mform->addElement(
                'static',
                'categorycurrent',
                get_string('origin_step_category', $c),
                get_string('origin_setup_category_current', $c, $category)
            );
        }

        $frameembedding = !empty($this->_customdata['frameembedding']);
        if ($frameembedding || $unpublished !== 0) {
            $mform->addElement('static', 'optionalheading', '', html_writer::tag(
                'strong',
                get_string('origin_setup_options', $c)
            ));
        }
        if ($frameembedding) {
            $mform->addElement('advcheckbox', 'frameembedding', '', get_string('origin_step_frameembedding', $c));
            $mform->setDefault('frameembedding', 0);
            $mform->addElement('static', 'frameembeddingreason', '', html_writer::span(
                get_string('origin_step_frameembedding_reason', $c),
                'tpm-panel-muted small'
            ));
        }
        // Without courses to publish there is nothing to offer; without a category yet, the box says it generally.
        if ($unpublished !== 0) {
            $label = $unpublished === null ? get_string('origin_step_publishcourses', $c) :
                get_string('origin_setup_publishcourses_count', $c, (object)['count' => $unpublished, 'category' => $category]);
            $mform->addElement('advcheckbox', 'publishcourses', '', $label);
            $mform->setDefault('publishcourses', 0);
            $mform->addElement('static', 'publishcoursesreason', '', html_writer::span(
                get_string('origin_step_publishcourses_reason', $c),
                'tpm-panel-muted small'
            ));
        }

        $this->add_action_buttons(true, get_string('origin_setup_submit_prepare', $c));
    }

    /**
     * A category is needed: one that exists, or the name of a new one.
     *
     * @param array $data Submitted data
     * @param array $files Files
     * @return array Errors
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (($this->_customdata['category'] ?? null) !== null) {
            return $errors;
        }
        $missing = get_string('origin_step_category_missing', 'local_tresipuntmarket');
        if (($data['categorymode'] ?? '') === self::CATEGORY_NEW) {
            if (trim((string)($data['newcategoryname'] ?? '')) === '') {
                $errors['newcategoryname'] = $missing;
            }
        } else {
            $id = (int)($data['categoryid'] ?? 0);
            if (!$id || !core_course_category::get($id, IGNORE_MISSING, true)) {
                $errors['categoryid'] = $missing;
            }
        }
        return $errors;
    }
}
