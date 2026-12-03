@local @local_tresipuntmarket @javascript
Feature: Filter the courses of a catalogue by duration
  In order to find courses that fit the time my team has
  As a user who can browse the catalogues
  I need to choose a range of durations, see how many courses it leaves before applying it, and remove it

  # The catalogue is of the Moodle connector in the core mode with its courses already in its cache: the search page
  # never calls the remote site. Durations of 10, 30, 90 and 180 min give bars of 9 min from 10 min to 3 h.

  Background:
    Given the following "local_tresipuntmarket > catalogs" exist:
      | name             | mode | enabled |
      | Corporate campus | core | 1       |
    And the following "local_tresipuntmarket > cached courses" exist:
      | catalog          | name             | minutes |
      | Corporate campus | Quick tips       | 10      |
      | Corporate campus | Team meetings    | 30      |
      | Corporate campus | Leading people   | 90      |
      | Corporate campus | Project planning | 180     |
      | Corporate campus | Open course      |         |

  Scenario: Choose a minimum duration with the keyboard, apply it and remove it
    Given I log in as "admin"
    And I visit "/local/tresipuntmarket/index.php"
    And I should see "Quick tips"
    When I click on "Any duration" "button"
    Then I should see "4 courses · from 10 min to 3 h"
    And I should see "1 courses have no duration: they are left out when you filter by duration."
    And I should see "Show 5 courses"
    When I press the right key
    And I press the right key
    And I press the right key
    Then I should see "Show 2 courses"
    When I press the enter key
    Then I should see "Over 37 min"
    And I should see "Leading people"
    And I should see "Project planning"
    And I should not see "Quick tips"
    And I should not see "Open course"
    When I click on "Remove the duration filter: Over 37 min" "button"
    Then I should see "Any duration"
    And I should see "Quick tips"
    And I should see "Open course"
