@mod @mod_satisfactionsurvey
Feature: Course blocking by pending mandatory surveys
  In order to enforce timely feedback
  As the system
  I need to block course content until mandatory surveys are answered

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name        | course | idnumber |
      | page     | Course page | C1     | page1    |
    And the following "activities" exist:
      | activity           | name             | course | idnumber | mandatory |
      | satisfactionsurvey | Blocking survey  | C1     | survey1  | 1         |
    And satisfaction survey "Blocking survey" is "blocking"

  @javascript
  Scenario: A student is redirected away from blocked course content
    Given I log in as "student1"
    When I am on the "Course page" "page activity" page
    Then I should see the satisfaction survey blocked notice

  @javascript
  Scenario: A teacher is exempt and never blocked
    Given I log in as "teacher1"
    When I am on the "Course page" "page activity" page
    Then I should see "Course page"

  @javascript
  Scenario: Answering the survey lifts the block immediately without logout
    Given the following "mod_satisfactionsurvey > question" exists:
      | survey | Blocking survey |
      | qtype  | likert           |
      | name   | Quick check      |
    And I log in as "student1"
    And I am on the "Course page" "page activity" page
    And I should see the satisfaction survey blocked notice
    When I click on "Ver Inquéritos Pendentes" "link"
    And I click on "Responder" "link" in the "Blocking survey" "table_row"
    And I click on "Agree" "radio" in the "Quick check" "fieldset"
    And I press "Submit response"
    And I am on the "Course page" "page activity" page
    Then I should see "Course page"
    And I should not see the satisfaction survey blocked notice
