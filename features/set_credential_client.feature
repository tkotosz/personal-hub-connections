Feature: Replace a connection's client
  In order to rotate an app's secret, or move a connection to another app
  As the owner
  I want to replace an oauth2 connection's client

  Rules:
    - The client id and secret are 1 to 500 characters each; the secret is never shown again.
    - Only oauth2 connections have a client.

  Scenario: The client is replaced
    Given the service "activities" offers the oauth2 provider "strava"
    And the owner made the connection "Strava write" at "strava" with the scopes "activity:write"
    When the owner gives "Strava write" the client "client-9" with secret "s3cret"
    Then the connection "Strava write" has the client "client-9"
    And its client secret is "s3cret"

  Scenario: An empty secret is refused
    Given the service "activities" offers the oauth2 provider "strava"
    And the owner made the connection "Strava write" at "strava" with the scopes "activity:write"
    When the owner gives "Strava write" the client "client-9" with secret ""
    Then the client is refused
    And the connection "Strava write" has the client "client-1"

  Scenario: A fields connection has no client
    Given the service "activities" offers the fields provider "garmin" with the secret field "key"
    And the owner made the connection "Garmin key" at "garmin"
    When the owner gives "Garmin key" the client "client-9" with secret "s3cret"
    Then it is refused as the wrong kind of provider
