@local @local_tresipuntmarket
Feature: Manage the catalogues of Tresipunt Market
  In order to offer courses of other platforms in the site
  As an administrator
  I need to create, change, disable, enable and delete catalogues in the panel

  # Without @javascript on purpose: the catalogue form and the list work without JavaScript, and with it the list
  # and the form test connections against the remote site, which these features must never call. The catalogues
  # point to example.com and no step presses «Test connection».

  Background:
    Given the following "mod_lti > tool types" exist:
      | name            | baseurl                                         | lti_ltiversion | state |
      | Campus LTI tool | https://campus.example.com/enrol/lti/launch.php | 1.3.0          | 1     |
    And I log in as "admin"

  Scenario: Create a catalogue of another Moodle site, with the colour checked
    Given I visit "/local/tresipuntmarket/panel/index.php"
    And I click on "New catalogue" "link" in the ".tpm-panel-head-actions" "css_element"
    And I should see "Where do the courses of this catalogue come from?"
    And I set the field with xpath "//input[@name='provider'][@value='moodle']" to "1"
    And I press "Next"
    And the page title should contain "New catalogue: Moodle"
    When I set the following fields to these values:
      | Name                   | Corporate campus                |
      | Short description      | Courses of the corporate campus |
      | Primary colour         | #12345G                         |
      | URL of the Moodle site | https://campus.example.com      |
      | Token                  | behattoken                      |
      | cachettl[number]       | 2                               |
      | cachettl[timeunit]     | hours                           |
      | Tool                   | Campus LTI tool                 |
      | How the courses open   | New window                      |
    And I press "Create catalogue"
    Then I should see "Write the colour as #rrggbb, for example #0f6cbf."
    # A password field comes back empty after a failed validation: the token is typed again, as a person would.
    And I set the following fields to these values:
      | Primary colour | #0F6CBF    |
      | Token          | behattoken |
    And I press "Create catalogue"
    And I should see "Catalogue «Corporate campus» created."
    And I should see "campus.example.com" in the "Corporate campus" "table_row"
    And I should see "Never" in the "Corporate campus" "table_row"
    And I click on "Edit" "link" in the "Corporate campus" "table_row"
    And the following fields match these values:
      | Name                   | Corporate campus           |
      | Primary colour         | #0f6cbf                    |
      | URL of the Moodle site | https://campus.example.com |
      | cachettl[number]       | 2                          |
      | cachettl[timeunit]     | hours                      |
      | Tool                   | Campus LTI tool            |
      | How the courses open   | New window                 |
      | Active                 | 1                          |

  Scenario: A catalogue cannot be created without its LTI tool
    Given I visit "/local/tresipuntmarket/panel/catalog.php?provider=moodle"
    And the "Tool" select box should contain "Campus LTI tool"
    When I set the following fields to these values:
      | Name                   | Corporate campus           |
      | URL of the Moodle site | https://campus.example.com |
      | Token                  | behattoken                 |
    And I press "Create catalogue"
    Then I should see "Choose an LTI 1.3 site tool."
    And the page title should contain "New catalogue: Moodle"

  Scenario: Change a catalogue
    Given the following "local_tresipuntmarket > catalogs" exist:
      | name             | url                        | ltitool         |
      | Corporate campus | https://campus.example.com | Campus LTI tool |
    And I visit "/local/tresipuntmarket/panel/index.php"
    When I click on "Edit" "link" in the "Corporate campus" "table_row"
    And the field "Token" matches value ""
    And I set the following fields to these values:
      | Name                 | Corporate academy                  |
      | Primary colour       | #0B7285                            |
      | cachettl[number]     | 30                                 |
      | cachettl[timeunit]   | minutes                            |
      | How the courses open | Embedded in the page of the course |
    And I press "Save changes"
    Then I should see "«Corporate academy» saved."
    And "Corporate academy" "table_row" should exist
    And "Corporate campus" "table_row" should not exist
    And I click on "Edit" "link" in the "Corporate academy" "table_row"
    And the following fields match these values:
      | Name                 | Corporate academy                  |
      | Primary colour       | #0b7285                            |
      | cachettl[number]     | 30                                 |
      | cachettl[timeunit]   | minutes                            |
      | Tool                 | Campus LTI tool                    |
      | How the courses open | Embedded in the page of the course |

  Scenario: Disable a catalogue and enable it again
    Given the following "local_tresipuntmarket > catalogs" exist:
      | name             | ltitool         |
      | Corporate campus | Campus LTI tool |
    And I visit "/local/tresipuntmarket/panel/index.php"
    When I click on "Disable" "link" in the "Corporate campus" "table_row"
    Then I should see "«Corporate campus» disabled: it no longer shows in the search."
    And I should see "Disabled" in the "Corporate campus" "table_row"
    And I should see "Enable" in the "Corporate campus" "table_row"
    When I click on "Enable" "link" in the "Corporate campus" "table_row"
    Then I should see "«Corporate campus» enabled: it shows in the search and it is checked in Health."
    And I should not see "Disabled" in the "Corporate campus" "table_row"

  Scenario: Delete a catalogue after its confirmation
    Given the following "local_tresipuntmarket > catalogs" exist:
      | name             | url                        | ltitool         |
      | Corporate campus | https://campus.example.com | Campus LTI tool |
      | Sales academy    | https://sales.example.com  | Campus LTI tool |
    And I visit "/local/tresipuntmarket/panel/index.php"
    When I click on "Delete" "link" in the "Corporate campus" "table_row"
    Then I should see "Delete «Corporate campus»?"
    And I should see "The LTI tool and the courses created are not touched."
    When I press "Cancel"
    Then "Corporate campus" "table_row" should exist
    When I click on "Delete" "link" in the "Corporate campus" "table_row"
    And I press "Delete the catalogue"
    Then I should see "Catalogue «Corporate campus» deleted."
    And "Corporate campus" "table_row" should not exist
    And "Sales academy" "table_row" should exist
