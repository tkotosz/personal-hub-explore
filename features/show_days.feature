Feature: Show the days in a region
  In order to remember what I did there
  As the owner
  I want the days I was in a region, with their activities and photos

  Rules:
    - The latest day comes first, the first photo of a day before the later ones.
    - A region I said I was not in has no days.

  Background:
    Given the regions are known
    And an activity "a1", "cycling", from "Northtown" to "Southtown" on "2025-07-01"
    And a photo "p1" in "Northtown" on "2025-07-01"
    And a photo "p2" in "Northtown" on "2025-07-02"
    And a photo "p3" in "Northtown" on "2025-07-03"
    And everything is read

  Scenario: The days
    When the owner looks at 2 days in "North"
    Then there are 3 days, and the ones shown are:
      | day        | activities | photos |
      | 2025-07-03 |            | p3     |
      | 2025-07-02 |            | p2     |

  Scenario: The next ones
    When the owner looks at 2 days in "North" after the first 2
    Then there are 3 days, and the ones shown are:
      | day        | activities | photos |
      | 2025-07-01 | a1         | p1     |

  Scenario: A region I was not in
    Given the owner said that they were not in "North"
    When the owner looks at 2 days in "North"
    Then there are 0 days, and none is shown

  Scenario: No such region
    When the owner looks at the days in a region that does not exist
    Then there is no such place

  Scenario: In a town
    Given the towns are known
    And an activity "t1", "cycling", from "Northtown" to "Southtown" on "2024-07-01"
    And a photo "t2" in "the fields of Midtown" on "2024-07-02"
    And 60 minutes pass
    And photos are imported
    And everything is read
    When the owner looks at 2 days in the town "Midtown"
    Then there are 3 days, and the ones shown are:
      | day        | activities | photos |
      | 2025-07-01 | a1         |        |
      | 2024-07-02 |            | t2     |

  Scenario: In a town visited for its many photos
    Given the towns are known
    And 20 photos in "the fields of Midtown" on "2025-07-02"
    And 60 minutes pass
    And photos are imported
    And everything is read
    When the owner looks at 2 days in the town "Midtown" after the first 1
    Then there are 2 days, and the ones shown are:
      | day        | activities | photos |
      | 2025-07-01 | a1         |        |

  Scenario: No such town
    When the owner looks at the days in a town that does not exist
    Then there is no such place
