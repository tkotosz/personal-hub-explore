Feature: Show the peaks of a country
  In order to pick the next one to climb
  As the owner
  I want every peak of a country, those I reached and those still to reach

  Rules:
    - Every named peak of the country counts, small hills too; passes do not.
    - One is reached when an activity or a photo reached it.
    - The map has some summits twice, close together with the name of one in the other's. When one of the two was
      reached, the other is left out: it is not another summit to reach.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the map is known
    And an activity "a1", "hiking", from "Northtown" to "Southtown" on "2026-05-01"
    And the hub reads the activities

  Scenario: Reached, and still to reach
    When the owner looks at the peaks of "Westland"
    Then "Kettle Hill" is reached and "Far Rock" is left

  Scenario: Reached by a photo
    Given a photo "p1" in "the far north" on "2015-08-20"
    And the hub reads the photos
    When the owner looks at the peaks of "Westland"
    Then "Kettle Hill, Far Rock" is reached and "" is left

  Scenario: The same summit twice
    Given the map has the peak "Kettle Hill / Teakogel" in "Northtown" now
    And 30 days pass
    And everything is read
    When the owner looks at the peaks of "Westland"
    Then "Kettle Hill" is reached and "Far Rock" is left

  Scenario: A country whose peaks are not read
    When the owner looks at the peaks of "Eastland"
    Then "" is reached and "" is left
