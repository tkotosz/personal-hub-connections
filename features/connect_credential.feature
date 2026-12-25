Feature: Connect an oauth2 connection
  In order to get an account's tokens
  As the owner
  I want to be sent to the provider's login page

  Rules:
    - The login page's address carries the client id, connections' own callback address, the
      connection's scopes, a one-use state and the provider's own parameters.
    - With PKCE, it carries the challenge of a verifier connections keeps: its hash, or the verifier
      itself at a provider that supports only that.
    - A client-credentials provider has no login page: the connection is connected at once.

  Scenario: The browser is sent to the login page
    Given the service "activities" offers the oauth2 provider "strava"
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
    And the owner made the connection "Drive" at "google-drive" with the scopes "drive"
    When the owner connects "Drive"
    Then the address has "code_challenge_method" "S256"
    And the address carries a code challenge

  Scenario: A provider that supports only plain PKCE gets the verifier itself
    Given the service "shows" offers the oauth2 provider "lists" with plain PKCE
    And the owner made the connection "Lists" at "lists" with the scopes "write"
    When the owner connects "Lists"
    Then the address has "code_challenge_method" "plain"
    And the address has "code_challenge" "token-2"

  Scenario: Client credentials connect at once
    Given the service "weather" offers the oauth2 provider "forecasts" with client credentials
    And the owner made the connection "Forecasts" at "forecasts" with the scopes "read"
    When the owner connects "Forecasts"
    Then there is no login page
    And the connection "Forecasts" is connected
