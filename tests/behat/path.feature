@mod @mod_quiz @quizaccess @quizaccess_revise
Feature: Look at missed topics again before the next attempt
  In order to do better in the next attempt
  As a student
  I need to see what to look at again and to open the quiz by doing so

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

  Scenario: Work first
    Given the following "quizaccess_revise > rules" exist:
      | quiz              | preset    |
      | Motion and energy | workfirst |
    And the following "quizaccess_revise > materials" exist:
      | quiz              | topic  | activity | minutes |
      | Motion and energy | Motion | page1    | 1       |
      | Motion and energy | Energy | page2    | 60      |
    When I am on the "Motion and energy" "quiz activity" page logged in as mara
    Then I should see "Attempt quiz"
    And user "mara" has attempted "Motion and energy" with responses:
      | slot | response |
      | 1    | False    |
      | 2    | False    |
    And I reload the page
    And I should see "Before attempt 2, look at 2 topics again."
    And "Re-attempt quiz" "button" should not exist
    And I follow "Go to the topics"
    And I should see "2 topics to look at again"
    And I should see "Opens after the last topic"
    # One minute of material needs 15 seconds.
    And I press "Done, next topic"
    And I should see "Look at the material a little longer"

  @javascript @accessibility
  Scenario: Mastery with a written answer and an own question
    Given the following "quizaccess_revise > rules" exist:
      | quiz              | preset  |
      | Motion and energy | mastery |
    And the following "quizaccess_revise > materials" exist:
      | quiz              | topic  | activity | question                       | answers                       |
      | Motion and energy | Motion | page1    |                                |                               |
      | Motion and energy | Energy | page2    | How much for twice as far?     | Four times\|Twice\|The same |
    And user "mara" has attempted "Motion and energy" with responses:
      | slot | response |
      | 1    | False    |
      | 2    | False    |
    When I am on the "Motion and energy" "quiz activity" page logged in as mara
    And I follow "Go to the topics"
    Then the page should meet accessibility standards
    And I set the field "In one sentence: what did you have wrong?" to "No"
    And I press "Done, next topic"
    And I should see "Write a whole sentence"
    And the field "In one sentence: what did you have wrong?" matches value "No"
    # The words stay when the page is left without sending them.
    And I set the field "In one sentence: what did you have wrong?" to "I thought v<c & p<0.05 need a push."
    And I follow "Back to the quiz"
    And I follow "Go to the topics"
    And the field "In one sentence: what did you have wrong?" matches value "I thought v<c & p<0.05 need a push."
    And I press "Done, next topic"
    And I should see "How much for twice as far?"
    And I set the field "Twice" to "1"
    And I press "Done"
    And I should see "That is not right."
    And I set the field "Four times" to "1"
    And I press "Done"
    And I should see "All done."
    And I follow "Attempt 2"
    And "Re-attempt quiz" "button" should exist

  Scenario: Gentle
    Given the following "quizaccess_revise > rules" exist:
      | quiz              | preset |
      | Motion and energy | gentle |
    And the following "quizaccess_revise > materials" exist:
      | quiz              | topic  | activity | minutes |
      | Motion and energy | Motion | page1    | 1       |
    And user "mara" has attempted "Motion and energy" with responses:
      | slot | response |
      | 1    | False    |
      | 2    | True     |
    When I am on the "Motion and energy" "quiz activity" page logged in as mara
    Then I should see "After your last attempt there is one topic to look at again."
    And "Re-attempt quiz" "button" should exist
    And I follow "Go to the topics"
    And I should see "You can start attempt 2 at any time."
    And I am on the "Motion and energy" "quiz activity" page
    And I press "Re-attempt quiz"
    And I should see "A sled on ice keeps its speed."

  Scenario: Nobody else gets in
    Given the following "quizaccess_revise > rules" exist:
      | quiz              | preset |
      | Motion and energy | gentle |
    And the following "quizaccess_revise > materials" exist:
      | quiz              | topic  | activity |
      | Motion and energy | Motion | page1    |
    And user "mara" has attempted "Motion and energy" with responses:
      | slot | response |
      | 1    | False    |
      | 2    | True     |
    When I am on the "Motion and energy" "quiz activity" page logged in as mara
    Then I should see "there is one topic to look at again"
    And "Re-attempt quiz" "button" should exist
    And I log out
    And I am on the "Motion and energy" "quiz activity" page logged in as tomas
    And I should not see "to look at again"

  @javascript
  Scenario: Ask for help with a topic that came up again
    Given the following "activities" exist:
      | activity | name                    | course | idnumber |
      | forum    | Questions about physics | PH1    | forum1   |
    And the following "quizaccess_revise > rules" exist:
      | quiz              | preset |
      | Motion and energy | gentle |
    And the following "quizaccess_revise > materials" exist:
      | quiz              | topic  | activity |
      | Motion and energy | Motion | page1    |
    And I am on the "Motion and energy" "quiz activity" page logged in as tomas
    And I follow "Topics and material"
    And I set the field "The button leads to" to "Questions about physics"
    And I press "Save"
    And the field "The button leads to" matches value "Questions about physics"
    And user "mara" has attempted "Motion and energy" with responses:
      | slot | response |
      | 1    | False    |
      | 2    | True     |
    When I am on the "Motion and energy" "quiz activity" page logged in as mara
    And I follow "Go to the topics"
    Then I should not see "Ask for help"
    And user "mara" has attempted "Motion and energy" with responses:
      | slot | response |
      | 1    | False    |
      | 2    | True     |
    And I reload the page
    And I set the field "Write the topic into my question" to "1"
    And I press "Ask for help"
    And the field "Message" matches expression "/topic \"Motion\"/"

  @javascript @accessibility
  Scenario: Let a student through
    Given the following "quizaccess_revise > rules" exist:
      | quiz              | preset  |
      | Motion and energy | mastery |
    And the following "quizaccess_revise > materials" exist:
      | quiz              | topic  | activity |
      | Motion and energy | Motion | page1    |
    And user "mara" has attempted "Motion and energy" with responses:
      | slot | response |
      | 1    | False    |
      | 2    | True     |
    And I am on the "Motion and energy" "quiz activity" page logged in as mara
    And I should not see "Re-attempt quiz"
    When I am on the "Motion and energy" "quiz activity" page logged in as tomas
    And I follow "How students get on"
    Then I should see "Done: 0 of 1 topics." in the "Mara" "list_item"
    And I should see "Attempt 2 waits for the topics." in the "Mara" "list_item"
    And the page should meet accessibility standards
    And I click on "Let through" "link" in the "Mara" "list_item"
    And I set the field "Reason" to "Was ill & p<0.05"
    And I press "Save changes"
    And I should see "Was ill & p<0.05"
    And I should see "Attempt 2 is open." in the "Mara" "list_item"
    And I am on the "Motion and energy" "quiz activity" page logged in as mara
    And I should see "Re-attempt quiz"
