Feature: Read the towns
  In order to see which towns of a region I have been to
  As the owner
  I want the towns of the countries I picked to come from the map

  Rules:
    - Only the countries in the settings, and only after I was there: each town belongs to a region.
    - They are read each time after the regions of their country were, and half an hour after a failure.
    - A town is in the region its center is in. The map gives some of the neighbors' too: they are left out.
    - When the map gives nothing, the towns known before stay.

  Background:
    Given it is "2026-05-10 12:00" in UTC

  Scenario: After the regions
    When the hub reads the next towns
    Then the map was not asked for towns
    Given the regions are known
    When the hub reads the next towns
    Then "North" has the towns "Northtown"
    And "South" has the towns "Midtown, Southtown"
    When the hub reads the next towns
    Then the map was not asked for towns

  Scenario: Again with the regions
    Given the towns are known
    When 30 days pass
    And the hub reads the next towns
    Then the map was not asked for towns
    When the hub reads the regions
    And the hub reads the next towns
    Then the map was asked for the towns of "Westland"

  Scenario: Again after a failure
    Given the towns are known
    And the map stops answering for towns
    When 30 days pass
    And the hub reads the regions
    And the hub reads the next towns
    Then "South" has the towns "Midtown, Southtown"
    When the hub reads the next towns
    Then the map was not asked for towns
    When 30 minutes pass
    And the hub reads the next towns
    Then the map was asked for the towns of "Westland"
