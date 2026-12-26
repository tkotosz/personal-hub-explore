Feature: Draw the borders
  In order to see it all on a map
  As the owner
  I want the borders of a country and of its regions

  Background:
    Given the regions are known

  Scenario: A country
    When the border of "Westland" is drawn
    Then the borders are those of "Westland"

  Scenario: Its regions
    When the borders of the regions of "Westland" are drawn
    Then the borders are those of "North, South"

  Scenario: Some regions by their ids
    When the borders of the regions "North, South" and one that does not exist are drawn
    Then the borders are those of "North, South"

  Scenario: No such country
    When the border of a country that does not exist is drawn
    Then there are no borders

  Scenario: Some towns
    Given the towns are known
    When the borders of the towns "Midtown, Northtown" are drawn
    Then the borders are those of "Midtown, Northtown"
