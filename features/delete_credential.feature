Feature: Delete a connection
  In order to be rid of a connection I no longer use
  As the owner
  I want it deleted, with its secrets and its grants

  Rules:
    - The connection goes for good (it holds secrets: no restore); its grants are revoked, and both are announced.

  Scenario: The connection and its grants go
    Given the service "activities" offers the oauth2 provider "strava"
    And the service "activities" needs "strava" with the scopes "activity:read_all"
    And the owner made the connection "Strava read" at "strava" with the scopes "activity:read_all"
    And "Strava read" is granted to "activities"
    When the owner deletes "Strava read"
    Then there is no connection "Strava read"
    And "activities" has no connection of "strava"
    And it is announced as deleted

  Scenario: An unknown connection cannot be deleted
    When the owner deletes a connection that does not exist
    Then it is refused as an unknown connection
