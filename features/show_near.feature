Feature: See what is near a place to visit
  In order to make one trip of several places
  As the owner
  I want to see which spots are near one, and where along its route

  Rules:
    - The nearest comes first.
    - It is measured from line to line, or to the point of a spot without a route.
    - Two that meet have 0 kilometers between them.
    - How far along a route is counted from its start.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the spot "Blue Lake", which the map does not know, in "Midtown" with "https://example.com/1"
    And the spot "Silver Falls", which the map does not know, in "Easttown" with "https://example.com/2"
    And 1 day passes
    And the spot "Island Ride", which the map does not know, in "Northtown" with "https://example.com/3"
    And the owner gave "Island Ride" a line from "Northtown" to "Southtown"

  Scenario: Near a route
    When the owner looks what is within 50 kilometers of "Island Ride"
    Then these are near:
      | spot      | kilometers | along | along it |
      | Blue Lake | 5.5        | 77.8  |          |

  Scenario: The nearest first
    When the owner looks what is within 250 kilometers of "Island Ride"
    Then these are near:
      | spot         | kilometers | along | along it |
      | Blue Lake    | 5.5        | 77.8  |          |
      | Silver Falls | 218.3      | 55.6  |          |

  Scenario: Near a point
    When the owner looks what is within 50 kilometers of "Blue Lake"
    Then these are near:
      | spot        | kilometers | along | along it |
      | Island Ride | 5.5        |       | 77.8     |

  Scenario: Two routes that meet, and a spot at the end of one
    Given the owner gave "Blue Lake" a line from "the fields of Midtown" to "Easttown"
    When the owner looks what is within 0 kilometers of "Blue Lake"
    Then these are near:
      | spot         | kilometers | along | along it |
      | Island Ride  | 0          | 0     | 77.8     |
      | Silver Falls | 0          | 219.5 |          |

  Scenario: Nothing is near
    When the owner looks what is within 1 kilometer of "Silver Falls"
    Then nothing is near

  Scenario: No such spot
    When the owner looks what is near a spot that does not exist
    Then nothing is near

  Scenario Outline: How far is near
    When the owner looks what is within <far> kilometers of "Blue Lake"
    Then the value of "withinMeters" is refused

    Examples:
      | far |
      | -1  |
      | 501 |
