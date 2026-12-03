@local @local_tresipuntmarket
Feature: Review and empty the error log of Tresipunt Market
  In order to find out why a catalogue fails and keep the log tidy
  As an administrator
  I need to filter the error log and empty it, and the audit has to keep who did it

  # Without @javascript on purpose: the filter bar is a plain form whose dates a real browser would fill by locale.
  # Dates go as ##…##%F##: %d would lose its leading zero in userdate() and the filter wants YYYY-MM-DD.

  Background:
    Given the following "local_tresipuntmarket > catalogs" exist:
      | name             | url                        |
      | Corporate campus | https://campus.example.com |
      | Sales academy    | https://sales.example.com  |
    And the following "local_tresipuntmarket > errors" exist:
      | catalog          | type       | message                                | timecreated     |
      | Corporate campus | connection | The remote site did not answer in time | ##10 days ago## |
      | Corporate campus | api        | The remote site answered with HTTP 500 | ##2 days ago##  |
      | Sales academy    | deploy     | The course could not be created        | ##now##         |
    And I log in as "admin"

  Scenario: Filter the errors by type and by dates, then remove the filters
    Given I visit "/local/tresipuntmarket/panel/index.php?tab=errors"
    And I should see "Errors: 3"
    When I set the field "Type" to "Connection"
    And I press "Apply"
    Then I should see "The remote site did not answer in time" in the ".reportbuilder-table" "css_element"
    And I should not see "The remote site answered with HTTP 500" in the ".reportbuilder-table" "css_element"
    And I should not see "The course could not be created" in the ".reportbuilder-table" "css_element"
    And I should see "Delete these 1 errors"
    When I set the following fields to these values:
      | Type | All the types      |
      | From | ##5 days ago##%F## |
      | To   | ##yesterday##%F##  |
    And I press "Apply"
    Then I should see "The remote site answered with HTTP 500" in the ".reportbuilder-table" "css_element"
    And I should not see "The remote site did not answer in time" in the ".reportbuilder-table" "css_element"
    And I should not see "The course could not be created" in the ".reportbuilder-table" "css_element"
    When I click on "Clear filters" "link"
    Then I should see "The remote site did not answer in time" in the ".reportbuilder-table" "css_element"
    And I should see "The remote site answered with HTTP 500" in the ".reportbuilder-table" "css_element"
    And I should see "The course could not be created" in the ".reportbuilder-table" "css_element"
    And I should see "Empty the log"
    And the field "Type" matches value "All the types"

  Scenario: Filter the errors by catalogue
    Given I visit "/local/tresipuntmarket/panel/index.php?tab=errors"
    When I set the field "Catalogue" to "Sales academy"
    And I press "Apply"
    Then I should see "The course could not be created" in the ".reportbuilder-table" "css_element"
    And I should not see "The remote site did not answer in time" in the ".reportbuilder-table" "css_element"
    And I should not see "The remote site answered with HTTP 500" in the ".reportbuilder-table" "css_element"

  Scenario: Delete the errors the filters show, then empty the log, and find both in the audit
    Given I visit "/local/tresipuntmarket/panel/index.php?tab=errors&type=connection"
    When I click on "Delete these 1 errors" "link"
    Then I should see "Delete the 1 errors the filters show? The rest stay."
    When I press "Delete"
    Then I should see "1 errors deleted from the log."
    And I should see "Errors: 2"
    And I should not see "The remote site did not answer in time"
    And I should see "The remote site answered with HTTP 500" in the ".reportbuilder-table" "css_element"
    When I click on "Empty the log" "link"
    Then I should see "Delete the 2 errors of the log? It cannot be undone; the audit keeps who emptied it."
    When I press "Delete"
    Then I should see "2 errors deleted from the log."
    And I should see "Errors: 0"
    And "Empty the log" "link" should not exist
    When I click on "Audit" "link" in the ".tpm-panel-tabs" "css_element"
    Then the following should exist in the "reportbuilder-table" table:
      | User       | Action            | Detail                                      |
      | Admin User | Error log emptied | 1 errors deleted: those the filters showed. |
      | Admin User | Error log emptied | 2 errors deleted.                           |

  Scenario: Cancelling the confirmation keeps the errors
    Given I visit "/local/tresipuntmarket/panel/index.php?tab=errors"
    When I click on "Empty the log" "link"
    And I press "Cancel"
    Then I should see "Errors: 3"
    And I should see "The course could not be created" in the ".reportbuilder-table" "css_element"
