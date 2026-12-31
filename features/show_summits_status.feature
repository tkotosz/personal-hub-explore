Feature: Show what is known of the peaks
  In order to notice that a country is missing from the settings
  As the owner
  I want the countries whose peaks are known, and the activities that were in none of them

  Rules:
    - An activity that was in one of those countries too is not listed, nor one that was nowhere.
    - The latest one comes first.

  Background:
    Given it is "2026-05-10 12:00" in UTC

  Scenario: Before the peaks were read
    When the owner looks at what is known of the peaks
    Then the peaks of no country are known

  Scenario: Activities elsewhere
    Given the map is known
    And an activity "a1", "cycling", from "Easttown" to "Easttown" on "2026-05-01"
    And an activity "a2", "cycling", from "Easttown" to "Easttown" on "2026-05-03"
    And an activity "a3", "cycling", from "Northtown" to "Easttown" on "2026-05-02"
    And an activity "a4", "virtual_ride", from "Easttown" to "Easttown" on "2026-05-04"
    And the hub reads the activities
    When the owner looks at what is known of the peaks
    Then 3 peaks of "Westland" are known, read at "2026-05-10 12:00"
    And "a2, a1" were elsewhere
