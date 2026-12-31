Feature: Say that I was not on a summit my photos put me on
  In order to have only summits I was on
  As the owner
  I want to say that I was not there, when the position of a photo is wrong

  Rules:
    - Its photos do not count then; its activities still do.
    - It stays in the list as not reached, so that I can take it back.
    - The map may give the summit another id later: what I said is about the summit.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the map is known
    And a photo "p1" in "Northtown" on "2015-08-20"
    And a photo "p2" in "the far north" on "2014-05-03"
    And everything is read

  Scenario: I was not there
    When the owner says that they were not on "Kettle Hill"
    And the owner looks at the summits they were on
    Then they were on "Far Rock"
    And the photos of "Kettle Hill" do not count
    When the owner looks at the peaks of "Westland"
    Then "Far Rock" is reached and "Kettle Hill" is left

  Scenario: I went there later
    Given the owner said that they were not on "Kettle Hill"
    And an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-02"
    And 5 minutes pass
    And the hub reads the activities
    When the owner looks at the summits they were on
    Then they were on "Kettle Hill, Far Rock"
    And they were on "Kettle Hill" on "2026-05-02 (a1)"

  Scenario: Taken back
    Given the owner said that they were not on "Kettle Hill"
    When the owner takes back that they were not on "Kettle Hill"
    And the owner looks at the summits they were on
    Then they were on "Kettle Hill, Far Rock"

  Scenario: The map has it under another id now
    Given the owner said that they were not on "Kettle Hill"
    And the map has no "Kettle Hill" any more, but "Kettle Hill / Teakogel" in "Northtown"
    And 30 days pass
    And everything is read
    When the owner looks at the summits they were on
    Then they were on "Far Rock"
    When the owner takes back that they were not on "Kettle Hill / Teakogel"
    And the owner looks at the summits they were on
    Then they were on "Kettle Hill / Teakogel, Far Rock"

  Scenario: Nobody was there
    When the owner says that they were not on "Low Gap"
    Then there is no such place
