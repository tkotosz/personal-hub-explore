Feature: Show the regions
  In order to see which parts of a country I have explored
  As the owner
  I want every region of it, with how much I was there

  Background:
    Given the regions are known
    And an activity "a1", "cycling", from "Northtown" to "Northtown" on "2025-07-01"
    And a photo "p1" in "Northtown" on "2025-07-02"
    And everything is read

  Scenario: The regions of a country
    When the owner looks at the regions of "Westland"
    Then the regions are:
      | region | visited | days | activities | photos |
      | North  | yes     | 2    | 1          | 1      |
      | South  | no      | 0    | 0          | 0      |

  Scenario: With a filter
    When the owner looks at the regions of "Westland" by "photos"
    Then the regions are:
      | region | visited | days | activities | photos |
      | North  | yes     | 1    | 0          | 1      |
      | South  | no      | 0    | 0          | 0      |

  Scenario: One region
    When the owner looks at the region "North"
    Then the regions are:
      | region | visited | days | activities | photos |
      | North  | yes     | 2    | 1          | 1      |
