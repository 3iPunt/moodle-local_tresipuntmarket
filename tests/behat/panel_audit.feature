@local @local_tresipuntmarket
Feature: Find who did what in Tresipunt Market
  In order to know who changed the catalogues and the error log
  As an administrator
  I need to filter the audit by catalogue, by user and by action

  # Without @javascript on purpose: the filter bar is a plain form and the audit is server-side Report builder.
  # The events come from the panel itself, as in real use: the standard log writes them at the end of each request.

  Background:
    Given the following "users" exist:
      | username    | firstname | lastname | email                   |
      | marketadmin | Market    | Editor   | marketadmin@example.com |
    # The panel is a page of the site administration: besides managing catalogues, it needs moodle/site:config.
    And the following "roles" exist:
      | shortname   | name                    |
      | marketadmin | Catalogue administrator |
    And the following "role capability" exists:
      | role                                 | marketadmin |
      | moodle/site:config                   | allow       |
      | local/tresipuntmarket:managecatalogs | allow       |
    And the following "system role assigns" exist:
      | user        | role        | contextlevel |
      | marketadmin | marketadmin | System       |
    And the following "local_tresipuntmarket > catalogs" exist:
      | name             | url                        |
      | Corporate campus | https://campus.example.com |
      | Sales academy    | https://sales.example.com  |
    And the following "local_tresipuntmarket > errors" exist:
      | catalog          | type       | message                                |
      | Corporate campus | connection | The remote site did not answer in time |
    And I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/index.php"
    And I click on "Disable" "link" in the "Corporate campus" "table_row"
    And I visit "/local/tresipuntmarket/panel/index.php?tab=errors"
    And I click on "Empty the log" "link"
    And I press "Delete"
    And I log out
    And I log in as "marketadmin"
    And I visit "/local/tresipuntmarket/panel/index.php"
    And I click on "Disable" "link" in the "Sales academy" "table_row"
    And I click on "Enable" "link" in the "Sales academy" "table_row"
    And I click on "Audit" "link" in the ".tpm-panel-tabs" "css_element"

  Scenario: The audit lists the actions of every administrator
    Then the following should exist in the "reportbuilder-table" table:
      | User          | Action             | Catalogue        | Detail                            |
      | Admin User    | Catalogue disabled | Corporate campus | It no longer shows in the search. |
      | Admin User    | Error log emptied  |                  | 1 errors deleted.                 |
      | Market Editor | Catalogue disabled | Sales academy    | It no longer shows in the search. |
      | Market Editor | Catalogue enabled  | Sales academy    | It shows in the search again.     |

  Scenario: Filter the audit by catalogue
    When I set the field "Catalogue" to "Corporate campus"
    And I press "Apply"
    Then the following should exist in the "reportbuilder-table" table:
      | User       | Action             | Catalogue        |
      | Admin User | Catalogue disabled | Corporate campus |
    And the following should not exist in the "reportbuilder-table" table:
      | Action            | Catalogue     |
      | Catalogue enabled | Sales academy |
    And I should not see "Error log emptied" in the ".reportbuilder-table" "css_element"
    And I should see "Clear filters"

  Scenario: Filter the audit by user
    When I set the field "User" to "Editor"
    And I press "Apply"
    Then the following should exist in the "reportbuilder-table" table:
      | User          | Action             | Catalogue     |
      | Market Editor | Catalogue disabled | Sales academy |
      | Market Editor | Catalogue enabled  | Sales academy |
    And I should not see "Admin User" in the ".reportbuilder-table" "css_element"

  Scenario: Filter the audit by action, then remove the filters
    When I set the field "Action" to "Error log emptied"
    And I press "Apply"
    Then the following should exist in the "reportbuilder-table" table:
      | User       | Action            | Detail            |
      | Admin User | Error log emptied | 1 errors deleted. |
    And I should not see "Catalogue disabled" in the ".reportbuilder-table" "css_element"
    And I should not see "Catalogue enabled" in the ".reportbuilder-table" "css_element"
    When I click on "Clear filters" "link"
    Then the following should exist in the "reportbuilder-table" table:
      | User          | Action             | Catalogue        |
      | Admin User    | Catalogue disabled | Corporate campus |
      | Market Editor | Catalogue enabled  | Sales academy    |
