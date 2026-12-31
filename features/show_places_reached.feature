Feature: Show which towns and summits each activity reached
  In order to say of an activity where it went, and what was new
  As another service of the hub
  I want the towns and summits of many activities at once

  Rules:
    - The towns come in the order the activity went into them, only those it reached. The summits come in the order it
      reached them.
    - A town or a summit is new to the activity that reached it first. Photos and what was said by hand do not count
      here.
    - An activity that was not looked up yet is left out: it is not one that reached nothing.
    - While a border or a peak changed and the activities are looked up again, the answer says that it is not current. So
      it does before the towns and peaks of a country I was in were read for the first time.

  Background:
    Given it is "2026-05-10 12:00" in UTC

  Scenario: Reached, and new
    Given the map is known
    And a photo "p1" in "Southtown" on "2026-04-01"
    And an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And an activity "a2", "cycling", from "Northtown" to "Southtown" on "2026-05-02"
    And the hub reads the activities
    And the hub reads the photos
    When what the activities reached is asked for
    Then "a1" reached "Northtown (new)"
    And "a1" came to the summits "Kettle Hill (new)"
    And "a2" reached "Northtown, Southtown (new)"
    And "a2" came to the summits "Kettle Hill, Low Gap (new)"
    And the answer is current

  Scenario: Nowhere, and not looked up yet
    Given the map is known
    And an indoor activity "a1", "yoga"
    And an activity "a2", "virtual_ride", from "Northtown" to "Southtown" on "2026-05-01"
    And an activity "a3", "cycling", from "Northtown" to "Southtown" on "2026-05-02"
    And the file of "a3" was not read yet
    And the hub reads the activities
    When what the activities reached is asked for
    Then "a1" reached ""
    And "a1" came to the summits ""
    And "a2" reached ""
    And "a2" came to the summits ""
    And "a3" was not looked up yet

  Scenario: Only some of them
    Given the map is known
    And an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And an activity "a2", "cycling", from "Northtown" to "Northtown" on "2026-05-02"
    And the hub reads the activities
    When what "a2" reached is asked for
    Then "a2" reached "Northtown"
    And only "a2" is answered

  Scenario: Never read
    Given the map is known
    When what the activities reached is asked for
    Then the answer is not current

  Scenario: Peaks that were never read
    Given the towns are known
    And an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And the hub reads the activities
    When what the activities reached is asked for
    Then "a1" reached "Northtown (new)"
    And the answer is not current
    When the hub reads the peaks
    And the hub reads the activities
    And what the activities reached is asked for
    Then "a1" came to the summits "Kettle Hill (new)"
    And the answer is current

  Scenario: Towns that were never read
    Given the regions are known
    And an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And the hub reads the peaks
    And the hub reads the activities
    When what the activities reached is asked for
    Then the answer is not current

  Scenario: A border changed
    Given the map is known
    And an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And the hub reads the activities
    And the map has no "Midtown" any more
    When what the activities reached is asked for
    Then the answer is not current
    When the hub reads the activities
    And what the activities reached is asked for
    Then the answer is current

  Scenario: A peak changed
    Given the map is known
    And an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And the hub reads the activities
    And the map has no "Kettle Hill" any more, but "Copper Knoll" in "Northtown"
    And 30 days pass
    And the hub reads the regions
    And the hub reads the towns
    When what the activities reached is asked for
    Then the answer is current
    When the hub reads the peaks
    And what the activities reached is asked for
    Then the answer is not current
