@mod @mod_satisfactionsurvey
Feature: Automatic pending surveys popup
  In order to remember to answer mandatory surveys
  As a student
  I need to see a popup listing pending surveys after logging in

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity           | name             | course | idnumber | mandatory |
      | satisfactionsurvey | Mandatory survey | C1     | survey1  | 1         |
    And satisfaction survey "Mandatory survey" is "open"

  @javascript
  Scenario: The popup appears after login when a survey is pending
    Given I log in as "student1"
    When I am on "Dashboard" page
    Then I should see the pending surveys popup
    And I should see "Mandatory survey"

  @javascript
  Scenario: Choosing "Answer later" dismisses the popup for this session
    Given I log in as "student1"
    And I am on "Dashboard" page
    And I should see the pending surveys popup
    When I click on "Answer later" "button"
    And I reload the page
    Then I should not see "Satisfaction Surveys Available"
