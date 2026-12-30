Feature: Find a marked route in the map
  In order to have the real line of a ride or a hike
  As the owner
  I want marked routes looked up in the map by their name and where they go

  Rules:
    - Only those that go by the places given are found: a name such as "River Trail" is all over the world.
    - A long route is in the map in parts, and each is found.

  Background:
    Given the map has the route "relation/1", "River Trail 1", from "Northtown" to "Midtown"
    And the map has the route "relation/2", "River Trail 2", from "Midtown" to "Southtown"
    And the map has the route "relation/3", "River Trail East", from "Easttown" to "Easttown"

  Scenario: Found
    When the owner looks up the routes "river trail" by "Northtown, Southtown"
    Then the map gives the routes "relation/1, relation/2"

  Scenario: Only near
    When the owner looks up the routes "river trail" by "Northtown"
    Then the map gives the routes "relation/1"

  Scenario: Not found
    When the owner looks up the routes "Coast Path" by "Northtown"
    Then the map gives the routes ""

  Scenario: The map does not answer
    Given the map does not answer about routes
    When the owner looks up the routes "river trail" by "Northtown"
    Then the map is silent

  Scenario Outline: What is no question
    When the owner looks up the routes "<words>" by "<places>"
    Then the value of "<field>" is refused

    Examples:
      | words       | places            | field           |
      | a           | Northtown         | query           |
      | !?.*        | Northtown         | query           |
      | river trail |                   | near            |
      | river trail | nowhere           | near.0.latitude |
      | river trail | Northtown, a pole | near            |
