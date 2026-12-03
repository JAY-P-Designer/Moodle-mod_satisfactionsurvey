@mod @mod_satisfactionsurvey
Feature: Build survey questions dynamically
  In order to gather the exact feedback I need
  As a teacher
  I need to add, edit, duplicate, reorder and delete questions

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
    And the following "activities" exist:
      | activity           | name           | course | idnumber | completion | completionsubmit |
      | satisfactionsurvey | Builder survey | C1     | survey1  | 2          | 1                |
    And I log in as "teacher1"
    And I am on the "Builder survey" "satisfactionsurvey activity" page

  @javascript
  Scenario: Completion requirements stay out of the question builder
    When I follow "Question builder"
    Then I should not see "Completion requirements"

  @javascript
  Scenario: Add a short text question from the palette
    When I follow "Question builder"
    And I click on "Short text" "button" in the "[data-region='question-palette']" "css_element"
    Then I should see "Save changes" exactly "1" time
    And I should see "Cancel" exactly "1" time
    And I set the field with xpath "//div[contains(@class, 'modal') and contains(@class, 'show')]//input[@name='name']" to "Overall satisfaction"
    And I click on "Save changes" "button"
    Then I should see "Overall satisfaction"

  @javascript
  Scenario: Duplicate an existing question
    Given the following "mod_satisfactionsurvey > question" exists:
      | survey | Builder survey     |
      | qtype  | likert              |
      | name   | Pace of the course |
    When I follow "Question builder"
    And I click on "Duplicate" "button" in the "Pace of the course" "list_item"
    Then I should see "Pace of the course (copy)"

  @javascript
  Scenario: Delete a question with confirmation
    Given the following "mod_satisfactionsurvey > question" exists:
      | survey | Builder survey    |
      | qtype  | shorttext          |
      | name   | Any final remarks? |
    When I follow "Question builder"
    And I click on "Delete" "button" in the "Any final remarks?" "list_item"
    And I click on "Delete" "button" in the "Delete" "dialogue"
    Then I should not see "Any final remarks?"
