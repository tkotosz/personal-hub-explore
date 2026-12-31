Feature: Show which towns each activity reached
  In order to say of an activity where it went, and what was new
  As another service of the hub
  I want the towns of many activities at once

  Rules:
    - The towns come in the order the activity went into them, only those it reached.
    - A town is new to the activity that reached it first. Photos and what was said by hand do not count here.
    - An activity that was not looked up yet is left out: it is not one without towns.
    - While a border changed and the activities are looked up again, the answer says that it is not current.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the towns are known

  Scenario: Reached, and new
    Given a photo "p1" in "Southtown" on "2026-04-01"
    And an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And an activity "a2", "cycling", from "Northtown" to "Southtown" on "2026-05-02"
    And the hub reads the activities
    And the hub reads the photos
    When the towns the activities reached are asked for
    Then "a1" reached "Northtown (new)"
    And "a2" reached "Northtown, Southtown (new)"
    And the answer is current

  Scenario: Nowhere, and not looked up yet
    Given an indoor activity "a1", "yoga"
    And an activity "a2", "virtual_ride", from "Northtown" to "Southtown" on "2026-05-01"
    And an activity "a3", "cycling", from "Northtown" to "Southtown" on "2026-05-02"
    And the file of "a3" was not read yet
    And the hub reads the activities
    When the towns the activities reached are asked for
    Then "a1" reached ""
    And "a2" reached ""
    And "a3" was not looked up yet

  Scenario: Only some of them
    Given an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And an activity "a2", "cycling", from "Northtown" to "Northtown" on "2026-05-02"
    And the hub reads the activities
    When the towns "a2" reached are asked for
    Then "a2" reached "Northtown"
    And only "a2" is answered

  Scenario: Never read
    When the towns the activities reached are asked for
    Then the answer is not current

  Scenario: A border changed
    Given an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And the hub reads the activities
    And the map has no "Midtown" any more
    When the towns the activities reached are asked for
    Then the answer is not current
    When the hub reads the activities
    And the towns the activities reached are asked for
    Then the answer is current
