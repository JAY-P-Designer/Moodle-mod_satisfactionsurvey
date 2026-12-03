@mod @mod_satisfactionsurvey
Feature: Survey reports and exports
  In order to analyse and share the results
  As a teacher
  I need to see charts and export the data

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity           | name           | course | idnumber | anonymous |
      | satisfactionsurvey | Report survey  | C1     | survey1  | 0         |
    And the following "mod_satisfactionsurvey > question" exists:
      | survey | Report survey     |
      | qtype  | scale5             |
      | name   | Overall rating    |

  @javascript
  Scenario: A teacher views the reports page with charts
    Given I log in as "student1"
    And I am on the "Report survey" "satisfactionsurvey activity" page
    And I click on "4" "radio" in the "Overall rating" "fieldset"
    And I press "Submit response"
    And I log out
    And I log in as "teacher1"
    When I am on the "Report survey" "satisfactionsurvey activity" page
    And I navigate to "Reports" in current page administration
    Then I should see "Participation"
    And ".mod-satisfactionsurvey-reports [data-region=\"chart-card\"]" "css_element" should exist

  @javascript
  Scenario: A teacher exports the report as CSV
    Given I log in as "teacher1"
    And I am on the "Report survey" "satisfactionsurvey activity" page
    And I navigate to "Reports" in current page administration
    Then following "CSV" should download between "1" and "5000000" bytes
