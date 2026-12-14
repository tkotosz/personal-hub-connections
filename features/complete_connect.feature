Feature: Complete a connect
  In order to keep an account's tokens
  As the owner
  I want the provider's code exchanged when it sends me back

  Rules:
    - The state is used once, within 10 minutes of the connect.
    - The connection keeps the tokens, the account the provider names, and the scopes granted:
      what the token answer says, else what the callback said, else the ones asked for.
    - Connecting is announced (connections.connection.connected).

  Background:
    Given the service "activities" offers the oauth2 provider "strava"
    And the owner entered the client of "strava"
    And the owner made the connection "Strava write" at "strava" with the scopes "activity:read_all,activity:write"

  Scenario: The connection is connected
    Given the owner started connecting "Strava write"
    When the provider sends the owner back with a code and the scopes "read,activity:read_all,activity:write"
    Then the connection "Strava write" is connected
    And it has the scopes "read,activity:read_all,activity:write"
    And its account is "Alex"
    And it is announced as connected

  Scenario: A state works once
    Given the owner started connecting "Strava write"
    And the provider sent the owner back with a code
    When the provider sends the owner back with a code
    Then the connect is refused as not waiting

  Scenario: A state is good for 10 minutes
    Given the owner started connecting "Strava write"
    And 11 minutes pass
    When the provider sends the owner back with a code
    Then the connect is refused as not waiting

  Scenario: The provider refuses the code
    Given the owner started connecting "Strava write"
    When the provider sends the owner back with a code it does not accept
    Then the connect is refused by the provider
    And the connection "Strava write" is not connected
