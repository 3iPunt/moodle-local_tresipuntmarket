@local @local_tresipuntmarket @local_tresipuntmarket_origin
Feature: Move between the catalogues and the catalogue provider
  In order to manage both roles of this site
  As an administrator
  I need a switch between «Your catalogues» and «Catalogue provider», and the provider closed to everybody else

  # Without @javascript on purpose: the pages of the provider work without JavaScript.

  Background:
    Given the following "users" exist:
      | username  | firstname | lastname | email                 |
      | provider1 | Provider  | Manager  | provider1@example.com |
      | user1     | Plain     | User     | user1@example.com     |
    And the following "roles" exist:
      | shortname       | name             | archetype |
      | providermanager | Provider manager |           |
    And the following "role capability" exists:
      | role                                 | providermanager |
      | local/tresipuntmarket:manageprovider | allow           |
    And the following "role assigns" exist:
      | user      | role            | contextlevel | reference |
      | provider1 | providermanager | System       |           |

  Scenario: The administrator switches between the two roles and opens every tab of the provider
    Given I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/index.php"
    When I click on "Catalogue provider" "link" in the ".tpm-origin-roles" "css_element"
    Then I should see "Summary" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    And I should see "Offer your courses to other Moodle sites"
    When I click on "Clients" "link" in the ".tpm-panel-tabs" "css_element"
    Then I should see "Clients" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    When I click on "Offered courses" "link" in the ".tpm-panel-tabs" "css_element"
    Then I should see "Offered courses" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    When I click on "Settings" "link" in the ".tpm-panel-tabs" "css_element"
    Then I should see "Settings" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    And I should see "Provider settings"
    When I click on "Health" "link" in the ".tpm-panel-tabs" "css_element"
    Then I should see "Health" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    When I click on "Your catalogues" "link" in the ".tpm-origin-roles" "css_element"
    Then I should see "Catalogues" in the ".tpm-panel-tabs .nav-link.active" "css_element"

  Scenario: Whoever only manages the provider goes straight to it, without the switch nor its settings
    When I log in as "provider1"
    And I visit "/local/tresipuntmarket/panel/index.php"
    Then I should see "Summary" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    And ".tpm-origin-roles" "css_element" should not exist
    And I should not see "Settings" in the ".tpm-panel-tabs" "css_element"

  Scenario: A user without the permission to manage the provider cannot open it
    When I log in as "user1"
    Then I should not be able to open "/local/tresipuntmarket/panel/origin.php" for lack of "local/tresipuntmarket:manageprovider"
    And I should not be able to open "/local/tresipuntmarket/panel/origin_clients.php" for lack of "local/tresipuntmarket:manageprovider"
    And I should not be able to open "/local/tresipuntmarket/panel/origin_courses.php" for lack of "local/tresipuntmarket:manageprovider"
