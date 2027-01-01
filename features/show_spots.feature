Feature: See the places to visit
  In order to find where to go
  As the owner
  I want to see the places I saved, all or some of them

  Rules:
    - The one saved last comes first.
    - Words are looked for in the name, the note and the titles of the videos, whatever their case and accents.

  Background:
    Given it is "2026-05-10 12:00" in UTC
    And the spot "Silver Falls", a waterfall, in "Northtown" with the video "Ten hidden places"
    And 1 day passes
    And the spot "Kék-tó", a water, in "Easttown" with the video "Swimming in May"
    And the owner noted "Cold!" on "Kék-tó"
    And the owner starred "Silver Falls"

  Scenario: All of them
    Then the spots to visit are "Kék-tó, Silver Falls"

  Scenario Outline: Some of them
    When the owner looks for spots <which>
    Then the spots found are "<spots>"

    Examples:
      | which               | spots                |
      | in the country "XE" | Kék-tó               |
      | of kind "waterfall" | Silver Falls         |
      | with "kek to"       | Kék-tó               |
      | with a star         | Silver Falls         |
      | without a star      | Kék-tó               |
      | with "cold"         | Kék-tó               |
      | with "HIDDEN"       | Silver Falls         |
      | with " "            | Kék-tó, Silver Falls |
      | with "!"            |                      |
      | with "desert"       |                      |

  Scenario: What is no country
    When the owner looks for spots in the country "West"
    Then the value of "countryCode" is refused
