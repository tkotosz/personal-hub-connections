Feature: Read where the connections stand
  In order to see what needs doing
  As the owner
  I want every provider, need and connection with its state

  Rules:
    - A provider is invalid, unconfirmed, changed, missing its client, or ready, the first that applies.
    - Each need shows the connection granted for it.

  Scenario: The states of providers
    Given the service "activities" offers the oauth2 provider "strava"
    And the service "activities" offers the oauth2 provider "ride-with-gps"
    And the service "activities" offers the fields provider "garmin" with the secret field "key"
    And the service "files" offers a broken provider "google-drive"
    And the owner entered the client of "strava"
    And the owner confirmed the definition of "ride-with-gps"
    When the owner reads the status
    Then the provider "strava" is "ready"
    And the provider "ride-with-gps" is "client_missing"
    And the provider "garmin" is "unconfirmed"
    And the provider "google-drive" is "invalid"

  Scenario: The needs show their grants
    Given the service "activities" offers the oauth2 provider "strava"
    And the service "activities" needs "strava" with the scopes "activity:read_all"
    And the service "wornways" needs "strava" with the scopes "activity:read_all"
    And the owner made the connection "Strava read" at "strava" with the scopes "activity:read_all"
    And "Strava read" is granted to "activities"
    When the owner reads the status
    Then the need of "activities" for "strava" has "Strava read"
    And the need of "wornways" for "strava" has nothing granted
