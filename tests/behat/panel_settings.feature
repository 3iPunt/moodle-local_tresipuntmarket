@local @local_tresipuntmarket
Feature: Change the settings of the catalogues in the panel
  In order to adjust how this site brings courses from others
  As an administrator
  I need the Settings tab of the panel with the settings of the catalogues, and the sharing of courses in the provider

  Scenario: The Settings tab has the settings of the catalogues, and «Share my courses» is in Provider › Settings
    When I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/index.php?tab=settings"
    Then I should see "Settings" in the ".tpm-panel-tabs .nav-link.active" "css_element"
    And I should see "Catalogue"
    And I should not see "Offer courses to other Moodle sites"
    And I should not see "Access of other Moodle sites"
    And I visit "/local/tresipuntmarket/panel/origin_settings.php"
    And I should see "Share my courses"
    And I should see "Offer courses to other Moodle sites"
    And I should see "Shared category"
