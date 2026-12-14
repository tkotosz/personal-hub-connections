Feature: Set a provider's client
  In order to connect accounts at an oauth2 provider
  As the owner
  I want to enter the app I registered there (its client id and secret)

  Rules:
    - Entering the client confirms the provider's definition the services offer now: the
      addresses the client secret will be sent to are the ones the owner saw.
    - The client id and secret are 1 to 500 characters each.
    - Only oauth2 providers have a client.

  Scenario: The client is kept and the definition confirmed
    Given the service "activities" offers the oauth2 provider "strava"
    When the owner enters the client "123" with secret "s3cret" for "strava"
    Then "strava" has the client "123"
    And the definition of "strava" is confirmed

  Scenario: An empty secret is refused
    Given the service "activities" offers the oauth2 provider "strava"
    When the owner enters the client "123" with secret "" for "strava"
    Then the client is refused
    And "strava" has no client

  Scenario: A fields provider has no client
    Given the service "activities" offers the fields provider "garmin" with the secret field "key"
    When the owner enters the client "123" with secret "s3cret" for "garmin"
    Then it is refused as the wrong kind of provider

  Scenario: A provider no service offers is unknown
    When the owner enters the client "123" with secret "s3cret" for "nowhere"
    Then it is refused as an unknown provider
