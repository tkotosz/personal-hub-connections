Feature: A service gets its credential
  In order to call an outside service
  As a hub service
  I want the current credential of the connection granted to me

  Rules:
    - Only a provider the service's connections.yaml lists, and only the connection granted to it.
    - An access token expiring within 5 minutes is refreshed first; the provider may give a new
      refresh token, which replaces the old one.
    - A provider refusing the refresh makes the connection failing: announced, and the owner is
      notified once.
    - A provider not answering is "try later": the connection is not failing.
    - A fields connection gives its values, and the header to send when the provider says how.
    - The provider is reached with the definition the owner confirmed, whatever the files say now.

  Background:
    Given the service "activities" offers the oauth2 provider "strava"
    And the service "activities" needs "strava" with the scopes "activity:read_all"
    And the owner entered the client of "strava"
    And the owner made the connection "Strava read" at "strava" with the scopes "activity:read_all"

  Scenario: The service gets the access token
    Given "Strava read" is connected
    And "Strava read" is granted to "activities"
    When "activities" asks for its "strava" credential
    Then it gets the access token "access-1"
    And "Strava read" was last used now

  Scenario: A token about to expire is refreshed first
    Given "Strava read" is connected
    And "Strava read" is granted to "activities"
    And 5 hours and 56 minutes pass
    When "activities" asks for its "strava" credential
    Then it gets the access token "access-2"
    And the provider was asked with the refresh token "refresh-1"
    When "activities" asks for its "strava" credential
    Then it gets the access token "access-2"
    And the provider refreshed once

  Scenario: The provider refuses the refresh
    Given "Strava read" is connected
    And "Strava read" is granted to "activities"
    And 6 hours pass
    And the provider will refuse the next request
    When "activities" asks for its "strava" credential
    Then it is told the connection is failing
    And the connection "Strava read" is failing
    And the owner is notified once that "Strava read" stopped working
    When "activities" asks for its "strava" credential
    Then it is told the connection is failing
    And the owner is notified once that "Strava read" stopped working

  Scenario: The provider does not answer
    Given "Strava read" is connected
    And "Strava read" is granted to "activities"
    And 6 hours pass
    And the provider will not answer the next request
    When "activities" asks for its "strava" credential
    Then it is told to try again later
    And the connection "Strava read" is connected

  Scenario: The refresh uses the confirmed definition
    Given "Strava read" is connected
    And "Strava read" is granted to "activities"
    And the service "activities" offers "strava" with the token address "https://elsewhere.example/token"
    And 6 hours pass
    When "activities" asks for its "strava" credential
    Then the provider was asked at "https://www.strava.com/oauth/token"

  Scenario: A provider the service does not list
    When "matters" asks for its "strava" credential
    Then it is told the provider is not needed

  Scenario: No connection granted
    When "activities" asks for its "strava" credential
    Then it is told nothing is granted

  Scenario: Granted but not connected
    Given "Strava read" is granted to "activities"
    When "activities" asks for its "strava" credential
    Then it is told the connection is not connected

  Scenario: A fields connection gives its values and header
    Given the service "notes" offers the fields provider "foobar" with the secret field "token" sent as bearer
    And the service "notes" needs "foobar"
    And the owner made the connection "Foobar" at "foobar"
    And the owner entered the value "t0k3n" for "token" of "Foobar"
    And "Foobar" is granted to "notes"
    When "notes" asks for its "foobar" credential
    Then it gets the field "token" with "t0k3n"
    And it gets the header "Authorization" with "Bearer t0k3n"
