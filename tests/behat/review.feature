# This file is part of Moodle - https://moodle.org/
#
# @copyright  2026 Fliega {@link http://fliega.com}
# @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

@mod @mod_lumina
Feature: Learners review pictures of others
  In order to give and get feedback
  As a learner
  I need to review pictures, and as a teacher I need to approve them

  Background:
    Given the following "users" exist:
      | username | firstname | lastname  | email               |
      | mara     | Mara      | Lindqvist | mara@example.com    |
      | ann      | Ann       | Mensah    | ann@example.com     |
      | ben      | Ben       | Tanaka    | ben@example.com     |
    And the following "courses" exist:
      | fullname    | shortname |
      | Photography | PHOTO     |
    And the following "course enrolments" exist:
      | user | course | role           |
      | mara | PHOTO  | editingteacher |
      | ann  | PHOTO  | student        |
      | ben  | PHOTO  | student        |
    And the following "activities" exist:
      | activity | course | name     | idnumber | mode     | critiquequota | requireapproval |
      | lumina   | PHOTO  | Critique | crit     | critique | 1             | 1               |
      | lumina   | PHOTO  | Salon    | blind    | blind    | 1             | 0               |
    And the following "mod_lumina > pictures" exist:
      | gallery | user | title   | status |
      | crit    | ann  | Staircase | 1      |
      | crit    | ben  | Orchard | 1      |
      | crit    | ben  | Tram    | 0      |
      | blind   | ben  | Glass   | 1      |

  @javascript @accessibility
  Scenario: A learner reviews a picture and its author reads the review
    Given I am on the "Critique" "lumina activity" page logged in as "ann"
    And I should not see "Tram"
    When I click on "Review the next picture" "button"
    And I click on "label[for=lumina-star-4]" "css_element"
    And I set the field "What works well, and what would you change?" to "The rows lead the eye to the ladder & the sky."
    And I press "Submit review"
    Then I should see "Your review is saved."
    And the page should meet accessibility standards
    And I press the escape key
    And I should see "All done."
    And I log out
    And I am on the "Critique" "lumina activity" page logged in as "ben"
    And I open the Lumina picture "Orchard"
    And I should see "The rows lead the eye to the ladder & the sky." in the ".lumina-lightbox" "css_element"

  @javascript
  Scenario: A teacher approves one picture and rejects another
    Given I am on the "Critique" "lumina activity" page logged in as "mara"
    When I click on "To approve" "button"
    And I should see "1" Lumina pictures
    And I click on "Reject" "button" in the ".lumina-card" "css_element"
    And I set the field "Reason" to "Please straighten the horizon."
    And I click on "Reject" "button" in the ".modal.show" "css_element"
    And I should see "0" Lumina pictures
    And I click on "Rejected" "button" in the ".lumina-tabs" "css_element"
    Then I should see "Tram" in the ".lumina-gallery" "css_element"
    And I log out
    And I am on the "Critique" "lumina activity" page logged in as "ben"
    And I click on "Mine" "button"
    And I open the Lumina picture "Tram"
    And I should see "Please straighten the horizon." in the ".lumina-lightbox" "css_element"

  @javascript
  Scenario: Names stay hidden in a blind exhibition
    Given I am on the "Salon" "lumina activity" page logged in as "ann"
    Then I should see "Anonymous entry" in the ".lumina-gallery" "css_element"
    And I should not see "Tanaka"
    And I log out
    And I am on the "Salon" "lumina activity" page logged in as "mara"
    And I should see "Ben Tanaka" in the ".lumina-gallery" "css_element"

  @javascript @accessibility
  Scenario: A teacher creates a gallery
    Given I log in as "mara"
    When I add a lumina activity to course "Photography" section "1" and I fill the form with:
      | Name            | Portraits            |
      | Kind of gallery | Gallery with reviews |
      | Reviews per learner | 3                |
    And I am on the "Portraits" "lumina activity" page
    Then I should see "No pictures yet. Be the first to add one."
    And the page should meet accessibility standards

  @javascript
  Scenario: A finished review still counts after its author has corrected the picture
    Given the following "mod_lumina > reactions" exist:
      | picture | user | score | feedback                              |
      | Orchard | ann  | 4     | The rows lead the eye to the ladder. |
    And I am on the "Critique" "lumina activity" page logged in as "ben"
    And I open the Lumina picture "Orchard"
    When I click on "Edit" "button" in the ".lumina-lightbox" "css_element"
    And I set the field "Title" in the ".modal.show" "css_element" to "Orchard in May"
    And I click on "Save changes" "button" in the ".modal.show" "css_element"
    Then I should see "Waits for the approval of a teacher." in the ".lumina-lightbox" "css_element"
    And I press the escape key
    And I am on the "Critique" "lumina activity" page logged in as "ann"
    And I should see "All done."
    And I should not see "Orchard"

  @javascript
  Scenario: Another form asks before it drops a note that is being written
    Given the following "mod_lumina > notes" exist:
      | picture   | user | message                 |
      | Staircase | ben  | Is this the town hall?  |
      | Staircase | mara | The railing leads well. |
    And I am on the "Critique" "lumina activity" page logged in as "ann"
    And I change viewport size to "1366x1000"
    And I open the Lumina picture "Staircase"
    And I click on "//div[contains(@class, 'lumina-thread') and contains(., 'town hall')]//button[contains(., 'Reply')]" "xpath_element"
    And I set the field "Reply" in the ".lumina-noteform" "css_element" to "No, the library"
    When I click on "//div[contains(@class, 'lumina-thread') and contains(., 'railing')]//button[contains(., 'Reply')]" "xpath_element"
    And I should see "You have written something that is not saved yet."
    And I click on "Cancel" "button" in the ".modal.show" "css_element"
    Then the field "Reply" in the ".lumina-noteform" "css_element" matches value "No, the library"
    And I click on "Save" "button" in the ".lumina-noteform" "css_element"
    And I should see "No, the library" in the ".lumina-replies" "css_element"
