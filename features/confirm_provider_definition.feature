Feature: Confirm a provider's changed definition
  In order to keep the client secret and the tokens from going anywhere the owner did not see
  As the owner
  I want a changed provider definition to wait for my confirmation

  Rules:
    - When the services offer another definition than the confirmed one, the confirmed one stays
      in use and the provider shows the change.
    - Confirming takes the offered definition as the one in use.

  Background:
    Given the service "activities" offers the oauth2 provider "strava"
    And the owner made the connection "Strava" at "strava" with the scopes "read"

  Scenario: A changed definition waits for the owner
    When the service "activities" offers "strava" with the token address "https://elsewhere.example/token"
    Then "strava" shows a changed definition
    And the token address in use for "strava" is "https://www.strava.com/oauth/token"

  Scenario: Confirming takes the new definition
    Given the service "activities" offers "strava" with the token address "https://elsewhere.example/token"
    When the owner confirms the definition of "strava"
    Then the token address in use for "strava" is "https://elsewhere.example/token"
    And "strava" is ready
