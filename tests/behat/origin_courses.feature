@local @local_tresipuntmarket @local_tresipuntmarket_origin
Feature: Offer the courses of this site to its client sites
  In order to choose which of my courses other Moodle sites see
  As an administrator
  I need to offer and withdraw courses, and to see from each course who sees it

  # Without @javascript on purpose: Offer and Withdraw post their form; without JavaScript, Withdraw does not ask.

  Background:
    Given the following "categories" exist:
      | name           | idnumber |
      | Shared courses | SHARED   |
      | Other courses  | OTHER    |
    And the following "local_tresipuntmarket > published courses" exist:
      | fullname     | shortname | category | status   |
      | Spreadsheets | sheets    | SHARED   | disabled |
      | First aid    | firstaid  | SHARED   | enabled  |
    And the following "courses" exist:
      | fullname       | shortname | category |
      | Outside course | outside   | OTHER    |
    And this site shares the courses of the category "SHARED" as a catalogue provider

  Scenario: Offer a withdrawn course and withdraw it again
    Given I log in as "admin"
    And I visit "/local/tresipuntmarket/panel/origin_courses.php"
    And I should see "Withdrawn" in the "Spreadsheets" "table_row"
    When I click on "Offer" "button" in the "Spreadsheets" "table_row"
    Then I should see "Courses offered: 1."
    And I should see "Offered" in the "Spreadsheets" "table_row"
    When I click on "Withdraw" "button" in the "Spreadsheets" "table_row"
    Then I should see "Courses withdrawn: 1."
    And I should see "Withdrawn" in the "Spreadsheets" "table_row"

  Scenario: The page of a course says who sees it
    Given the following "local_tresipuntmarket > clients" exist:
      | name         |
      | Campus Norte |
    And I log in as "admin"
    And I am on "First aid" course homepage
    When I navigate to "Offer in the catalogue" in current page administration
    Then I should see "Who sees it"
    And I should see "1 of 1 active clients"
    And I should see "Campus Norte"
    And I should see "Sees it: it has the whole offer."

  Scenario: The page of a course outside the shared category says how to offer it
    Given I log in as "admin"
    And I am on "Outside course" course homepage
    When I navigate to "Offer in the catalogue" in current page administration
    Then I should see "This course is not in the shared category"
    And "Offer" "button" should not exist
