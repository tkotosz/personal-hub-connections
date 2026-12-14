Feature: Create a connection
  In order to give services credentials of an outside account
  As the owner
  I want to make a named connection at a provider

  Rules:
    - A connection has a name of 1 to 80 characters, and starts not connected.
    - An oauth2 connection keeps the scopes to ask for when connecting.
    - The first connection of a fields provider confirms its definition (it has no client).

  Scenario: An oauth2 connection is made with its scopes
    Given the service "activities" offers the oauth2 provider "strava"
    When the owner makes the connection "Strava write" at "strava" with the scopes "activity:read_all,activity:write"
    Then the connection "Strava write" is not connected
    And it asks for the scopes "activity:read_all,activity:write"

  Scenario: The first fields connection confirms the definition
    Given the service "activities" offers the fields provider "garmin" with the secret field "key"
    When the owner makes the connection "Garmin key" at "garmin"
    Then the definition of "garmin" is confirmed

  Scenario: An empty name is refused
    Given the service "activities" offers the oauth2 provider "strava"
    When the owner makes the connection "" at "strava"
    Then the connection is refused for its name

  Scenario: A provider no service offers is unknown
    When the owner makes the connection "Nowhere" at "nowhere"
    Then it is refused as an unknown provider
