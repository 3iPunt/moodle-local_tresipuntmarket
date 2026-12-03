@local @local_tresipuntmarket
Feature: Open the management panel of Tresipunt Market
  In order to manage the catalogues of the site
  As an administrator
  I need to reach the panel, move between its tabs, and keep it closed to everybody else

  # Without @javascript on purpose: the panel works without JavaScript, its filters are date fields that a real
  # browser fills by locale, and nothing here needs a browser.

  Scenario: The panel opens on the Catalogues tab from the site administration
    Given I log in as "admin"
    When I navigate to "Plugins > Local plugins > Tresipunt Market > Management panel" in site administration
    Then I should see "Catalogues" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    And the page title should contain "Catalogues"
    And I should see "New catalogue" in the ".tpm-panel-head-actions" "css_element"

  Scenario: Every tab of the panel loads
    Given I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/index.php"
    When I click on "Usage" "link" in the ".tpm-panel-tabs" "css_element"
    Then I should see "Usage" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    And I should see "Usage of the catalogues"
    When I click on "Error log" "link" in the ".tpm-panel-tabs" "css_element"
    Then I should see "Error log" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    And I should see "Errors: 0"
    When I click on "Audit" "link" in the ".tpm-panel-tabs" "css_element"
    Then I should see "Audit" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    And I should see "Who did what in Tresipunt Market in the last 12 months"
    When I click on "Settings" "link" in the ".tpm-panel-tabs" "css_element"
    Then I should see "Settings" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    And I should see "General settings"
    When I click on "Health" "link" in the ".tpm-panel-tabs" "css_element"
    Then I should see "Health" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    And the page title should contain "Health"
    When I click on "Catalogues" "link" in the ".tpm-panel-tabs" "css_element"
    Then I should see "Catalogues" in the ".tpm-panel-tabs .nav-link.active" "css_element"

  Scenario: A user without the permission to manage catalogues cannot open the panel
    Given the following "users" exist:
      | username | firstname | lastname | email             |
      | user1    | Plain     | User     | user1@example.com |
    When I log in as "user1"
    Then I should not be able to open "/local/tresipuntmarket/panel/index.php" for lack of "local/tresipuntmarket:managecatalogs"
    And I should not be able to open "/local/tresipuntmarket/panel/index.php?tab=errors" for lack of "local/tresipuntmarket:managecatalogs"
    And I should not be able to open "/local/tresipuntmarket/panel/catalog.php" for lack of "local/tresipuntmarket:managecatalogs"
