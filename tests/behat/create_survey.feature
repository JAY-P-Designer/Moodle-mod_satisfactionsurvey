@mod @mod_satisfactionsurvey
Feature: Create a Satisfaction Survey activity
  In order to collect structured feedback
  As a teacher
  I need to be able to add a Satisfaction Survey activity to my course

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |

  @javascript
  Scenario: A teacher adds a Satisfaction Survey to a course
    Given I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    When I add a "satisfactionsurvey" activity to course "Course 1" section "1" and I fill the form with:
      | Name                | End of term survey       |
      | Description         | Tell us how the term was |
      | Curricular unit      | Algorithms I              |
      | Response required   | 1                         |
      | Single response     | 1                         |
      | Anonymous responses | 1                         |
    Then I should see "End of term survey"

  @javascript
  Scenario: The activity respects the standard course view
    Given the following "activities" exist:
      | activity            | name          | course | idnumber |
      | satisfactionsurvey  | Quick survey  | C1     | survey1  |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    When I follow "Quick survey"
    Then I should see "Quick survey"
