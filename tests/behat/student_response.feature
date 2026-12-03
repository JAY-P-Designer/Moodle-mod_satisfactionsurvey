@mod @mod_satisfactionsurvey
Feature: Respond to a Satisfaction Survey
  In order to give my feedback
  As a student
  I need to fill in and submit the dynamic response form

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                 |
      | student1 | Student   | One      | student1@example.com  |
      | teacher1 | Teacher   | One      | teacher1@example.com  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity           | name           | course | idnumber | anonymous | completion | completionsubmit |
      | satisfactionsurvey | Course survey  | C1     | survey1  | 0         | 2          | 1                |
    And the following "mod_satisfactionsurvey > question" exists:
      | survey | Course survey       |
      | qtype  | likert               |
      | name   | The pace was good   |

  @javascript
  Scenario: A student submits a response
    Given I log in as "student1"
    And I am on the "Course survey" "satisfactionsurvey activity" page
    When I click on "Agree" "radio" in the "The pace was good" "fieldset"
    And I press "Submit response"
    Then I should see "Response recorded"

  @javascript
  Scenario: A single-response survey cannot be answered twice
    Given I log in as "student1"
    And I am on the "Course survey" "satisfactionsurvey activity" page
    And I click on "Agree" "radio" in the "The pace was good" "fieldset"
    And I press "Submit response"
    When I am on the "Course survey" "satisfactionsurvey activity" page
    Then I should see "already submitted your response"

  @javascript
  Scenario: Cancelling a response returns the student to My courses
    Given I log in as "student1"
    And I am on the "Course survey" "satisfactionsurvey activity" page
    When I press "Cancel"
    Then I should be on site page "/my/courses.php"

  @javascript
  Scenario: A student sees the course-teacher question
    Given the following "mod_satisfactionsurvey > question" exists:
      | survey   | Course survey       |
      | qtype    | teacher             |
      | name     | Responsible teacher |
      | required | 1                   |
    And I log in as "student1"
    When I am on the "Course survey" "satisfactionsurvey activity" page
    Then I should see "Responsible teacher"
    # The only eligible teacher is selected automatically.
    And I should see "Teacher One"
    And I should see "Teacher identified automatically"
    And I should not see "Add another teacher"
