Feature: Create a connection
  In order to give services credentials of an outside account
  As the owner
  I want to make a named connection at a provider

  Rules:
    - A connection has a name of 1 to 80 characters, and starts not connected.
    - An oauth2 connection has its own client (the app at the provider: id and secret, 1 to 500
      characters each) and keeps the scopes to ask for when connecting.
    - The first connection of a provider confirms its definition: the addresses its client secret
      and tokens go to are the ones the owner saw.

  Scenario: An oauth2 connection is made with its scopes
    Given the service "activities" offers the oauth2 provider "strava"
    When the owner makes the connection "Strava write" at "strava" with the scopes "activity:read_all,activity:write"
    Then the connection "Strava write" is not connected
    And it asks for the scopes "activity:read_all,activity:write"

  Scenario: Another connection of the same provider can use another app
    Given the service "activities" offers the oauth2 provider "strava"
    And the owner made the connection "Strava write" at "strava" with the scopes "activity:write"
    When the owner makes the connection "Strava other app" at "strava" with the client "client-2"
    Then the connection "Strava other app" has the client "client-2"
    And the connection "Strava write" has the client "client-1"

  Scenario: An oauth2 connection needs its client
    Given the service "activities" offers the oauth2 provider "strava"
    When the owner makes the connection "Strava" at "strava" without a client
    Then the connection is refused for its client

  Scenario: The first oauth2 connection confirms the definition
    Given the service "activities" offers the oauth2 provider "strava"
    When the owner makes the connection "Strava write" at "strava" with the scopes "activity:write"
    Then the definition of "strava" is confirmed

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
