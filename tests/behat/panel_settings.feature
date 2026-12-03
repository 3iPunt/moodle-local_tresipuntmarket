@local @local_tresipuntmarket
Feature: See who can read the courses this site shares
  In order to control which client sites use the courses of this site
  As an administrator
  I need the Settings tab of the panel to list the tokens of the sharing service

  Scenario: The Settings tab lists the tokens of the sharing service and what comes next
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | client1  | Client    | Campus   | client1@example.com |
    # The service of «Share my courses» comes with the plugin; its short name is local_tresipuntmarket.
    And the following "core_webservice > Tokens" exist:
      | user    | service               | name           |
      | client1 | local_tresipuntmarket | Partner campus |
    When I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/index.php?tab=settings"
    Then I should see "Share my courses"
    And I should see "Access of other Moodle sites"
    And I should see "Partner campus" in the ".tpm-share-tokens-table" "css_element"
    And I should see "Client Campus" in the ".tpm-share-tokens-table" "css_element"
    And I should see "No expiry" in the ".tpm-share-tokens-table" "css_element"
    And I should see "Revoke" in the ".tpm-share-tokens-table" "css_element"
    And I should see "Coming soon" in the ".tpm-share-access-next" "css_element"
    And I should see "Your course shop" in the ".tpm-share-access-next" "css_element"

  Scenario: Without tokens the Settings tab says that no client site has one
    When I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/index.php?tab=settings"
    Then I should see "No client site has a token of this service yet."
    And ".tpm-share-tokens-table" "css_element" should not exist
    And I should see "Coming soon" in the ".tpm-share-access-next" "css_element"
