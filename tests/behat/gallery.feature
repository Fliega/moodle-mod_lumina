# This file is part of Moodle - https://moodle.org/
#
# @copyright  2026 Fliega {@link http://fliega.com}
# @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

@mod @mod_lumina
Feature: Learners share pictures in a gallery
  In order to learn from the work of others
  As a learner
  I need to add pictures, look at them and talk about them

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
      | activity | course | name | idnumber |
      | lumina   | PHOTO  | Wall | wall     |
    And the following "mod_lumina > pictures" exist:
      | gallery | user | title         | caption            | alttext             | tags        |
      | wall    | ben  | Harbour       | Boats before noon. | Boats in a harbour  | sea, boats  |
      | wall    | ben  | Ridge & cloud | Seen from the hut. | A ridge above fog   | mountain    |

  @javascript @accessibility
  Scenario: A learner adds a picture and removes it again
    Given I am on the "Wall" "lumina activity" page logged in as "ann"
    And I should see "2" Lumina pictures
    When I click on "Add pictures" "button"
    And I drop a picture called "night-market.jpg" into the Lumina gallery
    And I set the field "Title" in the ".lumina-queue" "css_element" to "Night & <market>"
    And I set the field "What can be seen on it?" to "A yellow stall"
    And I press "Upload 1 picture"
    Then I should see "3" Lumina pictures
    And I should see "Night & <market>" in the ".lumina-gallery" "css_element"
    And the page should meet accessibility standards
    And I open the Lumina picture "Night & <market>"
    And I click on "Delete" "button" in the ".lumina-lightbox" "css_element"
    And I click on "Delete" "button" in the ".modal.show" "css_element"
    And I should see "2" Lumina pictures

  @javascript @accessibility
  Scenario: Learners like a picture and pin a note to it
    Given I am on the "Wall" "lumina activity" page logged in as "ann"
    When I open the Lumina picture "Harbour"
    And I should see "Boats before noon." in the ".lumina-lightbox" "css_element"
    And I click on "Pin a note" "button"
    And I press the enter key
    And I set the field "Your note" to "Look at the <ropes> & the light"
    And I click on "Save" "button" in the ".lumina-noteform" "css_element"
    Then I should see "Look at the <ropes> & the light" in the ".lumina-lightbox" "css_element"
    And the page should meet accessibility standards
    And I press the escape key
    And I log out
    And I am on the "Wall" "lumina activity" page logged in as "ben"
    And I open the Lumina picture "Harbour"
    And I should see "Ann Mensah" in the ".lumina-lightbox" "css_element"

  @javascript
  Scenario: Pictures are found by words and tags
    Given I am on the "Wall" "lumina activity" page logged in as "ann"
    When I set the field "Search pictures" to "ridge &"
    Then I should see "1" Lumina pictures
    And I set the field "Search pictures" to ""
    And I should see "2" Lumina pictures
    And I click on ".lumina-chip[data-tag=boats]" "css_element"
    And I should see "1" Lumina pictures
    And I should see "Harbour" in the ".lumina-gallery" "css_element"

  @javascript
  Scenario: Guests look but do not touch
    Given I am on the "Photography" "enrolment methods" page logged in as "mara"
    And I click on "Enable" "link" in the "Guest access" "table_row"
    And I log out
    When I am on the "Wall" "lumina activity" page logged in as "guest"
    Then I should see "2" Lumina pictures
    And "Add pictures" "button" should not exist
    And I open the Lumina picture "Harbour"
    And "Pin a note" "button" should not be visible

  @javascript
  Scenario: A note survives the end of the session and is saved after a new login in another tab
    Given the following "users" exist:
      | username        | firstname | lastname    | email            |
      | marybrindlewood | Mary      | Brindlewood | mary@example.com |
    And the following "course enrolments" exist:
      | user            | course | role    |
      | marybrindlewood | PHOTO  | student |
    And the following "mod_lumina > notes" exist:
      | picture | user | message              |
      | Harbour | ann  | Where was this taken? |
    And I am on the "Wall" "lumina activity" page logged in as "marybrindlewood"
    And I change viewport size to "1366x1000"
    And I open the Lumina picture "Harbour"
    And I click on "Reply" "button" in the ".lumina-lightbox" "css_element"
    And I set the field "Reply" in the ".lumina-noteform" "css_element" to "In Bergen, p<0.05 that I am wrong"
    When the session of "marybrindlewood" ends beside the Lumina gallery
    And I click on "Save" "button" in the ".lumina-noteform" "css_element"
    Then I should see "Your session has ended." in the ".lumina-lightbox" "css_element"
    And I open the Lumina gallery in a second tab
    And I set the field "Username" to "marybrindlewood"
    And I set the field "Password" to "marybrindlewood"
    And I press "Log in"
    And I should see "2" Lumina pictures
    And I switch to the main tab
    And I click on "Save" "button" in the ".lumina-noteform" "css_element"
    And I should see "In Bergen, p<0.05 that I am wrong" in the ".lumina-replies" "css_element"
    And I reload the page
    And I open the Lumina picture "Harbour"
    And I should see "In Bergen, p<0.05 that I am wrong" in the ".lumina-replies" "css_element"

  @javascript
  Scenario: Two pictures are uploaded as before and after
    Given I am on the "Wall" "lumina activity" page logged in as "ann"
    When I click on "Add pictures" "button"
    And I drop a picture called "facade-2019.jpg" into the Lumina gallery
    And I drop a picture called "facade-2026.jpg" into the Lumina gallery
    And I click on "Show these two as before and after" "checkbox"
    And I press "Upload 2 pictures"
    Then I should see "3" Lumina pictures
    And I reload the page
    And I should see "3" Lumina pictures
    And I should see "Before and after" in the "//article[contains(., 'facade 2026')]" "xpath_element"
    And I should not see "facade 2019" in the ".lumina-gallery" "css_element"

  @javascript
  Scenario: Learners of separate groups see their own group, and the teacher chooses one
    Given the following "groups" exist:
      | name   | course | idnumber |
      | Monday | PHOTO  | mon      |
      | Friday | PHOTO  | fri      |
    And the following "group members" exist:
      | user | group |
      | ann  | mon   |
      | ben  | fri   |
    And the following "activities" exist:
      | activity | course | name     | idnumber | groupmode |
      | lumina   | PHOTO  | Two rows | rows     | 1         |
    And the following "mod_lumina > pictures" exist:
      | gallery | user | title          |
      | rows    | ann  | Monday morning |
      | rows    | ben  | Friday evening |
      | rows    | mara | Example        |
    And the following "mod_lumina > notes" exist:
      | picture | user | message                |
      | Example | ben  | What does Friday want? |
    When I am on the "Two rows" "lumina activity" page logged in as "ann"
    Then I should see "2" Lumina pictures
    And I should see "Monday morning"
    And I should not see "Friday evening"
    And I open the Lumina picture "Example"
    And I should see "Mara Lindqvist" in the ".lumina-lightbox" "css_element"
    And I should not see "What does Friday want?"
    And I press the escape key
    And I am on the "Two rows" "lumina activity" page logged in as "mara"
    And I should see "3" Lumina pictures
    And I select "Friday" from the "Separate groups" singleselect
    And I should see "1" Lumina pictures
    And I should see "Friday evening"
