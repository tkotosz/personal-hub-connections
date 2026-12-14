Feature: Remind the owner of expiries
  In order to renew a key before a service stops working
  As the owner
  I want to be reminded 14 days and 2 days before a connection expires

  Rules:
    - A connection with a known expiry is reminded of once at 14 days and once at 2 days.
    - A connection that is not connected is not reminded of.

  Background:
    Given the service "activities" offers the fields provider "garmin" with the secret field "key" and an expiry
    And the owner made the connection "Garmin key" at "garmin"

  Scenario: Reminded at 14 days, once
    Given the owner entered the value "abc" for "key" of "Garmin key", expiring on "2026-12-24"
    When the reminders are sent
    Then the owner is reminded that "Garmin key" expires in 9 days
    When the reminders are sent
    Then no reminder is sent

  Scenario: Reminded again at 2 days
    Given the owner entered the value "abc" for "key" of "Garmin key", expiring on "2026-12-24"
    And the reminders were sent
    And 8 days pass
    When the reminders are sent
    Then the owner is reminded that "Garmin key" expires tomorrow

  Scenario: Far from its expiry, no reminder
    Given the owner entered the value "abc" for "key" of "Garmin key", expiring on "2027-12-10"
    When the reminders are sent
    Then no reminder is sent

  Scenario: A disconnected connection is not reminded of
    Given the owner entered the value "abc" for "key" of "Garmin key", expiring on "2026-12-24"
    And the owner disconnected "Garmin key"
    When the reminders are sent
    Then no reminder is sent
