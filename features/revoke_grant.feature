Feature: Revoke a grant
  In order to stop a service from using a connection
  As the owner
  I want to end its grant

  Rules:
    - Only a grant that exists can end; ending it is announced (connections.grant.revoked).

  Background:
    Given the service "activities" offers the oauth2 provider "strava"
    And the service "activities" needs "strava" with the scopes "activity:read_all"
    And the owner made the connection "Strava read" at "strava" with the scopes "activity:read_all"

  Scenario: The grant ends
    Given "Strava read" is granted to "activities"
    When the owner revokes the grant of "Strava read" to "activities"
    Then "Strava read" is now granted to no service
    And it is announced as revoked

  Scenario: No grant, nothing to end
    When the owner revokes the grant of "Strava read" to "activities"
    Then the revoke is refused as not granted
