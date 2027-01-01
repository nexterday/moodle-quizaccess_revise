@mod @mod_quiz @quizaccess @quizaccess_revise
Feature: Connect the topics of a quiz with material
  In order to send students back to what they missed
  As a teacher
  I need to choose material for each topic

  Background:
    Given the following "users" exist:
      | username | firstname | lastname  |
      | tomas    | Tomas     | Brandl    |
      | mara     | Mara      | Lindqvist |
    And the following "courses" exist:
      | fullname  | shortname |
      | Physics 1 | PH1       |
    And the following "course enrolments" exist:
      | user  | course | role           |
      | tomas | PH1    | editingteacher |
      | mara  | PH1    | student        |
    And the following "activities" exist:
      | activity | name               | course | idnumber |
      | quiz     | Motion and energy  | PH1    | quiz1    |
      | page     | Sled on ice        | PH1    | page1    |
      | page     | Energy of a spring | PH1    | page2    |
    And the following "question categories" exist:
      | contextlevel    | reference | name   |
      | Activity module | quiz1     | Motion |
      | Activity module | quiz1     | Energy |
    And the following "questions" exist:
      | questioncategory | qtype     | name   | questiontext                           |
      | Motion           | truefalse | Sled   | A sled on ice keeps its speed.         |
      | Energy           | truefalse | Spring | A pressed spring stores energy.        |
    And quiz "Motion and energy" contains the following questions:
      | question | page |
      | Sled     | 1    |
      | Spring   | 1    |

  @javascript
  Scenario: Switch on, connect the topics and try a path
    Given I am on the "Motion and energy" "quiz activity editing" page logged in as tomas
    And I expand all fieldsets
    And I set the field "Revise before retry" to "1"
    And I press "Save and display"
    And I should see "no topic has material yet"
    When I follow "Topics and material"
    Then I should see "Topics with material: 0 of 2."
    And I should see "Suggestion: Energy of a spring"
    And I press "Use Energy of a spring"
    And I should see "Topics with material: 1 of 2."
    And I follow "Add material Motion"
    And I set the following fields to these values:
      | Material              | Sled on ice |
      | Rough time in minutes | 8           |
    And I press "Save changes"
    And I should see "Topics with material: 2 of 2."
    And I should see "8 min"
    And I follow "Try a path"
    And I set the field "1. Sled" to "1"
    And I press "Show path"
    And I should see "Sled on ice" in the ".revise-result" "css_element"
    And I should not see "Energy of a spring" in the ".revise-result" "css_element"

  @javascript
  Scenario: Topics by hand
    Given I am on the "Motion and energy" "quiz activity editing" page logged in as tomas
    And I expand all fieldsets
    And I set the field "Revise before retry" to "1"
    And I press "Save and display"
    And I follow "Topics and material"
    And I set the field "Topics come from" to "my own list (0)"
    And I press "Switch"
    And I should see "No topics yet."
    When I follow "Add topic"
    And I set the following fields to these values:
      | Name      | Newton & friends |
      | Questions | 2. Spring        |
    And I press "Save changes"
    Then I should see "Newton & friends"
    And I should see "Question 2"
    And I follow "Delete Newton & friends"
    And I press "Continue"
    And I should see "No topics yet."

  Scenario: Students have no way in
    Given I am on the "Motion and energy" "quiz activity" page logged in as mara
    Then I should not see "Topics and material"

  @javascript
  Scenario: Own values of a quiz
    Given I am on the "Motion and energy" "quiz activity editing" page logged in as tomas
    And I expand all fieldsets
    And I should not see "How strict"
    When I set the field "Revise before retry" to "1"
    And I should not see "Topics at most"
    And I set the field "How strict" to "Own values"
    And I set the following fields to these values:
      | Topics at most        | 2                          |
      | It opens anyway after | 7 days                     |
      | A topic is done when  | a short check is answered  |
      | Text above the topics | Take your time.            |
    And I press "Save and display"
    And I am on the "Motion and energy" "quiz activity editing" page
    And I expand all fieldsets
    Then the following fields match these values:
      | How strict            | Own values                 |
      | Topics at most        | 2                          |
      | It opens anyway after | 7 days                     |
      | A topic is done when  | a short check is answered  |
      | Text above the topics | Take your time.            |
