Feature: Read the activities and the photos
  In order to see everywhere I have been
  As the owner
  I want my activities and photos to be looked up on the map by themselves

  Rules:
    - An activity was in every region its route went through; a photo in the one it was taken in.
    - A virtual ride was nowhere: its roads are a game's.
    - What was nowhere is known too: it was looked up. One whose recording cannot be had yet is not known.
    - Where a country's regions are not known yet, only the country counts, and its regions are asked for.
    - The regions decide in which country a place near a border is.
    - I was in a town when I was within a kilometer of its center, and inside its border. If only its border was
      crossed, I passed it. In a town without a known center the border is enough.
    - I reached a summit, a peak or a pass, when I came within 70 meters of it, or within 100 meters at its height,
      give or take 10 meters. Once a day out, when I was closest. By any sport, and a photo counts too.
    - The map can have a summit twice, close together with the name of one in the other's: it counts once.
    - A summit stays reached when the map loses it, unless the map has it as another one now that was reached too.
    - Between two points of a route the straight way counts, but not over a pause.
    - What is just off the coast counts for the nearest region. The open sea is nowhere.
    - The activities are read again every 5 minutes, the photos every hour, both a quarter of an hour after a
      failure, and as soon as the borders or peaks changed, but not while the regions, towns or peaks of a country
      are still to come: until then only what is new is looked up. One that failed is waited for as well, when it
      is tried again within 10 minutes.
    - Only the recordings of activities that are new or changed are asked for. One that cannot be read is asked
      again the next time, and what is known of it stays; with more than 5 of them the reading failed.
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
    And the hub reads the peaks
    And the hub reads the photos
    Then "p1" was in "North"

  Scenario: A route through two regions
    Given the regions are known
    And an activity "a1", "cycling", from "Northtown" to "Southtown" on "2026-05-01"
    When the hub reads the activities
    Then "a1" was in "North, South"

  Scenario: The towns on the way
    Given the map is known
    And an activity "a1", "cycling", from "Northtown" to "Southtown" on "2026-05-01"
    And a photo "p1" in "Midtown" on "2026-05-01"
    And a photo "p2" in "Easttown" on "2026-05-01"
    When the hub reads the activities
    And the hub reads the photos
    Then "a1" was in the towns "Northtown, Southtown", and passed "Midtown"
    And "a1" went into "Northtown" at "12:00", into "Midtown" at "12:30" and into "Southtown" at "12:54"
    And "p1" was in the towns "Midtown", and passed ""
    And "p2" was in the towns "", and passed ""

  Scenario: No towns over a pause
    Given the map is known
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
    And the hub reads the peaks
    And the hub reads the photos
    Then "p1" was in the towns "Midtown", and passed ""

  Scenario: A virtual ride was nowhere
    Given the regions are known
    And an activity "a1", "virtual_ride", from "Northtown" to "Southtown" on "2026-05-01"
    And an activity "a2", "cycling", from "Easttown" to "Easttown" on "2026-05-01"
    When the hub reads the activities
    Then "a1" was nowhere
    And "a2" was in "Eastland"
    And 1 recording was asked for

  Scenario: An activity without a route was nowhere
    Given an indoor activity "a1", "yoga"
    When the hub reads the activities
    Then "a1" was nowhere
    When 5 minutes pass
    And the hub reads the activities
    Then 1 recording was asked for

  Scenario: An activity whose file was not read yet
    Given an activity "a1", "cycling", from "Easttown" to "Easttown" on "2026-05-01"
    And the file of "a1" was not read yet
    When the hub reads the activities
    Then nothing is known
    When the file of "a1" is read
    And 5 minutes pass
    And the hub reads the activities
    Then "a1" was in "Eastland"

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

  Scenario: Every 5 minutes
    Given the hub reads the activities
    And an activity "a1", "cycling", from "Easttown" to "Easttown" on "2026-05-10"
    When 4 minutes pass
    And the hub reads the activities
    Then nothing is known
    When 1 minute passes
    And the hub reads the activities
    Then only "a1" is known

  Scenario: Only what is new while towns are still to come
    Given the regions are known
    And an activity "a1", "cycling", from "Midtown" to "Midtown" on "2026-05-01"
    And the hub reads the activities
    When an activity "a2", "cycling", from "Midtown" to "Midtown" on "2026-05-02"
    And 5 minutes pass
    And the hub reads the activities
    Then 2 recordings were asked for
    And "a2" was in the towns "", and passed ""
    When the hub reads the towns
    And the hub reads the peaks
    And the hub reads the activities
    Then 4 recordings were asked for
    And "a1" was in the towns "Midtown", and passed ""

  Scenario: Towns and peaks that failed a minute apart are waited for together
    Given the regions are known
    And a photo "p1" in "Northtown" on "2026-05-01"
    And the map stops answering for towns
    And the map stops answering for peaks
    When the hub reads the next towns
    And 1 minute passes
    And the hub reads the next peaks
    And the hub reads the photos
    Then the source was read 1 time
    When the map answers for towns again
    And the map answers for peaks again
    And 29 minutes pass
    And the hub reads the next towns
    And the hub reads the photos
    Then the source was read 1 time
    When 1 minute passes
    And the hub reads the next peaks
    And the hub reads the photos
    Then the source was read 2 times
    And "p1" was in the towns "Northtown", and passed ""
    And "p1" reached the summits "Kettle Hill"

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
    When 5 minutes pass
    And the hub reads the activities
    Then "a1" was in "South"

  Scenario: Gone at its source
    Given an activity "a1", "cycling", from "Easttown" to "Easttown" on "2026-05-01"
    And the hub reads the activities
    When the activity "a1" is deleted
    And 5 minutes pass
    And the hub reads the activities
    Then nothing is known

  Scenario: A failure forgets nothing
    Given an activity "a1", "cycling", from "Easttown" to "Easttown" on "2026-05-01"
    And the hub reads the activities
    When the activity "a1" is deleted
    And the source stops answering
    And 5 minutes pass
    And the hub reads the activities
    Then only "a1" is known
    When the source answers again
    And 15 minutes pass
    And the hub reads the activities
    Then nothing is known

  Scenario: One recording that cannot be read
    Given the regions are known
    And an activity "a1", "cycling", from "Northtown" to "Northtown" on "2026-05-01"
    And the hub reads the activities
    When an activity "a1", "cycling", from "Southtown" to "Southtown" on "2026-05-01"
    And an activity "a2", "cycling", from "Southtown" to "Southtown" on "2026-05-02"
    And the recording of "a1" cannot be read
    And 5 minutes pass
    And the hub reads the activities
    Then "a1" was in "North"
    And "a2" was in "South"
    When every recording can be read again
    And 5 minutes pass
    And the hub reads the activities
    Then "a1" was in "South"

  Scenario Outline: Many recordings that cannot be read
    Given <count> activities whose recordings cannot be read
    When the hub reads the activities
    And every recording can be read again
    And <minutes> minutes pass
    And the hub reads the activities
    Then <known> activities are known

    Examples:
      | count | minutes | known |
      | 5     | 5       | 5     |
      | 6     | 14      | 0     |
      | 6     | 15      | 6     |

  Scenario: The summits it reached, in their order
    Given the map is known
    And an activity "a1", "hiking", from "Southtown" to "Northtown" on "2026-05-01"
    And an activity "a2", "resort_skiing", from "Northtown" to "Northtown" on "2026-05-02"
    And an activity "a3", "virtual_ride", from "Northtown" to "Northtown" on "2026-05-03"
    And a photo "p1" in "Northtown" on "2026-05-04"
    When the hub reads the activities
    And the hub reads the photos
    Then "a1" reached the summits "Low Gap, Kettle Hill"
    And "a2" reached the summits "Kettle Hill"
    And "a3" reached the summits ""
    And "p1" reached the summits "Kettle Hill"

  Scenario: A peak that is new on the map is found in what was read before
    Given the map is known
    And an activity "a1", "hiking", from "Midtown" to "Midtown" on "2026-05-01"
    And the hub reads the activities
    And the map has the peak "Copper Knoll" in "Midtown" now
    When 30 days pass
    And the hub reads the regions
    And the hub reads the towns
    And the hub reads the peaks
    And the hub reads the activities
    Then "a1" reached the summits "Copper Knoll"

  Scenario: A visit stays when the map loses the peak
    Given the map is known
    And an activity "a1", "hiking", from "Southtown" to "Northtown" on "2026-05-01"
    And the hub reads the activities
    And the map has no "Kettle Hill" any more, but "Copper Knoll" in "Northtown"
    When 30 days pass
    And the hub reads the regions
    And the hub reads the towns
    And the hub reads the peaks
    And an activity "a2", "hiking", from "Northtown" to "Northtown" on "2026-05-31"
    And the hub reads the activities
    Then "a1" reached the summits "Low Gap, Copper Knoll, Kettle Hill"
    And "a2" reached the summits "Copper Knoll"

  Scenario: What turned out to be virtual reached no peak, also none the map has no more
    Given the map is known
    And an activity "a1", "cycling", from "Southtown" to "Northtown" on "2026-05-01"
    And the hub reads the activities
    And the map has no "Kettle Hill" any more, but "Copper Knoll" in "Northtown"
    When 30 days pass
    And the hub reads the regions
    And the hub reads the towns
    And the hub reads the peaks
    And the activity "a1" turns out to be a "virtual_ride"
    And the hub reads the activities
    Then "a1" reached the summits ""

  Scenario: The map has the same summit under another id
    Given the map is known
    And an activity "a1", "hiking", from "Southtown" to "Northtown" on "2026-05-01"
    And the hub reads the activities
    And the map has no "Kettle Hill" any more, but "Kettle Hill / Teakogel" in "Northtown"
    When 30 days pass
    And the hub reads the regions
    And the hub reads the towns
    And the hub reads the peaks
    And the hub reads the activities
    Then "a1" reached the summits "Low Gap, Kettle Hill / Teakogel"
