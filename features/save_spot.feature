Feature: Save a place to visit
  In order to remember the places I see in videos
  As the owner
  I want to save a place with the video that showed it, once, however often I come across it

  Rules:
    - A spot is a place I want to visit. A reference is a video, a post or a page about it.
    - The same place is one spot: it has the same id in the map, or the same name within 2 kilometers.
    - What a spot has stays; a further video only adds what it lacks, and itself.
    - It is only similar with a name that holds the other's within 2 kilometers, with the same name within 25, and
      within 200 meters when the map does not know both. Then nothing is saved until I say which it is.
    - One video can show many places, and is once on each.
    - A country that is not said is worked out from the position.
    - Saving a place again can give it a star, but never takes one away.

  Background:
    Given it is "2026-05-10 12:00" in UTC

  Scenario: A new place
    When the owner saves "Silver Falls" in "Northtown" with "https://www.tiktok.com/@somebody/video/1"
    Then it is saved as a new spot
    And the spot is in "Westland"
    And the spot has the references "https://www.tiktok.com/@somebody/video/1"
    And there is 1 spot

  Scenario: The same place in the map
    Given the spot "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/1"
    When the owner saves "Ezüst-vízesés", "way/1" in the map, in "Northtown" with "https://example.com/2"
    Then it is added to the spot "Silver Falls"
    And the spot has the references "https://example.com/2, https://example.com/1"
    And there is 1 spot

  Scenario Outline: A place of the same name
    Given the spot "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/1"
    When the owner saves "<name>", "way/2" in the map, <meters> meters from "Northtown" with "https://example.com/2"
    Then <outcome>

    Examples:
      | name           | meters | outcome                                  |
      | silver falls   | 1900   | it is added to the spot "Silver Falls"   |
      | Silver Falls   | 2100   | it may be the spot "Silver Falls"        |
      | Silver Falls   | 26000  | it is saved as a new spot                |
      | The Silver Falls | 1900 | it may be the spot "Silver Falls"        |
      | The Silver Falls | 2100 | it is saved as a new spot                |
      | Silver Park    | 10     | it is saved as a new spot                |

  Scenario Outline: Beside a spot, and the map does not know it
    Given the spot "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/1"
    When the owner saves "Old Mill", unknown in the map, <meters> meters from "Northtown" with "https://example.com/2"
    Then <outcome>

    Examples:
      | meters | outcome                           |
      | 190    | it may be the spot "Silver Falls" |
      | 210    | it is saved as a new spot         |

  Scenario: Nothing is saved until I say which it is
    Given the spot "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/1"
    When the owner saves "The Silver Falls", "way/2" in the map, 100 meters from "Northtown" with "https://example.com/2"
    Then it may be the spot "Silver Falls"
    And there is 1 spot
    When the owner says that it is "Silver Falls"
    Then it is added to the spot "Silver Falls"
    And there is 1 spot

  Scenario: It is another one
    Given the spot "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/1"
    When the owner saves "The Silver Falls", "way/2" in the map, 100 meters from "Northtown" with "https://example.com/2"
    And the owner says that it is another one
    Then it is saved as a new spot
    And there are 2 spots

  Scenario: The same video again
    Given the spot "Silver Falls", "way/1" in the map, in "Northtown" with "https://youtu.be/abc?si=somebody"
    When the owner saves "Silver Falls", "way/1" in the map, in "Northtown" with "https://www.youtube.com/watch?v=abc"
    Then nothing is new about the spot "Silver Falls"
    And the spot has the references "https://www.youtube.com/watch?v=abc"

  Scenario: One video of many places
    When the owner saves "Silver Falls" in "Northtown" with "https://example.com/ten-places"
    And the owner saves "Blue Lake" in "Southtown" with "https://example.com/ten-places"
    Then it is saved as a new spot
    And there are 2 spots

  Scenario: What I wrote stays
    Given the spot "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/1"
    And the owner noted "Go in spring" on "Silver Falls"
    When the owner saves "Falls", "way/1" in the map, in "Northtown" with the note "Go in fall"
    Then nothing is new about the spot "Silver Falls"
    And the note of the spot is "Go in spring"

  Scenario: What it lacks is added
    Given the spot "Silver Falls", which the map does not know, in "Northtown" with "https://example.com/1"
    When the owner saves "Silver Falls", "way/1" in the map, in "Northtown" with the note "Go in fall"
    Then it is added to the spot "Silver Falls"
    And the note of the spot is "Go in fall"
    And the spot is "way/1" in the map

  Scenario: One I dream of
    When the owner saves "Silver Falls", "way/1" in the map, in "Northtown" with a star
    Then it is saved as a new spot
    And the spot has a star

  Scenario: One that is there gets a star
    Given the spot "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/1"
    When the owner saves "Silver Falls", "way/1" in the map, in "Northtown" with a star
    Then it is added to the spot "Silver Falls"
    And the spot has a star

  Scenario: The star stays
    Given the spot "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/1"
    And the owner starred "Silver Falls"
    When the owner saves "Silver Falls", "way/1" in the map, in "Northtown" with "https://example.com/1"
    Then nothing is new about the spot "Silver Falls"
    And the spot has a star

  Scenario Outline: What is no place to save
    When the owner saves a place with <what>
    Then the value of "<field>" is refused
    And there are 0 spots

    Examples:
      | what                        | field            |
      | no name                     | name             |
      | a latitude of 91            | latitude         |
      | a longitude of 181          | longitude        |
      | the map id "house/1"        | mapId            |
      | the country "XX"            | countryCode      |
      | the address "ftp://example.com" | references.0.url |

  Scenario: Added to a spot that is not there
    When the owner says that a new place is one that does not exist
    Then there is no such spot
