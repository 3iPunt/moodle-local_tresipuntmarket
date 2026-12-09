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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps of Tresipunt Market (local_tresipuntmarket).
 *
 * Only what the steps of Moodle cannot do; everything else in the features uses them.
 *
 * @package     local_tresipuntmarket
 * @category    test
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_tresipuntmarket extends behat_base {
    /**
     * Open a page and check that Moodle refuses it to the current user for lack of a capability.
     *
     * The steps of Moodle cannot check a refusal: after every step behat_hooks looks for exceptions in the page and
     * fails on any, and a missing capability is one (required_capability_exception). So this step reads the message
     * itself and leaves the error page before it ends.
     *
     * @Then I should not be able to open :localurl for lack of :capability
     * @param string $localurl Page, relative to the root of the site, as in «I visit»
     * @param string $capability Capability the page asks for
     * @return void
     */
    public function i_should_not_be_able_to_open_for_lack_of(string $localurl, string $capability): void {
        $session = $this->getSession();
        $session->visit($this->locate_path((new moodle_url($localurl))->out_as_local_url(false)));
        $text = preg_replace('/\s+/u', ' ', (string)$session->getPage()->getText());

        // Away from the error page before anything can fail, so the hook after the step finds nothing to report.
        $session->visit($this->locate_path('/'));

        $expected = get_string('nopermissions', 'error', get_capability_string($capability));
        if (strpos($text, $expected) === false) {
            throw new ExpectationException(
                'The page "' . $localurl . '" did not refuse the user for lack of ' . $capability,
                $session
            );
        }
    }

    /**
     * Leave this site prepared as a catalogue provider that shares a category, as «Prepare this site» does.
     *
     * The features that are not about preparing the site start from here instead of going through its page.
     *
     * @Given this site shares the courses of the category :idnumber as a catalogue provider
     * @param string $idnumber Id number of the category
     * @return void
     */
    public function this_site_shares_the_courses_of_the_category(string $idnumber): void {
        global $DB;
        $categoryid = (int)$DB->get_field('course_categories', 'id', ['idnumber' => $idnumber], MUST_EXIST);
        $result = \local_tresipuntmarket\local\origin\site_setup::run(
            new \local_tresipuntmarket\local\origin\setup_options($categoryid)
        );
        if ($result->has_failures()) {
            throw new ExpectationException('This site could not be prepared as a catalogue provider', $this->getSession());
        }
    }
}
