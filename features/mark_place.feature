Feature: Say by hand where I was
  In order to have the places no activity and no photo knows of
  As the owner
  I want to say that I was somewhere, or that I was not

  Rules:
    - My word wins: where I was not, no photo counts, for its country neither.
    - A region I was in counts for its country.
    - A town I was in counts for its region and its country. That I was not in a town says nothing of its region.
    - The last word counts: "I was in North" takes back "I was not in Westland", and the other way around.
    - A mark has no source and no sport, so such a filter leaves it out. In a period it counts when its year is
      known and lies wholly in it.
    - The regions of a country I was in are asked for.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the regions are known

  Scenario: I was there
    When the owner says that they were in "South"
    Then the visited countries are "Westland"
    And 1 region of "Westland" is visited
    And "Westland" has 0 days

  Scenario: I was not there
    Given a photo "p1" in "Northtown" on "2025-07-01"
    And a photo "p2" in "Southtown" on "2025-07-02"
    And everything is read
    When the owner says that they were not in "North"
    Then "Westland" has 1 day
    And 1 region of "Westland" is visited
    When the owner says that they were not in "Westland"
    Then no country is visited

  Scenario: The last word counts
    Given the owner said that they were not in "Westland"
    When the owner says that they were in "North"
    Then the visited countries are "Westland"
    When the owner says that they were not in "Westland"
    Then no country is visited

  Scenario: A country without regions
    When the owner says that they were in "Eastland"
    Then the visited countries are "Eastland"
    And 1 region of "Eastland" is visited

  Scenario Outline: In a period
    Given the owner said that they were in "South" in 2012
    When the owner looks at the countries from "<from>" to "<to>"
    Then <count> countries are shown

    Examples:
      | from       | to         | count |
      | 2012-01-01 | 2012-12-31 | 1     |
      | 2012-01-02 | 2013-12-31 | 0     |
      | 2010-01-01 | 2012-12-30 | 0     |

  Scenario: Without a year it is in no period
    Given the owner said that they were in "South"
    When the owner looks at the countries from "1900-01-01" to "2026-12-31"
    Then 0 countries are shown

  Scenario: It has no source
    Given the owner said that they were in "South"
    When the owner looks at the countries by "photos"
    Then 0 countries are shown

  Scenario: In a town
    Given the towns are known
    When the owner says that they were in "Midtown"
    Then the visited countries are "Westland"
    And 1 region of "Westland" is visited
    And 1 town of "South" is visited, of 2
    And 0 towns of "North" are visited, of 1
    When the owner says that they were not in "South"
    Then no country is visited
    When the owner says that they were in "Midtown"
    Then 1 region of "Westland" is visited

  Scenario: Not in a town
    Given the towns are known
    And a photo "p1" in "Southtown" on "2025-07-01"
    And everything is read
    When the owner says that they were not in "Southtown"
    Then 1 region of "Westland" is visited
    And "Westland" has 1 day
    And 0 towns of "South" are visited, of 2
    When the owner takes back what they said about "Southtown"
    Then 1 town of "South" is visited, of 2

  Scenario: A new country
    Given the regions are not known
    When the owner says that they were in "Westland"
    Then the regions of "Westland" are asked for

  Scenario: Not in the future
    When the owner says that they were in "South" in 2027
    Then the year is refused

  Scenario: Nowhere
    When the owner says that they were in a place that does not exist
    Then there is no such place

  Scenario: Taken back
    Given the owner said that they were in "South"
    When the owner takes back what they said about "South"
    Then no country is visited
