Feature: Show the summits I was on
  In order to see every summit I was on, also those from before I recorded where I went
  As the owner
  I want the peaks and passes my activities and my photos reached, with the days I was there

  Rules:
    - A photo counts as an activity does: it was taken there.
    - The one that was new most recently comes first.
    - What activities and photos reached on one day is one day.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the map is known

  Scenario: By an activity, by a photo, and by both
    Given an activity "a1", "hiking", from "Northtown" to "Northtown" on "2026-05-02"
    And a photo "p1" in "Northtown" on "2026-05-02"
    And a photo "p2" in "Northtown" on "2015-08-20"
    And a photo "p3" in "the far north" on "2026-05-03"
    And everything is read
    When the owner looks at the summits they were on
    Then they were on "Far Rock, Kettle Hill"
    And they were on "Kettle Hill" on "2026-05-02 (a1, p1), 2015-08-20 (p2)"
    And they were on "Far Rock" on "2026-05-03 (p3)"

  Scenario: Only one of them
    Given a photo "p1" in "Northtown" on "2015-08-20"
    And a photo "p2" in "the far north" on "2026-05-03"
    And everything is read
    When the owner looks at the summit "Kettle Hill" they were on
    Then they were on "Kettle Hill"
    When the owner looks at the summit "Low Gap" they were on
    Then they were on ""
