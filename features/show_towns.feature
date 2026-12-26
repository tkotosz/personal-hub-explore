Feature: Show the towns
  In order to see which towns I have been to, and which I only passed
  As the owner
  I want every town of a region, and all the towns I was in, with how much I was there

  Rules:
    - A town that was reached once is visited. Its numbers are those of the days it was reached.
    - One that was never reached is visited too with 20 or more photos inside its border.
    - Any other whose border was crossed is passed. Its numbers are those of passing through.

  Background:
    Given the towns are known
    And an activity "a1", "cycling", from "Northtown" to "Southtown" on "2025-07-01"
    And a photo "p1" in "the fields of Midtown" on "2025-07-02"
    And a photo "p2" in "Southtown" on "2025-07-03"
    And everything is read

  Scenario: The towns of a region
    When the owner looks at the towns of "South"
    Then the towns are:
      | town      | state   | days | activities | photos | first day  |
      | Midtown   | passed  | 2    | 1          | 1      | 2025-07-01 |
      | Southtown | visited | 2    | 1          | 1      | 2025-07-01 |
    And 1 town of "South" is visited, of 2
    And 2 towns of "Westland" are visited, of 3

  Scenario: Reached at last
    Given a photo "p3" in "Midtown" on "2025-07-04"
    And 60 minutes pass
    And photos are imported
    And everything is read
    When the owner looks at the town "Midtown"
    Then the towns are:
      | town    | state   | days | activities | photos | first day  |
      | Midtown | visited | 1    | 0          | 1      | 2025-07-04 |

  Scenario Outline: Many photos, but never near the center
    Given <more> photos in "the fields of Midtown" on "2025-07-04"
    And 60 minutes pass
    And photos are imported
    And everything is read
    When the owner looks at the town "Midtown"
    Then the towns are:
      | town    | state   | days | activities | photos   | first day  |
      | Midtown | <state> | 3    | 1          | <photos> | 2025-07-01 |
    And <in the region>, of 2

    Examples:
      | more | photos | state   | in the region                  |
      | 18   | 19     | passed  | 1 town of "South" is visited   |
      | 19   | 20     | visited | 2 towns of "South" are visited |

  Scenario: Many photos, but a filter leaves them out
    Given 19 photos in "the fields of Midtown" on "2025-07-04"
    And 60 minutes pass
    And photos are imported
    And everything is read
    When the owner looks at all towns by "activities"
    Then the towns are:
      | town      | state   | days | activities | photos | first day  |
      | Midtown   | passed  | 1    | 1          | 0      | 2025-07-01 |
      | Northtown | visited | 1    | 1          | 0      | 2025-07-01 |
      | Southtown | visited | 1    | 1          | 0      | 2025-07-01 |

  Scenario: Every town I was in, the latest new one first
    Given the owner said that they were not in "Northtown"
    When the owner looks at all towns by "photos"
    Then the towns are:
      | town      | state   | days | activities | photos | first day  |
      | Southtown | visited | 1    | 0          | 1      | 2025-07-03 |
      | Midtown   | passed  | 1    | 0          | 1      | 2025-07-02 |

  Scenario: A town only said by hand
    Given the owner said that they were in "Midtown"
    When the owner looks at all towns
    Then the towns are:
      | town      | state   | days | activities | photos | first day  |
      | Midtown   | visited | 2    | 1          | 1      | 2025-07-01 |
      | Northtown | visited | 1    | 1          | 0      | 2025-07-01 |
      | Southtown | visited | 2    | 1          | 1      | 2025-07-01 |

  Scenario: No such town
    When the owner looks at a town that does not exist
    Then there are no towns

  Scenario: Not read yet
    When the owner looks at the regions of "Eastland"
    Then nothing is known of the towns of "Eastland"
