Feature: Enter a fields connection's values
  In order to give services an API key, or a username and password
  As the owner
  I want to enter the values the provider's fields ask for

  Rules:
    - Every field gets a value of 1 to 4000 characters; no other value is taken.
    - The expiry is given exactly when the provider asks for one.
    - A secret value is never shown again.

  Background:
    Given the service "activities" offers the fields provider "garmin" with the secret field "key" and an expiry
    And the owner made the connection "Garmin key" at "garmin"

  Scenario: The values are kept and the connection connected
    When the owner enters the value "abc" for "key" of "Garmin key", expiring on "2027-12-10"
    Then the connection "Garmin key" is connected
    And it expires on "2027-12-10"
    And its field "key" is set but not shown

  Scenario: A missing value is refused
    When the owner enters the value "" for "key" of "Garmin key", expiring on "2027-12-10"
    Then the values are refused

  Scenario: The expiry is needed
    When the owner enters the value "abc" for "key" of "Garmin key"
    Then the values are refused
