Feature: What the bills cost
  The owner's bills added up over a span of months: per month, per bill type, per property (the
  owner's own bills as one group) or per provider; and the fixed charges running in a month.

  Rules:
  - A bill counts in the month its usage period starts (a yearly premium in its first month), with
    its total, in its own currency; amounts in different currencies are never added together.
  - Rent is no cost: here it is what a tenant owes the owner, so it is left out.
  - Only PARSED bills count; the bills still waiting for their place are counted apart.
  - A recurring bill runs from its first month to its last; per month, a quarterly one counts a
    third and a yearly one a twelfth of its amount (rounded).

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    And today is 2026-12-14 09:00
    And "Flat A" has these bills:
      | name      | type        | period                  | total | to pay |
      | water oct | WATER       | 2026-10-01 - 2026-10-31 | 3000  | 3000   |
      | power oct | ELECTRICITY | 2026-10-09 - 2026-11-08 | 12000 | 11000  |
      | water nov | WATER       | 2026-11-01 - 2026-11-30 | 3100  | 3100   |
    And the owner added a personal PHONE bill for 2026-11-01 - 2026-11-30 of 5000 labeled "phone nov"
    And the owner added a personal INSURANCE bill for 2026-11-05 - 2027-11-04 of 36000 labeled "car insurance"

  Scenario: Per month
    When the owner adds up the costs of 2026-10 to 2026-11 by MONTH
    Then the costs are:
      | group   | HUF   |
      | 2026-10 | 15000 |
      | 2026-11 | 44100 |
    And the costs come to 59100 HUF

  Scenario: Per property, the owner's own bills as one group
    When the owner adds up the costs of 2026-10 to 2026-11 by PROPERTY
    Then the costs are:
      | group    | HUF   |
      | Flat A   | 18100 |
      | Personal | 41000 |

  Scenario: Per bill type
    When the owner adds up the costs of 2026-11 to 2026-11 by TYPE
    Then the costs are:
      | group     | HUF   |
      | insurance | 36000 |
      | phone     | 5000  |
      | water     | 3100  |

  Scenario: Amounts in another currency are added up apart
    Given the owner added a personal SUBSCRIPTION bill for 2026-11-21 - 2026-12-20 of 90 EUR labeled "cloud plan"
    When the owner adds up the costs of 2026-11 to 2026-11 by MONTH
    Then the costs are:
      | group   | EUR | HUF   |
      | 2026-11 | 90  | 44100 |
    And the costs come to 90 EUR and 44100 HUF

  Scenario: Rent, what a tenant owes the owner, is no cost
    Given "Flat A" has these bills:
      | name     | type | period                  | total  | to pay |
      | rent oct | RENT | 2026-10-01 - 2026-10-31 | 100000 | 100000 |
    When the owner adds up the costs of 2026-10 to 2026-11 by MONTH
    Then the costs come to 59100 HUF

  Scenario: Bills waiting for their place are counted apart
    Given the electricity bill "line.pdf" arrived with:
      | customer | C-9 |
    When the owner adds up the costs of 2026-10 to 2026-11 by MONTH
    Then the costs come to 59100 HUF
    And 1 bill waits for its place

  Scenario: A span that ends before it starts is refused
    When the owner adds up the costs of 2026-11 to 2026-10 by MONTH
    Then it is refused with INVALID_MONTH

  Scenario: The fixed charges running in a month, and what they come to per month
    Given the owner defined the recurring MORTGAGE "mortgage" of "Flat A" of 250000 from 2026-03
    And the owner defined the personal yearly recurring INSURANCE "home insurance" of 60000 from 2026-02
    And the owner defined the personal quarterly recurring SUBSCRIPTION "storage" of 3000 from 2026-12
    And the owner defined the personal monthly recurring PHONE "old plan" of 4000 from 2026-01
    And the owner ends "old plan" with 2026-11
    And the owner defined the recurring RENT "rent" of "Flat A" of 100000 from 2026-01
    When the owner looks at the fixed charges of 2026-12
    Then the fixed charges are:
      | label          | amount | per month |
      | mortgage       | 250000 | 250000    |
      | home insurance | 60000  | 5000      |
      | storage        | 3000   | 1000      |
    And the fixed charges come to 256000 HUF a month
