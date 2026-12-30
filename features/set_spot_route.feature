Feature: Give a place to visit its route
  In order to see where a ride or a hike goes, and not only where it is
  As the owner
  I want a spot to have the line of its way

  Rules:
    - The line comes from a GPX file, on the web or read already, or from marked routes in the map, one after the other.
    - When nothing better is known it is straight from one place it goes through to the next, and says that it is not
      exact.
    - A spot with a route is at its start, and moves only with it.
    - A further route takes the place of the one before.
    - Two spots that become one keep the exact line, else that of the one kept.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the spot "Island Ride", which the map does not know, in "Midtown" with "https://example.com/1"

  Scenario: From a GPX file on the web
    Given the file "https://example.com/ride.gpx" goes from "Easttown" to "Northtown"
    When the owner gives "Island Ride" the route of the file "https://example.com/ride.gpx"
    Then the route goes from "Easttown" to "Northtown" and is exact
    And the route is 225 kilometers long
    And the spot is at "Easttown"
    And the spot is in "Eastland"

  Scenario: From a file that was read already
    When the owner gives "Island Ride" the line from "Northtown" to "Southtown"
    Then the route goes from "Northtown" to "Southtown" and is exact
    And the route is 111 kilometers long
    And the spot is at "Northtown"

  Scenario: From two routes in the map
    Given the map has the route "relation/1" from "Northtown" to "Midtown"
    And the map has the route "relation/2" from "Midtown" to "Southtown"
    When the owner gives "Island Ride" the routes "relation/1, relation/2" of the map
    Then the route goes from "Northtown" to "Southtown" and is exact
    And the route has 2 lines

  Scenario: Only the places it goes through are known
    When the owner says that "Island Ride" goes through "Northtown, Midtown, Southtown"
    Then the route goes from "Northtown" to "Southtown" and is not exact
    And the spot is at "Northtown"

  Scenario: Another one in its place
    Given the owner said that "Island Ride" goes through "Northtown, Midtown, Southtown"
    When the owner gives "Island Ride" the line from "Easttown" to "Northtown"
    Then the route goes from "Easttown" to "Northtown" and is exact

  Scenario: Taken away
    Given the owner said that "Island Ride" goes through "Northtown, Midtown, Southtown"
    When the owner takes the route of "Island Ride" away
    Then the spot has no route
    And the spot is at "Northtown"

  Scenario Outline: What is no route
    When the owner gives "Island Ride" <what>
    Then the value of "<field>" is refused
    And "Island Ride" has no route

    Examples:
      | what                                      | field    |
      | no route at all                           | lines    |
      | a line and stops                          | lines    |
      | a line of one point                       | lines    |
      | a line to a latitude of 91                | lines    |
      | the file "ftp://example.com/ride.gpx"     | gpxUrl   |
      | the file "https://example.com/none.gpx"   | gpxUrl   |
      | the file "https://example.com/empty.gpx"  | gpxUrl   |
      | the map's "way/1"                         | mapIds.0 |
      | the map's "relation/404"                  | mapIds   |
      | none of the map's routes                  | mapIds   |
      | one stop                                  | stops    |
      | 51 stops                                  | stops    |

  Scenario: The map does not answer
    Given the map does not answer about routes
    When the owner gives "Island Ride" the routes "relation/1" of the map
    Then the map is silent
    And "Island Ride" has no route

  Scenario: No such spot
    When the owner gives a spot that does not exist a route
    Then there is no such spot
    When the owner takes the route of a spot that does not exist away
    Then there is no such spot

  Scenario: What else is corrected leaves the route
    Given the owner said that "Island Ride" goes through "Northtown, Midtown, Southtown"
    When the owner notes "In May" on "Island Ride"
    Then the route goes from "Northtown" to "Southtown" and is not exact

  Scenario: It does not move without its route
    Given the owner said that "Island Ride" goes through "Northtown, Midtown, Southtown"
    When the owner moves "Island Ride" to "Easttown"
    Then the value of "latitude" is refused

  Scenario Outline: Two that are one
    Given the spot "The Ride", which the map does not know, in "Easttown" with "https://example.com/2"
    And the owner gave "Island Ride" <kept>
    And the owner gave "The Ride" <other>
    When the owner merges "The Ride" into "Island Ride"
    Then the route goes from <way>
    And the spot is in "<country>"

    Examples:
      | kept                                  | other                                 | way                                       | country  |
      | no route                              | stops from "Easttown" to "Southtown"  | "Easttown" to "Southtown" and is not exact | Eastland |
      | stops from "Northtown" to "Southtown" | a line from "Easttown" to "Southtown" | "Easttown" to "Southtown" and is exact     | Eastland |
      | stops from "Northtown" to "Southtown" | stops from "Easttown" to "Southtown"  | "Northtown" to "Southtown" and is not exact | Westland |
      | a line from "Northtown" to "Southtown" | a line from "Easttown" to "Southtown" | "Northtown" to "Southtown" and is exact    | Westland |
      | a line from "Northtown" to "Southtown" | no route                              | "Northtown" to "Southtown" and is exact    | Westland |
