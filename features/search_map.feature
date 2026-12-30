Feature: Find a place in the map
  In order to have every spot where it really is
  As the owner
  I want a place looked up in the map by its name

  Rules:
    - Each place found says whether it is a spot already: it has the same id in the map, or the same name within 2
      kilometers.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the map knows "Silver Falls", "way/1", in "Northtown"
    And the map knows "Silver Falls", "node/7", in "Easttown"

  Scenario: Found
    When the owner looks up "silver falls"
    Then the map gives "way/1, node/7"
    And none of them is a spot

  Scenario: In one country
    When the owner looks up "silver falls" in the country "XE"
    Then the map gives "node/7"

  Scenario: Saved already
    Given the spot "Silver falls", "way/2" in the map, in "Northtown" with "https://example.com/1"
    When the owner looks up "silver falls"
    Then "way/1" is the spot "Silver falls"
    And "node/7" is no spot

  Scenario: Not found
    When the owner looks up "Golden Gate"
    Then the map gives ""

  Scenario: The map does not answer
    Given the map does not answer a search
    When the owner looks up "silver falls"
    Then the map is silent

  Scenario: Nothing to look for
    When the owner looks up " "
    Then the value of "query" is refused
