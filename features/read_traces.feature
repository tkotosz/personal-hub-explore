Feature: Read the activities and the photos
  In order to see everywhere I have been
  As the owner
  I want my activities and photos to be looked up on the map by themselves

  Rules:
    - An activity was in every region its route went through; a photo in the one it was taken in.
    - A virtual ride was nowhere: its roads are a game's.
    - Where a country's regions are not known yet, only the country counts, and its regions are asked for.
    - The regions decide in which country a place near a border is.
    - I was in a town when I was within a kilometer of its center, and inside its border. If only its border was
      crossed, I passed it. In a town without a known center the border is enough.
    - Between two points of a route the straight way counts, but not over a pause.
    - What is just off the coast counts for the nearest region. The open sea is nowhere.
    - Everything is read again every hour, a quarter of an hour after a failure, and as soon as the borders
      changed, but not while the regions of a country are still to come.
    - What is gone at its source is forgotten. After a failure nothing is.

  Background:
    Given it is "2026-05-10 12:00" in UTC

  Scenario: Only the country at first
    Given a photo "p1" in "Northtown" on "2026-05-01"
    When the hub reads the photos
    Then "p1" was in "Westland"
    And the regions of "Westland" are asked for

  Scenario: The region, once it is known
    Given a photo "p1" in "Northtown" on "2026-05-01"
    And the hub reads the photos
    When the hub reads the regions
    And the hub reads the towns
    And the hub reads the photos
    Then "p1" was in "North"

  Scenario: A route through two regions
    Given the regions are known
    And an activity "a1", "cycling", from "Northtown" to "Southtown" on "2026-05-01"
    When the hub reads the activities
    Then "a1" was in "North, South"

  Scenario: The towns on the way
    Given the towns are known
    And an activity "a1", "cycling", from "Northtown" to "Southtown" on "2026-05-01"
    And a photo "p1" in "Midtown" on "2026-05-01"
    And a photo "p2" in "Easttown" on "2026-05-01"
    When the hub reads the activities
    And the hub reads the photos
    Then "a1" was in the towns "Northtown, Southtown", and passed "Midtown"
    And "p1" was in the towns "Midtown", and passed ""
    And "p2" was in the towns "", and passed ""

  Scenario: No towns over a pause
    Given the towns are known
    And an activity "a1", "cycling", in "Northtown" and after a pause in "Southtown" on "2026-05-01"
    When the hub reads the activities
    Then "a1" was in the towns "Northtown, Southtown", and passed ""

  Scenario: While the towns are still to come
    Given the regions are known
    And a photo "p1" in "Midtown" on "2026-05-01"
    And the hub reads the photos
    Then "p1" was in the towns "", and passed ""
    When 1 minute passes
    And the hub reads the towns
    And the hub reads the photos
    Then "p1" was in the towns "Midtown", and passed ""

  Scenario: A virtual ride was nowhere
    Given the regions are known
    And an activity "a1", "virtual_ride", from "Northtown" to "Southtown" on "2026-05-01"
    And an activity "a2", "cycling", from "Easttown" to "Easttown" on "2026-05-01"
    When the hub reads the activities
    Then only "a2" is known

  Scenario: An activity without a route was nowhere
    Given an indoor activity "a1", "yoga"
    When the hub reads the activities
    Then nothing is known

  Scenario: Near a border the regions decide
    Given a photo "p1" in "Bordertown" on "2026-05-01"
    When everything is read
    Then "p1" was in "Eastland"

  Scenario: Off the coast
    Given a photo "p1" in "the southern bay" on "2026-05-01"
    And a photo "p2" in "the open sea" on "2026-05-01"
    When everything is read
    Then "p1" was in "South"
    And "p2" was nowhere

  Scenario: Every hour
    Given the hub reads the activities
    And an activity "a1", "cycling", from "Easttown" to "Easttown" on "2026-05-10"
    When 59 minutes pass
    And the hub reads the activities
    Then nothing is known
    When 1 minute passes
    And the hub reads the activities
    Then only "a1" is known

  Scenario: Photos only after a new import
    Given the hub reads the photos
    And 60 minutes pass
    When the hub reads the photos
    Then the source was read 1 time
    When photos are imported
    And 60 minutes pass
    And the hub reads the photos
    Then the source was read 2 times

  Scenario: An activity that changed
    Given the regions are known
    And an activity "a1", "cycling", from "Northtown" to "Northtown" on "2026-05-01"
    And the hub reads the activities
    And an activity "a1", "cycling", from "Southtown" to "Southtown" on "2026-05-01"
    When 60 minutes pass
    And the hub reads the activities
    Then "a1" was in "South"

  Scenario: Gone at its source
    Given an activity "a1", "cycling", from "Easttown" to "Easttown" on "2026-05-01"
    And the hub reads the activities
    When the activity "a1" is deleted
    And 60 minutes pass
    And the hub reads the activities
    Then nothing is known

  Scenario: A failure forgets nothing
    Given an activity "a1", "cycling", from "Easttown" to "Easttown" on "2026-05-01"
    And the hub reads the activities
    When the activity "a1" is deleted
    And the source stops answering
    And 60 minutes pass
    And the hub reads the activities
    Then only "a1" is known
    When the source answers again
    And 15 minutes pass
    And the hub reads the activities
    Then nothing is known
