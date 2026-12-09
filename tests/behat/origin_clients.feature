@local @local_tresipuntmarket @local_tresipuntmarket_origin
Feature: Give other Moodle sites access to the catalogue of this site
  In order to decide which client sites read my courses
  As an administrator
  I need to create clients with their kit, suspend them, revoke them and choose what each one sees

  # Without @javascript on purpose: the pages of the provider work without JavaScript, and then «Renew» and «Revoke»
  # open their confirmation as a page.

  Background:
    Given the following "categories" exist:
      | name           | idnumber |
      | Shared courses | SHARED   |
    And the following "local_tresipuntmarket > published courses" exist:
      | fullname     | shortname | category |
      | Spreadsheets | sheets    | SHARED   |
      | First aid    | firstaid  | SHARED   |
    And this site shares the courses of the category "SHARED" as a catalogue provider

  Scenario: Create a client and get its kit, only once
    Given I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/origin_clients.php"
    And I click on "Create the first client" "link"
    When I set the following fields to these values:
      | Name of the client    | Campus Norte              |
      | Address of its Moodle | https://norte.example.com |
    And I press "Create the access"
    Then I should see "«Campus Norte» has access now"
    And I should see "The token is only shown now."
    And I should see "LTI registration URL"
    When I click on "Go to the record of the client" "link"
    Then I should see "Campus Norte"
    And I should see "Pending LTI registration"
    And I should see "The kit cannot be seen again"
    And I should not see "The token is only shown now."

  Scenario: Suspend a client and reactivate it
    Given the following "local_tresipuntmarket > clients" exist:
      | name         | url                       |
      | Campus Norte | https://norte.example.com |
    And I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/origin_clients.php"
    And I click on "Campus Norte" "link"
    When I press "Suspend"
    Then I should see "«Campus Norte» is suspended"
    And I should see "Suspended"
    When I press "Reactivate"
    Then I should see "«Campus Norte» is active again."

  Scenario: Revoking asks for the name of the client
    Given the following "local_tresipuntmarket > clients" exist:
      | name         |
      | Campus Norte |
    And I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/origin_clients.php"
    And I click on "Campus Norte" "link"
    When I click on "Revoke" "link" in the ".tpm-origin-head-actions" "css_element"
    And I set the field "Type «Campus Norte» to confirm" to "Campus Nort"
    And I press "Revoke the access"
    Then I should see "The name typed is not the name of the client: nothing was revoked."
    When I set the field "Type «Campus Norte» to confirm" to "Campus Norte"
    And I press "Revoke the access"
    Then I should see "The access of «Campus Norte» is revoked."
    And I should see "Revoked"

  Scenario: Choose the courses a client sees
    Given the following "local_tresipuntmarket > clients" exist:
      | name         |
      | Campus Norte |
    And I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/origin_clients.php"
    And I click on "Campus Norte" "link"
    And I click on "What it can see" "link" in the ".tpm-origin-subnav" "css_element"
    When I set the field "A selection" to "1"
    And I set the field "Spreadsheets" to "1"
    And I press "Save changes"
    Then I should see "What «Campus Norte» can see is saved."
    And I should see "Sees 1 of 2 courses"
