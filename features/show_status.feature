Feature: Show what was read
  In order to know whether what I see is all
  As the owner
  I want to see what is still to come, and what went wrong

  Background:
    Given it is "2026-05-10 12:00" in UTC

  Scenario: What is still to come
    Given a photo "p1" in "Northtown" on "2026-05-01"
    And the hub reads the photos
    When the owner looks at the status
    Then it waits for the regions of "Westland"
    And the photos were read at "2026-05-10 12:00", the activities never
    And nothing went wrong

  Scenario: Then for the towns
    Given a photo "p1" in "Northtown" on "2026-05-01"
    And the hub reads the photos
    And the hub reads the regions
    When the owner looks at the status
    Then it waits for the towns of "Westland"
    When the hub reads the towns
    And the owner looks at the status
    Then it waits for the summits of "Westland"
    When the hub reads the peaks
    And the owner looks at the status
    Then it waits for nothing

  Scenario: What went wrong
    Given the source stops answering
    And the hub reads the activities
    When the owner looks at the status
    Then something went wrong

  Scenario: The regions could not be read
    Given the regions of "Westland" and "Eastland" are wanted
    And the map stops answering
    And the hub reads the next regions
    When the owner looks at the status
    Then something went wrong

  Scenario: The towns could not be read
    Given the regions are known
    And the map stops answering for towns
    And the hub reads the next towns
    When the owner looks at the status
    Then something went wrong

  Scenario: The peaks could not be read
    Given the regions are known
    And the map stops answering for peaks
    And the hub reads the next peaks
    When the owner looks at the status
    Then something went wrong

  Scenario: What can be filtered by
    Given an activity "a1", "hiking", from "Easttown" to "Easttown" on "2025-07-01"
    And an activity "a2", "cycling", from "Easttown" to "Easttown" on "2025-07-02"
    And an activity "a3", "cycling", from "Easttown" to "Easttown" on "2025-07-03"
    And an activity "a4", "sailing", from "the open sea" to "the open sea" on "2025-06-01"
    And the hub reads the activities
    When the owner looks at the status
    Then the sports are "cycling 2, hiking 1"
    And the first day is "2025-07-01"
