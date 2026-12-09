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
 * Plugin strings are defined here 'en'.
 *
 * @package     tresipuntmarket_moodle
 * @category    string
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['catalog_desc'] = 'Courses of another Moodle site. Connects with a web service token of that site and opens each course from there, so learners use it without leaving this site.';
$string['check_remotestatus'] = 'Access of this site to the Moodle site of {$a}';
$string['check_remotestatus_expired'] = 'The access of this site to the remote site expired on {$a}: ask its administrator to renew it and enter the new token in the catalogue.';
$string['check_remotestatus_expiring'] = 'The access of this site to the remote site expires on {$a->date} ({$a->days} days): ask its administrator to renew it and enter the new token in the catalogue.';
$string['check_remotestatus_frames'] = 'The catalogue opens the courses inside the page, but the remote site does not allow frame embedding: each course shows a link to open it in a new window.';
$string['check_remotestatus_help'] = 'From the last connection test of the catalogue. To renew the access, the administrator of the remote site renews it in Catalogue provider › Clients and gives you the new token. For the frames, open the courses in a new window («How the courses open», in the catalogue) or ask the remote site to allow frame embedding.';
$string['check_remotestatus_none'] = 'Nothing to check yet: test the connection of the catalogue. A remote site older than the catalogue provider does not say it.';
$string['check_remotestatus_ok'] = 'The access of this site does not expire soon, and the courses open as the catalogue asks. Last test: {$a}.';
$string['check_remotestatus_problem'] = 'The access to the remote Moodle site needs attention';
$string['check_remotetool'] = 'LTI tool of {$a} opens its Moodle site';
$string['check_remotetool_help'] = 'In the remote site, publish the courses with the LTI enrolment and register this site in Site administration › Plugins › Enrolments › Publish as LTI tool › Tool registration. Then, here, choose in the catalogue the LTI tool that registration created. The tool URL has to be {$a}.';
$string['check_remotetool_notool'] = 'The catalogue has no LTI tool yet.';
$string['check_remotetool_ok'] = 'The LTI tool {$a->tool} opens {$a->url}.';
$string['check_remotetool_other'] = 'The LTI tool {$a->tool} opens {$a->toolurl}, not {$a->url}: the courses of this catalogue would open in another site.';
$string['check_remotetool_problem'] = 'The LTI tool of the catalogue does not open its Moodle site';
$string['connection_note_expiry'] = 'The access of this site expires on {$a->date} ({$a->days} days): ask the administrator of the remote site to renew it and enter the new token here.';
$string['connection_note_forcelogin'] = 'The remote site requires login to see anything, so the course images will not show nor be copied.';
$string['connection_note_frames'] = 'The remote site cannot be embedded in frames, so each course opens from an "Open tool" link. Enable "Allow frame embedding" there (Site administration › General › Security › HTTP security).';
$string['connection_note_invalid'] = '{$a} courses have a value in the field that is not a UUID, so they are left out.';
$string['connection_note_nolang'] = 'No course comes with its language, so the catalogue will not filter by language. The remote site gives the language forced in a course only to users who can enter it: give the user of the token moodle/course:view in the category of the courses.';
$string['connection_ok_core'] = 'The connection works: {$a->site} has {$a->count} courses with the field {$a->field}.';
$string['connection_ok_core_none'] = 'The connection works, but no visible course of {$a->site} has the field {$a->field} filled, or the user of the token cannot see it. Copy into it the UUID of each course published with the LTI enrolment, and make the field visible to everyone.';
$string['connection_ok_origin'] = 'The connection works: {$a->site} shares {$a->count} courses.';
$string['connection_ok_origin_none'] = 'The connection works, but {$a->site} shares no course yet. In that site, publish the courses of the shared category in Participants › Enrolment methods › Publish as LTI tool (LTI 1.3), and check they are visible.';
$string['deploy_desc'] = 'Each course is created here with an activity that opens the course of the other site. Keep this page open until it finishes.';
$string['deploy_title'] = 'Creating your courses';
$string['error_access'] = 'The user of the token cannot use the web services of the remote site. There, check that the external service of the token is enabled and that the user has the permission webservice/rest:use.';
$string['error_blocked'] = 'This site does not allow connecting to {$a} (Site administration › General › Security › HTTP security › cURL blocked hosts list).';
$string['error_consume'] = 'The user of the token lacks the permission local/tresipuntmarket:consume in the remote site. Give it a role with that permission in the system context.';
$string['error_function'] = 'The token cannot use {$a}. Add the function to the external service of the token in the remote site (Site administration › Server › Web services › External services).';
$string['error_http'] = '{$a->host} answered HTTP {$a->code}: the URL does not lead to a Moodle site. Use the address of the site, without /login or /my.';
$string['error_missingfunctions'] = 'The external service of the token lacks {$a}. Add them in the remote site (Site administration › Server › Web services › External services).';
$string['error_missingorigin'] = 'The token is not of the service "Tresipunt Market": it lacks {$a}. If the remote site has Tresipunt Market, create the token there for that service (Settings › Share my courses › Create a token); if not, use the mode "Only Moodle core".';
$string['error_nofunction'] = 'The remote site does not have {$a}. Check that its version of Moodle is 4.5 or later.';
$string['error_noorigin'] = 'The remote site does not have Tresipunt Market ({$a} is missing). Install it there and turn on Share my courses, or use the mode "Only Moodle core".';
$string['error_notconfigured'] = 'The catalogue has no URL or token. Enter them in the catalogue settings.';
$string['error_notjson'] = 'The answer of {$a} is not one of the web services of Moodle. Check the URL: the address of the site, without /login or /my.';
$string['error_permission'] = 'The user of the token lacks a permission in the remote site: {$a}';
$string['error_remote'] = 'The remote site answered with an error: {$a}';
$string['error_remote_client_expired'] = 'The access of this site to the remote site has expired. Ask its administrator to renew it and enter the new token here.';
$string['error_remote_client_pending'] = 'The remote site is waiting for the LTI registration of this site. Open the registration URL of the access kit in Site administration › Plugins › Activity modules › External tool › Manage tools, or ask its administrator for a new one if it no longer works.';
$string['error_remote_client_revoked'] = 'The remote site has revoked the access of this site. Ask its administrator for a new access.';
$string['error_remote_client_suspended'] = 'The remote site has suspended the access of this site. Ask its administrator to reactivate it.';
$string['error_remote_clientinactive'] = 'The remote site does not let this site read its catalogue now: {$a}';
$string['error_remote_lti'] = 'The remote site has the LTI enrolment or the LTI authentication disabled, so its courses cannot open from here. Enable both there, in Site administration › Plugins › Enrolments and › Authentication.';
$string['error_remote_nocategory'] = 'The remote site shares its courses but has no category chosen, or it no longer exists. Choose it there, in the settings of Tresipunt Market › Share my courses.';
$string['error_remote_notsharing'] = 'The remote site does not share its courses. Turn on Share my courses there, in the settings of Tresipunt Market.';
$string['error_rest'] = 'Web services or the REST protocol are disabled in {$a}. Enable them in Site administration › Server › Web services › Overview.';
$string['error_servicedisabled'] = 'The external service of the token is disabled in the remote site, or the user of the token is not one of its authorised users.';
$string['error_timeout'] = '{$a->host} did not answer within {$a->seconds} s. Check that the site is up, or raise the maximum wait.';
$string['error_tls'] = 'The certificate of {$a} is not valid for this site, so the connection is refused. The remote site needs a certificate this server trusts.';
$string['error_token'] = 'The token is not valid or has expired. Create a new one in the remote site.';
$string['error_unreachable'] = 'No Moodle site answers at {$a}. Check the URL and that this server can reach it.';
$string['import_desc'] = 'Choose the category of the new courses. Each one gets an activity that opens the course of the other site.';
$string['import_title'] = 'Where the courses go';
$string['mode'] = 'Catalogue of the remote site';
$string['mode_core'] = 'Only Moodle core: a course custom field with the UUID';
$string['mode_help'] = 'With Tresipunt Market in the remote site, the courses it shares appear here. Without it, only the courses whose custom field holds the UUID of their LTI publication.';
$string['mode_origin'] = 'Tresipunt Market in the remote site (recommended)';
$string['plugin_desc'] = 'Choose <strong>up to {$a} courses</strong> of the other Moodle site and add them to yours: learners take them here, and the content stays there.';
$string['plugin_subtitle'] = 'Courses of another Moodle site';
$string['pluginname'] = 'Moodle';
$string['privacy:metadata:moodle_remote'] = 'To show and import the courses of another Moodle site, the connector calls its web services with a token of that site. It sends no personal data and stores none: the courses open with LTI 1.3 activities, whose privacy is declared by mod_lti.';
$string['privacy:metadata:moodle_remote:query'] = 'The words typed in the search of the catalogue.';
$string['timeout'] = 'Maximum wait (seconds)';
$string['timeout_help'] = 'Time each call to the remote site can take before it fails.';
$string['token'] = 'Token';
$string['url'] = 'URL of the Moodle site';
$string['url_help'] = 'Address of the remote site, as in its $CFG->wwwroot: https://campus.example.com';
$string['uuidfield'] = 'Short name of the UUID field';
$string['uuidfield_help'] = 'Only Moodle core: course custom field of the remote site that holds the UUID of the course published as LTI tool (the "id" of its custom properties, in Course › More › Published as LTI tools). For the language of the courses to show, the user of the token needs moodle/course:view in their category.';
