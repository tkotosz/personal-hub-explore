Feature: Correct a place to visit
  In order to keep my map right, and only with what is still ahead
  As the owner
  I want to correct a spot, to say that I was there, and to remove it

  Rules:
    - A spot I was at is no longer to visit, but it is kept with its references.
    - What I do not mention stays as it is.
    - A spot that moved to another country is in that one.
    - Two changes at once wait for each other: none undoes what the other says.
    - Two spots that are one place become one: the one kept gets the references of the other, and what it lacks. Both
      notes stay, I was there when I was at one of them, and it has a star when one of them had.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the spot "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/1"

  Scenario: I was there
    When the owner says that they were at "Silver Falls"
    Then the spots to visit are ""
    And the spots the owner was at are "Silver Falls"
    When the owner says that they were not at "Silver Falls"
    Then the spots to visit are "Silver Falls"

  Scenario: I dream of it
    When the owner stars "Silver Falls"
    Then the spot has a star
    When the owner calls "Silver Falls" "Golden Falls"
    Then the spot has a star
    When the owner takes the star away from "Golden Falls"
    Then the spot has no star

  Scenario: Another name and a note
    When the owner calls "Silver Falls" "Golden Falls"
    And the owner notes "Go in spring" on "Golden Falls"
    Then the spots to visit are "Golden Falls"
    And the note of the spot is "Go in spring"
    When the owner notes "" on "Golden Falls"
    Then the spot has no note

  Scenario: Moved
    When the owner moves "Silver Falls" to "Easttown"
    Then the spot is in "Eastland"

  Scenario: Half a position
    When the owner moves "Silver Falls" to a latitude alone
    Then the value of "longitude" is refused

  Scenario: A video taken away
    When the owner takes the video "https://example.com/1" away from "Silver Falls"
    Then the spot has the references ""

  Scenario: Two that are one
    Given 1 day passes
    And the spot "The Falls", which the map does not know, in "Midtown" with "https://example.com/2"
    And the owner noted "Go in spring" on "Silver Falls"
    And the owner noted "Bring a towel" on "The Falls"
    And the owner was at "The Falls"
    When the owner merges "The Falls" into "Silver Falls"
    Then the spots the owner was at are "Silver Falls"
    And there is 1 spot
    And the spot has the references "https://example.com/2, https://example.com/1"
    And the note of the spot is "Go in spring / Bring a towel"

  Scenario Outline: Two that are one, and a star
    Given the spot "The Falls", which the map does not know, in "Midtown" with "https://example.com/2"
    And the owner starred "<starred>"
    When the owner merges "The Falls" into "Silver Falls"
    Then the spot has a star

    Examples:
      | starred      |
      | Silver Falls |
      | The Falls    |

  Scenario Outline: Something else of it is changed at the same moment
    Given the spot "The Falls", which the map does not know, in "Midtown" with "https://example.com/2"
    And the owner said that "Silver Falls" goes through "Northtown, Southtown"
    And "Silver Falls" gets a star while the next change waits
    When <change>
    Then the spot has a star

    Examples:
      | change                                                                                                     |
      | the owner notes "Go in spring" on "Silver Falls"                                                           |
      | the owner merges "The Falls" into "Silver Falls"                                                           |
      | the owner merges "Silver Falls" into "The Falls"                                                           |
      | the owner saves "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/3"          |
      | the owner gives "Silver Falls" the line from "Northtown" to "Easttown"                                   |
      | the owner takes the route of "Silver Falls" away                                                           |

  Scenario Outline: It is removed at the same moment
    Given "Silver Falls" is removed while the next change waits
    When <change>
    Then there is no such spot
    And there are 0 spots

    Examples:
      | change                                                                   |
      | the owner notes "Go in spring" on "Silver Falls"                         |
      | the owner gives "Silver Falls" the line from "Northtown" to "Easttown" |

  Scenario: One with itself
    When the owner merges "Silver Falls" into "Silver Falls"
    Then the value of "merge" is refused
    And there is 1 spot

  Scenario: Removed
    When the owner removes "Silver Falls"
    Then there are 0 spots
    When the owner removes a spot that does not exist
    Then there is no such spot
