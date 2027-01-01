Feature: Show where I was on my site
  In order to let others see where I have been
  As the owner
  I want to show the places on the map of my site, without telling when I was there or where I am now

  Rules:
    - Nothing is there before I say so, and all of it is gone when I take it off.
    - They are the countries, regions and towns the hub counts as visited, and the summits I was on.
    - Where I was not, no summit is there either, nor one just across the border that only what was there reached.
    - An activity can be kept off the site: it counts for nothing there, and the photos taken during it neither.
      That is noted as soon as the hub hears of it, and with the next reading of the activities at the latest.
    - Nothing of the last 24 hours is there. A photo taken during an activity waits for the end of it too.
    - They are made anew once a night, at once when I say something about a place, and when something the hub knew
      turned out to be virtual or is gone.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the map is known
    And an activity "a1", "cycling", from "Northtown" to "Southtown" on "2026-05-01"
    And a photo "p1" in "Easttown" at "2026-05-02 12:00"
    And everything is read

  Scenario: Nothing before I say so
    Then a visitor sees no map
    And the site shows nothing

  Scenario: What a visitor sees
    When the owner shows the places on their site
    Then a visitor sees the countries "Eastland, Westland"
    And a visitor sees the regions "Eastland, North, South"
    # Midtown was only passed
    And a visitor sees the towns "Northtown, Southtown"
    And a visitor sees the summits "Kettle Hill, Low Gap"
    And the site shows 2 countries, 2 towns and 2 summits, made at "2026-05-10 12:00"

  Scenario: Taken off
    Given the owner shows the places on their site
    When the owner takes the places off their site
    Then a visitor sees no map
    And the site shows nothing
    When 1 day passes
    And the site is renewed when it is time
    Then a visitor sees no map

  Scenario: How much I was somewhere
    Given a photo "p2" in "Easttown" at "2026-05-03 12:00"
    And photos are imported
    And 60 minutes pass
    And the hub reads the photos
    When the owner shows the places on their site
    Then for a visitor "Westland" has the strength 1 and "Eastland" 2

  Scenario: An activity kept off
    Given the activity "a1" is kept off the site
    And a photo "p2" in "Southtown" at "2026-05-01 12:30"
    And a photo "p3" in "Northtown" at "2026-05-01 13:01"
    And photos are imported
    And 60 minutes pass
    And everything is read
    When the owner shows the places on their site
    Then a visitor sees the towns "Northtown"
    And a visitor sees the summits "Kettle Hill"
    # in the hub all of it still counts
    When the owner looks at the summits they were on
    Then they were on "Low Gap, Kettle Hill"

  Scenario: Kept off later, and put back
    Given the owner shows the places on their site
    When the activity "a1" is kept off the site
    And 5 minutes pass
    And the hub reads the activities
    And the site is renewed when it is time
    Then a visitor sees the countries "Eastland"
    And no recording was asked for again
    When the activity "a1" is put back on the site
    And 5 minutes pass
    And the hub reads the activities
    And the site is renewed when it is time
    Then a visitor sees the countries "Eastland, Westland"

  Scenario: Kept off, and the hub hears of it
    Given the owner shows the places on their site
    # nobody has to answer for it
    And the source stops answering
    When the hub hears that the activity "a1" is kept off the site
    Then a visitor sees the countries "Eastland"
    And a visitor sees the summits ""
    When the hub hears that the activity "a1" is kept off the site
    Then a visitor sees the countries "Eastland"
    And the site is up to date

  Scenario: Put back, and the hub hears of it
    Given the activity "a1" is kept off the site
    And 5 minutes pass
    And the hub reads the activities
    And the owner shows the places on their site
    And the source stops answering
    When the activity "a1" is put back on the site
    And the hub hears that the activity "a1" is put back on the site
    # it asks first whether that is still so
    Then a visitor sees the countries "Eastland"
    When the source answers again
    And the hub hears that the activity "a1" is put back on the site
    Then a visitor sees the countries "Eastland, Westland"
    And no recording was asked for again

  Scenario: Put back, and kept off again before the hub hears of it
    Given the activity "a1" is kept off the site
    And 5 minutes pass
    And the hub reads the activities
    And the owner shows the places on their site
    When the hub hears that the activity "a1" is put back on the site
    Then a visitor sees the countries "Eastland"

  Scenario: Heard of, while nothing is shown
    When the hub hears that the activity "a1" is kept off the site
    Then a visitor sees no map
    When the owner shows the places on their site
    Then a visitor sees the countries "Eastland"

  Scenario: Kept off, while no recording can be read
    Given the owner shows the places on their site
    And 6 activities whose recordings cannot be read
    When the activity "a1" is kept off the site
    And 5 minutes pass
    And the hub reads the activities
    And the site is renewed when it is time
    Then a visitor sees the countries "Eastland"

  Scenario: Kept off, while everything is looked up
    Given the owner shows the places on their site
    And an activity "a2", "cycling", from "Easttown" to "Easttown" on "2026-05-03"
    And an activity "a3", "cycling", from "Easttown" to "Easttown" on "2026-05-04"
    When the activity "a1" is kept off the site while "a2" is read, and each reading takes 5 minutes
    And 5 minutes pass
    And the hub reads the activities
    Then while "a2" was read a visitor saw the countries "Eastland, Westland"
    And while "a3" was read a visitor saw the countries "Eastland"

  Scenario: Kept off just before everything is looked up
    Given the owner shows the places on their site
    And an activity "a2", "cycling", from "Easttown" to "Easttown" on "2026-05-03"
    And the activity "a1" is kept off the site
    When the activity "a2" is kept off the site while "a2" is read, and each reading takes 5 minutes
    And 5 minutes pass
    And the hub reads the activities
    Then while "a2" was read a visitor saw the countries "Eastland"

  Scenario: Kept off, while the photos are read
    Given the owner shows the places on their site
    And a photo "p2" in "Easttown" at "2026-05-03 12:00"
    And a photo "p3" in "Easttown" at "2026-05-04 12:00"
    And photos are imported
    And 60 minutes pass
    And the hub reads the activities
    When the activity "a1" is kept off the site while "p2" is read, and each reading takes 5 minutes
    And the hub reads the photos
    Then while "p2" was read a visitor saw the countries "Eastland, Westland"
    # known once p2 is read, and p3 is the next one
    And the site is up to date
    And a visitor sees the countries "Eastland"

  Scenario: When an activity ended is not known yet
    Given the owner shows the places on their site
    When it is not known yet when the activity "a1" ended
    And 5 minutes pass
    And the hub reads the activities
    And the site is renewed when it is time
    # the photo of the day after may be from the same activity
    Then a visitor sees the countries ""
    When it is known that the activity "a1" ended at "2026-05-01 18:00"
    And 5 minutes pass
    And the hub reads the activities
    And the site is renewed when it is time
    Then a visitor sees the countries "Eastland, Westland"
    And no recording was asked for again

  Scenario: Kept off, and when it ended is not known yet
    Given the activity "a1" is kept off the site
    And it is not known yet when the activity "a1" ended
    And 5 minutes pass
    And the hub reads the activities
    When the owner shows the places on their site
    # the photo of the day after may be from the same activity
    Then a visitor sees the countries ""
    When it is known that the activity "a1" ended at "2026-05-01 18:00"
    And 5 minutes pass
    And the hub reads the activities
    And the site is renewed when it is time
    Then a visitor sees the countries "Eastland"

  Scenario: The last 24 hours
    # an activity takes an hour, from noon
    Given an activity "a2", "hiking", from "the far north" to "the far north" on "2026-05-09"
    And a photo "p2" in "Midtown" at "2026-05-09 12:01"
    And photos are imported
    And 60 minutes pass
    And everything is read
    When it is "2026-05-10 12:00" in UTC
    And the owner shows the places on their site
    Then a visitor sees the towns "Northtown, Southtown"
    And a visitor sees the summits "Kettle Hill, Low Gap"
    When it is "2026-05-10 13:00" in UTC
    And the owner shows the places on their site
    Then a visitor sees the towns "Midtown, Northtown, Southtown"
    And a visitor sees the summits "Far Rock, Kettle Hill, Low Gap"

  Scenario: A photo taken during an activity waits for its end
    # an activity takes an hour, from noon
    Given an activity "a2", "hiking", from "Easttown" to "Easttown" on "2026-05-09"
    And a photo "p2" in "Midtown" at "2026-05-09 12:01"
    And a photo "p3" in "the far north" at "2026-05-09 11:59"
    And photos are imported
    And 60 minutes pass
    And everything is read
    When it is "2026-05-10 12:59" in UTC
    And the owner shows the places on their site
    Then a visitor sees the towns "Northtown, Southtown"
    And a visitor sees the summits "Far Rock, Kettle Hill, Low Gap"
    When it is "2026-05-10 13:00" in UTC
    And the owner shows the places on their site
    Then a visitor sees the towns "Midtown, Northtown, Southtown"

  Scenario: It was virtual after all
    Given the owner shows the places on their site
    When the activity "a1" turns out to be a "virtual_ride"
    And 5 minutes pass
    And the hub reads the activities
    And the site is renewed when it is time
    Then a visitor sees the countries "Eastland"
    And a visitor sees the summits ""
    And no recording was asked for again

  Scenario: It was virtual after all, while no recording can be read
    Given the owner shows the places on their site
    And 6 activities whose recordings cannot be read
    When the activity "a1" turns out to be a "virtual_ride"
    And 5 minutes pass
    And the hub reads the activities
    And the site is renewed when it is time
    Then a visitor sees the countries "Eastland"
    When it is "2026-05-11 02:00" in UTC
    And the hub reads the activities
    And the site is renewed when it is time
    Then a visitor sees the countries "Eastland"

  Scenario: It was virtual after all, just before everything is looked up
    Given the owner shows the places on their site
    And an activity "a2", "cycling", from "Easttown" to "Easttown" on "2026-05-03"
    And an activity "a3", "cycling", from "Easttown" to "Easttown" on "2026-05-04"
    When the activity "a3" is kept off the site while "a2" is read, and each reading takes 5 minutes
    And the activity "a1" turns out to be a "virtual_ride"
    And 5 minutes pass
    And the hub reads the activities
    Then while "a2" was read a visitor saw the countries "Eastland"
    And while "a3" was read a visitor saw the countries "Eastland"

  Scenario: An activity that is gone
    Given the owner shows the places on their site
    When the activity "a1" is deleted
    And 5 minutes pass
    And the hub reads the activities
    And the site is renewed when it is time
    Then a visitor sees the countries "Eastland"

  Scenario: A photo that is gone
    Given the owner shows the places on their site
    When the photo "p1" is deleted
    And photos are imported
    And 60 minutes pass
    And the hub reads the photos
    And the site is renewed when it is time
    Then a visitor sees the countries "Westland"

  Scenario: Something new comes with the night
    Given the owner shows the places on their site
    And an activity "a2", "cycling", from "Midtown" to "Midtown" on "2026-05-03"
    And 5 minutes pass
    And the hub reads the activities
    Then the site is up to date
    When it is "2026-05-11 02:00" in UTC
    And the site is renewed when it is time
    Then a visitor sees the towns "Midtown, Northtown, Southtown"

  Scenario: Once a night
    Given the owner shows the places on their site
    When it is "2026-05-11 01:59" in UTC
    And the site is renewed when it is time
    Then the site shows 2 countries, 2 towns and 2 summits, made at "2026-05-10 12:00"
    When it is "2026-05-11 02:00" in UTC
    And the site is renewed when it is time
    Then the site shows 2 countries, 2 towns and 2 summits, made at "2026-05-11 02:00"
    When it is "2026-05-12 01:59" in UTC
    And the site is renewed when it is time
    Then the site shows 2 countries, 2 towns and 2 summits, made at "2026-05-11 02:00"

  Scenario: What I say about a place counts at once
    Given the owner shows the places on their site
    When the owner says that they were not in "South"
    Then a visitor sees the regions "Eastland, North"
    And a visitor sees the towns "Northtown"
    And a visitor sees the summits "Kettle Hill"
    When the owner takes back what they said about "South"
    Then a visitor sees the towns "Northtown, Southtown"
    And a visitor sees the summits "Kettle Hill, Low Gap"
    When the owner says that they were not in "Westland"
    Then a visitor sees the summits ""
    When the owner takes back what they said about "Westland"
    And the owner says that they were not in "Northtown"
    # a town is another matter: it says nothing of what is around it
    Then a visitor sees the summits "Kettle Hill, Low Gap"
    When the owner takes back what they said about "Northtown"
    When the owner says that they were in "Midtown"
    Then a visitor sees the towns "Midtown, Northtown, Southtown"
    And the site is up to date

  Scenario: A summit just across the border
    Given the map has the peak "Ridge Rock" in "the ridge" now
    And 30 days pass
    And everything is read
    And a photo "p2" in "just west of the ridge" at "2026-05-03 12:00"
    And photos are imported
    And 60 minutes pass
    And everything is read
    And the owner shows the places on their site
    And a visitor sees the summits "Kettle Hill, Low Gap, Ridge Rock"
    When the owner says that they were not in "Westland"
    Then a visitor sees the countries "Eastland"
    And a visitor sees the summits ""
    # across the border too, where they were
    When an activity "a2", "hiking", from "just west of the ridge" to "Easttown" on "2026-05-04"
    And 5 minutes pass
    And everything is read
    And the owner shows the places on their site
    Then a visitor sees the summits "Ridge Rock"
    When the owner says that they were not in "Eastland"
    Then a visitor sees the summits ""

  Scenario: A summit I was not on
    Given a photo "p2" in "the far north" at "2026-05-02 12:00"
    And photos are imported
    And 60 minutes pass
    And everything is read
    And the owner shows the places on their site
    And a visitor sees the summits "Far Rock, Kettle Hill, Low Gap"
    When the owner says that they were not on "Far Rock"
    Then a visitor sees the summits "Kettle Hill, Low Gap"
    When the owner takes back that they were not on "Far Rock"
    Then a visitor sees the summits "Far Rock, Kettle Hill, Low Gap"

  Scenario: Nothing before it is known what is kept off
    Given the activities were last read before any could be kept off
    When the owner shows the places on their site
    Then a visitor sees no map
    When 5 minutes pass
    And the hub reads the activities
    And the site is renewed when it is time
    Then a visitor sees the countries "Eastland, Westland"
