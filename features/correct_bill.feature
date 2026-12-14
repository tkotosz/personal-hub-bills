Feature: Correcting a bill by hand
  The owner (or Claude) can correct any field of a bill; a corrected field is marked so, and
  reading the bill again does not overwrite it.

  Rules:
  - An UNREADABLE bill becomes PARSED once it has a type, a usage period and an amount.
  - A bill in a statement that was sent cannot change: what was charged stays as it was.

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |

  Scenario: An unreadable bill is filled in by hand
    Given the electricity bill "odd.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | period               | unknown                               |
    When the owner corrects "odd.pdf" with:
      | periodFrom | 2026-10-09 |
      | periodTo   | 2026-11-08 |
    Then "odd.pdf" is a PARSED ELECTRICITY bill of "Flat A"
    And "odd.pdf" has its period corrected by hand

  Scenario: A corrected field survives reading the bill again
    Given the electricity bill "power.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | total                | 12000                                 |
      | to pay               | 11000                                 |
    And the owner corrected "power.pdf" with:
      | amountToPay | 10500 |
    When the owner has "power.pdf" read again
    Then "power.pdf" was used from 2026-10-09 to 2026-11-08, totals 12000 and is 10500 to pay

  Scenario: A bill charged in a sent statement does not change
    Given "Flat A" has these bills:
      | name      | type  | period                  | total | to pay |
      | water oct | WATER | 2026-10-01 - 2026-10-31 | 3175  | 3175   |
    And the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    And the owner marked the statement sent with the total 3175
    When the owner corrects "water oct" with:
      | total | 3000 |
    Then it is refused with BILL_IN_SENT_STATEMENT
