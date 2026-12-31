Feature: Read the peaks
  In order to see which summits I reached
  As the owner
  I want the peaks and passes of the countries I picked to come from the map

  Rules:
    - Only the countries in the settings, and only after I was there. Each is read whole, so nobody is told where I was.
    - They are read each time after the regions of their country were, and half an hour after a failure.
    - When the map gives nothing, the peaks known before stay. A list less than half as long as the last one is not
      believed.

  Background:
    Given it is "2026-05-10 12:00" in UTC

  Scenario: After the regions
    When the hub reads the next peaks
    Then the map was not asked for peaks
    Given the regions are known
    When the hub reads the next peaks
    Then the hub knows the peaks "Kettle Hill, Low Gap, Far Rock"
    When the hub reads the next peaks
    Then the map was not asked for peaks

  Scenario: Again with the regions
    Given the map is known
    When 30 days pass
    And the hub reads the next peaks
    Then the map was not asked for peaks
    When the hub reads the regions
    And the hub reads the next peaks
    Then the map was asked for the peaks of "Westland"

  Scenario: Again after a failure
    Given the map is known
    And the map stops answering for peaks
    When 30 days pass
    And the hub reads the regions
    And the hub reads the next peaks
    Then the hub knows the peaks "Kettle Hill, Low Gap, Far Rock"
    When the hub reads the next peaks
    Then the map was not asked for peaks
    When 30 minutes pass
    And the hub reads the next peaks
    Then the map was asked for the peaks of "Westland"

  Scenario: A list cut short
    Given the map is known
    And the map has only the peak "Far Rock" now
    When 30 days pass
    And the hub reads the regions
    And the hub reads the next peaks
    Then the peaks could not be read
    And the hub knows the peaks "Kettle Hill, Low Gap, Far Rock"
