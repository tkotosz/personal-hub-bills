Feature: Recurring bills
  A fixed charge of a property (common cost, rent, a mortgage installment) or of the owner's own (a
  premium, a subscription) makes its bill on the first of its months: no document, PARSED.

  Rules:
  - Monthly, quarterly or yearly: its first month sets the months it falls in, and each bill covers
    1, 3 or 12 months from its month.
  - With no property it is the owner's own: its bills are kept personal.
  - Months from its first up to the current one are made; a month missed is caught up.
  - A month is made once, even when its bill was deleted.
  - A new amount applies from a month on: bills made already keep theirs.
  - Ended with a last month: bills made for later months are removed, unless a statement holds one.

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    And today is 2026-12-14 09:00

  Scenario: Defined from a past month, its months up to now are made at once
    When the owner defines the recurring COMMON_COST "common cost" of "Flat A" of 20000 from 2026-10
    Then "Flat A" has recurring bills for 2026-10, 2026-11, 2026-12
    And the recurring bill of 2026-11 is a PARSED COMMON_COST bill of 20000 used from 2026-11-01 to 2026-11-30

  Scenario: A new month's bill is made on its first day, once
    Given the owner defined the recurring RENT "rent" of "Flat A" of 150000 from 2026-12
    And today is 2027-01-01 00:30
    When the recurring bills are made
    And the recurring bills are made
    Then "Flat A" has recurring bills for 2026-12, 2027-01

  Scenario: Months missed while the service was down are caught up
    Given the owner defined the recurring RENT "rent" of "Flat A" of 150000 from 2026-12
    And today is 2027-03-02 10:00
    When the recurring bills are made
    Then "Flat A" has recurring bills for 2026-12, 2027-01, 2027-02, 2027-03

  Scenario: A deleted month is not made again
    Given the owner defined the recurring RENT "rent" of "Flat A" of 150000 from 2026-11
    And the owner deleted the recurring bill of 2026-11
    When the recurring bills are made
    Then "Flat A" has recurring bills for 2026-12

  Scenario: A new amount from a month on
    Given the owner defined the recurring COMMON_COST "common cost" of "Flat A" of 20000 from 2026-12
    When the owner sets the amount of "common cost" to 22000 from 2027-02
    And today is 2027-03-01 08:00
    And the recurring bills are made
    Then the recurring bill of 2026-12 is a PARSED COMMON_COST bill of 20000 used from 2026-12-01 to 2026-12-31
    And the recurring bill of 2027-01 is a PARSED COMMON_COST bill of 20000 used from 2027-01-01 to 2027-01-31
    And the recurring bill of 2027-02 is a PARSED COMMON_COST bill of 22000 used from 2027-02-01 to 2027-02-28
    And the recurring bill of 2027-03 is a PARSED COMMON_COST bill of 22000 used from 2027-03-01 to 2027-03-31

  Scenario: Ended with a month, its later bills go, unless a statement holds one
    Given the owner defined the recurring RENT "rent" of "Flat A" of 150000 from 2026-10
    And the owner drafted the statement of "Flat A" for 2026-12 with the recurring bill of 2026-12
    When the owner ends "rent" with 2026-10
    Then "Flat A" has recurring bills for 2026-10, 2026-12
    And 1 bill was removed

  Scenario: A yearly charge of the owner's own makes one bill a year, covering the year
    When the owner defines the personal yearly recurring INSURANCE "home insurance" of 60000 from 2026-02
    Then the recurring "home insurance" has bills for 2026-02
    And its bill of 2026-02 is used from 2026-02-01 to 2027-01-31
    And the bills of "home insurance" are kept personal

  Scenario: A yearly charge's next bill is made in its month
    Given the owner defined the personal yearly recurring INSURANCE "home insurance" of 60000 from 2026-02
    And today is 2027-02-01 00:30
    When the recurring bills are made
    Then the recurring "home insurance" has bills for 2026-02, 2027-02

  Scenario: A quarterly charge of a property makes a bill every three months, covering them
    When the owner defines the quarterly recurring COMMON_COST "common cost" of "Flat A" of 30000 from 2026-06
    Then the recurring "common cost" has bills for 2026-06, 2026-09, 2026-12
    And its bill of 2026-09 is used from 2026-09-01 to 2026-11-30
