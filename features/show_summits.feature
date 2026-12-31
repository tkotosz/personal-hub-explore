Feature: Show the summits I reached
  In order to see which summits I reached, how often and when
  As the owner
  I want every peak and pass an activity reached, as it is told in the text of an activity

  Rules:
    - The one that was new most recently comes first, and the visits to each the latest first.
    - Photos do not count here: a visit is an activity's. With them: show_explored_summits.feature.
    - A summit the map has no more stays.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the map is known

  Scenario: The latest new one first
    Given an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And an activity "a2", "cycling", from "Southtown" to "Northtown" on "2026-05-02"
    And a photo "p1" in "the far north" on "2026-05-03"
    And the hub reads the activities
    And the hub reads the photos
    When the owner looks at the summits
    Then the summits are "Low Gap, Kettle Hill"
    And "Kettle Hill" was reached by "a2, a1 (new)"
    And "Low Gap" was reached by "a2 (new)"

  Scenario: None yet
    When the owner looks at the summits
    Then the summits are ""

  Scenario: One the map has no more
    Given an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-01"
    And the hub reads the activities
    And the map has no "Kettle Hill" any more, but "Copper Knoll" in "Midtown"
    And 30 days pass
    And everything is read
    When the owner looks at the summits
    Then the summits are "Kettle Hill"
