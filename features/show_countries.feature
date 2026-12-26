Feature: Show the countries
  In order to see how much of the world I have seen
  As the owner
  I want the countries I was in, with how much I was there

  Rules:
    - A day with an activity or a photo is a day there; two things on one day are one day.
    - The country with the most days comes first.
    - The day is the one it was at the place.
    - A filter counts only its source, its sports, its period. A picked sport leaves the photos out.

  Background:
    Given the regions are known
    And an activity "a1", "cycling", from "Northtown" to "Southtown" on "2025-07-01"
    And an activity "a2", "hiking", from "Easttown" to "Easttown" on "2026-03-01"
    And a photo "p1" in "Northtown" on "2025-07-01"
    And a photo "p2" in "Northtown" on "2025-07-02"
    And a photo "p3" in "Easttown" on "2026-05-01"
    And a photo "p4" in "Easttown" on "2026-05-02"
    And everything is read

  Scenario: Everything
    When the owner looks at the countries
    Then the countries are:
      | country  | days | activities | photos | regions | first day  | last day   |
      | Eastland | 3    | 1          | 2      | 1 of 1  | 2026-03-01 | 2026-05-02 |
      | Westland | 2    | 1          | 2      | 2 of 2  | 2025-07-01 | 2025-07-02 |

  Scenario: Only the photos
    When the owner looks at the countries by "photos"
    Then the countries are:
      | country  | days | activities | photos | regions | first day  | last day   |
      | Eastland | 2    | 0          | 2      | 1 of 1  | 2026-05-01 | 2026-05-02 |
      | Westland | 2    | 0          | 2      | 1 of 2  | 2025-07-01 | 2025-07-02 |

  Scenario: Only a sport
    When the owner looks at the countries by the sport "cycling"
    Then the countries are:
      | country  | days | activities | photos | regions | first day  | last day   |
      | Westland | 1    | 1          | 0      | 2 of 2  | 2025-07-01 | 2025-07-01 |

  Scenario: Only a period
    When the owner looks at the countries from "2026-01-01" to "2026-05-01"
    Then the countries are:
      | country  | days | activities | photos | regions | first day  | last day   |
      | Eastland | 2    | 1          | 1      | 1 of 1  | 2026-03-01 | 2026-05-01 |

  Scenario: All countries, visited or not
    When the owner looks at all countries by the sport "cycling"
    Then the countries are:
      | country  | days | activities | photos | regions | first day  | last day   |
      | Westland | 1    | 1          | 0      | 2 of 2  | 2025-07-01 | 2025-07-01 |
      | Eastland | 0    | 0          | 0      | 0 of 1  |            |            |

  Scenario: A period that is none
    When the owner looks at the countries from "yesterday" to "2026-05-01"
    Then the filter is refused for its "from"
