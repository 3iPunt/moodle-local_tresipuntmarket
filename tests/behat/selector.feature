@local @local_tresipuntmarket
Feature: Choose a catalogue of Tresipunt Market
  In order to bring courses from a catalogue
  As a user who can browse the catalogues
  I need the selector to show the enabled catalogues and hide the disabled ones

  # Without @javascript on purpose: the selector is server-side and never calls a catalogue, while the search page of a
  # catalogue asks its remote site from the browser. There are always two enabled catalogues, because with only one the
  # selector opens its search page straight away.

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | browser1 | Catalogue | Browser  | browser1@example.com |
      | user1    | Plain     | User     | user1@example.com    |
    And the following "roles" exist:
      | shortname    | name              |
      | marketviewer | Catalogue browser |
    And the following "role capability" exists:
      | role                       | marketviewer |
      | local/tresipuntmarket:view | allow        |
    And the following "system role assigns" exist:
      | user     | role         | contextlevel |
      | browser1 | marketviewer | System       |

  Scenario: The selector lists the enabled catalogues and hides the disabled ones
    Given the following "local_tresipuntmarket > catalogs" exist:
      | name             | url                         | enabled |
      | Corporate campus | https://campus.example.com  | 1       |
      | Sales academy    | https://sales.example.com   | 1       |
      | Archived courses | https://archive.example.com | 0       |
    When I log in as "browser1"
    And I visit "/local/tresipuntmarket/index.php"
    Then I should see "Which catalogue do you want to bring courses from?"
    And I should see "Corporate campus"
    And I should see "campus.example.com"
    And I should see "Sales academy"
    And I should see "sales.example.com"
    And I should not see "Archived courses"
    And I should not see "archive.example.com"

  Scenario: Administrators do not get the disabled catalogues in the selector either
    Given the following "local_tresipuntmarket > catalogs" exist:
      | name             | enabled |
      | Corporate campus | 1       |
      | Sales academy    | 1       |
      | Archived courses | 0       |
    When I log in as "admin"
    And I visit "/local/tresipuntmarket/index.php"
    Then I should see "Corporate campus"
    And I should see "Sales academy"
    And I should not see "Archived courses"

  Scenario: Without enabled catalogues the selector says that none is connected
    Given the following "local_tresipuntmarket > catalogs" exist:
      | name             | enabled |
      | Archived courses | 0       |
    When I log in as "browser1"
    And I visit "/local/tresipuntmarket/index.php"
    Then I should see "No catalogue is connected yet"
    And I should see "Ask the site administration to connect one."
    And I should not see "Archived courses"

  Scenario: A user without the permission to browse catalogues cannot open the selector
    Given the following "local_tresipuntmarket > catalogs" exist:
      | name             |
      | Corporate campus |
      | Sales academy    |
    When I log in as "user1"
    Then I should not be able to open "/local/tresipuntmarket/index.php" for lack of "local/tresipuntmarket:view"
