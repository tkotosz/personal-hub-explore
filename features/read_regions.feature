Feature: Read the regions
  In order to see which parts of a country I have explored
  As the owner
  I want the regions of every country I was in to come from the map

  Rules:
    - One country at a time, the one asked for first at the front: the map is a public server.
    - A country without regions is one region, itself.
    - Borders change seldom: they are read again after 30 days, and half an hour after a failure.
    - When the map gives nothing, the regions known before stay.

  Background:
    Given it is "2026-05-10 12:00" in UTC

  Scenario: One country at a time
    Given the regions of "Westland" and "Eastland" are wanted
    When the hub reads the next regions
    Then "Westland" has the regions "North, South"
    And "Eastland" has no regions
    When the hub reads the next regions
    Then "Eastland" has the regions "Eastland"

  Scenario: Again after 30 days
    Given the regions are known
    When 29 days pass
    And the hub reads the next regions
    Then the map was not asked again
    When 1 day passes
    And the hub reads the next regions
    Then the map was asked again

  Scenario: Again after a failure
    Given the regions are known
    And the map stops answering
    When 30 days pass
    And the hub reads the next regions
    Then "Westland" has the regions "North, South"
    And the hub reads the next regions
    And the map was asked again
    When the hub reads the next regions
    Then the map was not asked again
    When 30 minutes pass
    And the hub reads the next regions
    Then the map was asked again
