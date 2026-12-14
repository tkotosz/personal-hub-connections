Feature: Connect an oauth2 connection
  In order to get an account's tokens
  As the owner
  I want to be sent to the provider's login page

  Rules:
    - The login page's address carries the client id, connections' own callback address, the
      connection's scopes, a one-use state and the provider's own parameters.
    - With PKCE, it carries the challenge of a verifier connections keeps.
    - Without the provider's client, nothing starts.
    - A client-credentials provider has no login page: the connection is connected at once.

  Scenario: The browser is sent to the login page
    Given the service "activities" offers the oauth2 provider "strava"
    And the owner entered the client of "strava"
    And the owner made the connection "Strava write" at "strava" with the scopes "activity:read_all,activity:write"
    When the owner connects "Strava write"
    Then the browser is sent to "https://www.strava.com/oauth/authorize"
    And the address has "client_id" "client-1"
    And the address has "redirect_uri" "https://admin.example.test/connections/callback"
    And the address has "scope" "activity:read_all,activity:write"
    And the address has "approval_prompt" "force"
    And the address carries a state

  Scenario: With PKCE the address has the challenge
    Given the service "files" offers the oauth2 provider "google-drive" with PKCE
    And the owner entered the client of "google-drive"
    And the owner made the connection "Drive" at "google-drive" with the scopes "drive"
    When the owner connects "Drive"
    Then the address has "code_challenge_method" "S256"
    And the address carries a code challenge

  Scenario: Without the client nothing starts
    Given the service "activities" offers the oauth2 provider "strava"
    And the owner confirmed the definition of "strava"
    And the owner made the connection "Strava write" at "strava" with the scopes "activity:write"
    When the owner connects "Strava write"
    Then it is refused for the missing client

  Scenario: Client credentials connect at once
    Given the service "weather" offers the oauth2 provider "forecasts" with client credentials
    And the owner entered the client of "forecasts"
    And the owner made the connection "Forecasts" at "forecasts" with the scopes "read"
    When the owner connects "Forecasts"
    Then there is no login page
    And the connection "Forecasts" is connected
