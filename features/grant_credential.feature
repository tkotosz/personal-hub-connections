Feature: Grant a connection to a service
  In order to give each service only what it needs
  As the owner
  I want to grant a connection to the services that may use it

  Rules:
    - A service gets a connection of a provider only when its connections.yaml lists that provider.
    - The connection has every scope the service needs (asked for before connecting, granted after).
    - A service has at most one connection per provider: granting another replaces it.
    - Granting is announced (connections.grant.given; a replaced grant, connections.grant.revoked).

  Background:
    Given the service "activities" offers the oauth2 provider "strava"
    And the service "activities" needs "strava" with the scopes "activity:read_all,activity:write"
    And the service "wornways" needs "strava" with the scopes "activity:read_all"
    And the owner made the connection "Strava write" at "strava" with the scopes "activity:read_all,activity:write"
    And the owner made the connection "Strava read" at "strava" with the scopes "activity:read_all"

  Scenario: A connection is granted
    When the owner grants "Strava write" to "activities"
    Then "Strava write" is now granted to "activities"
    And it is announced as given

  Scenario: A connection with more than needed may be granted
    When the owner grants "Strava write" to "wornways"
    Then "Strava write" is now granted to "wornways"

  Scenario: A connection lacking a scope is refused
    When the owner grants "Strava read" to "activities"
    Then the grant is refused for the missing scope "activity:write"

  Scenario: A service that does not need the provider is refused
    When the owner grants "Strava read" to "matters"
    Then the grant is refused as not needed

  Scenario: Granting another connection replaces the first
    Given "Strava write" is granted to "wornways"
    When the owner grants "Strava read" to "wornways"
    Then "Strava read" is now granted to "wornways"
    And "Strava write" is now granted to no service
