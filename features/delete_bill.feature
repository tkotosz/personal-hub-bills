Feature: Deleting a bill
  A bill entered or imported by mistake is deleted, with its document (files keeps it restorable).

  Rules:
  - A bill in an active statement cannot be deleted.

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |

  Scenario: A bill and its document are deleted
    Given the water bill "water.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
    When the owner deletes "water.pdf"
    Then there are 0 bills
    And the document of "water.pdf" is deleted
    And "water.pdf" is no longer found by search

  Scenario: A bill in a statement is not deleted
    Given "Flat A" has these bills:
      | name      | type  | period                  | total | to pay |
      | water oct | WATER | 2026-10-01 - 2026-10-31 | 3175  | 3175   |
    And the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    When the owner deletes "water oct"
    Then it is refused with BILL_IN_STATEMENT
