@local @local_tresipuntmarket @local_tresipuntmarket_origin
Feature: Prepare this site as a catalogue provider
  In order to offer my courses to other Moodle sites without knowing about web services, roles nor LTI
  As an administrator
  I need «Prepare this site» to do what is missing, and to say what it did

  Background:
    Given the following "categories" exist:
      | name           | idnumber |
      | Shared courses | SHARED   |

  # With JavaScript: the category is an autocomplete, and Behat only fills one with JavaScript (behat_form_autocomplete).
  # Without it, the page works with the plain select underneath.
  @javascript
  Scenario: The administrator prepares the site with an existing category
    Given I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/origin.php"
    When I click on "Prepare this site" "link"
    Then I should see "What is going to be done"
    And I should see "Settings of the whole site change."
    When I set the field "Category" to "Shared courses"
    And I press "Prepare"
    Then I should see "Done: this site shares your courses"
    And I should see "Done" in the ".tpm-origin" "css_element"
    When I visit "/local/tresipuntmarket/panel/origin.php"
    Then I should see "Ready to share"

  Scenario: A prepared site has nothing to repair
    Given this site shares the courses of the category "SHARED" as a catalogue provider
    And I log in as "admin"
    When I visit "/local/tresipuntmarket/panel/origin_setup.php"
    Then I should see "Review and repair the settings"
    And I should see "Nothing has changed: everything is as you left it."

  Scenario: Whoever cannot configure the site sees what is missing but cannot prepare it
    Given the following "users" exist:
      | username  | firstname | lastname | email                 |
      | provider1 | Provider  | Manager  | provider1@example.com |
    And the following "roles" exist:
      | shortname       | name             | archetype |
      | providermanager | Provider manager |           |
    And the following "role capability" exists:
      | role                                 | providermanager |
      | local/tresipuntmarket:manageprovider | allow           |
    And the following "role assigns" exist:
      | user      | role            | contextlevel | reference |
      | provider1 | providermanager | System       |           |
    When I log in as "provider1"
    And I visit "/local/tresipuntmarket/panel/origin_setup.php"
    Then I should see "ask someone who can configure the site"
    And "Prepare" "button" should not exist
