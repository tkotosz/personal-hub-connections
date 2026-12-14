Feature: Disconnect a connection
  In order to stop a connection from working
  As the owner
  I want its tokens forgotten

  Rules:
    - The tokens (or values) are forgotten; the grants stay, so connecting again restores the services.
    - Nothing is revoked at the provider: a revoke there ends every authorization of the app.

  Scenario: The tokens are forgotten and the grants kept
    Given the service "activities" offers the oauth2 provider "strava"
    And the service "activities" needs "strava" with the scopes "activity:read_all"
    And the owner entered the client of "strava"
    And the owner made the connection "Strava read" at "strava" with the scopes "activity:read_all"
    And "Strava read" is connected
    And "Strava read" is granted to "activities"
    When the owner disconnects "Strava read"
    Then the connection "Strava read" is not connected
    And "Strava read" is now granted to "activities"
    And nothing was revoked at the provider
    And it is announced as disconnected
