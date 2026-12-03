@mod @mod_satisfactionsurvey
Feature: Administrative dashboard
  In order to monitor satisfaction across the institution
  As a manager
  I need to see aggregated KPIs and comparison charts

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email               |
      | manager1 | Manager   | One      | manager1@example.com |
    And the following "system role assigns" exist:
      | user     | course               | role    |
      | manager1 | Acceptance test site | manager |
    And the following "activities" exist:
      | activity           | name           | course | idnumber |
      | satisfactionsurvey | Dash survey    | C1     | survey1  |

  @javascript
  Scenario: A manager views the dashboard KPI cards
    Given I log in as "manager1"
    When I visit "/mod/satisfactionsurvey/dashboard.php"
    Then I should see "Surveys"
    And I should see "Participation"
    And I should see "Pending"

  @javascript
  Scenario: A manager filters the dashboard by course
    Given I log in as "manager1"
    And I visit "/mod/satisfactionsurvey/dashboard.php"
    When I select "Course 1" from the "Course" singleselect
    Then I should see "Dash survey"

  @javascript
  Scenario: A course opened from the dashboard has a contextual return route
    Given I log in as "manager1"
    And I visit "/mod/satisfactionsurvey/dashboard.php?tab=inqueritos"
    When I click on "C1" "link"
    Then I should see "Course 1"
    And "Back to SIGAQ Dashboard" "link" should exist
    When I navigate to "Back to SIGAQ Dashboard" in current page administration
    Then I should see "Survey management"
    And I should see "Dash survey"
