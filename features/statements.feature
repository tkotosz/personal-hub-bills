Feature: Statements
  A statement is what was charged on to a tenant for one month: its bills, one-off lines and the
  message. Which bills go in is not the service's business (a skill proposes, the owner approves);
  the service records it and does all the arithmetic.

  Rules:
  - A bill is in at most one statement: one in another statement is refused, with its month.
  - A property has one statement a month; another only after voiding it.
  - Each bill charges its amount to pay, or its total (an account shared between properties).
  - Only PARSED bills of the statement's property go in.
  - A draft can change and be deleted; marking it sent fixes it, with the total the owner approved
    (refused when it differs from the computed one).
  - A sent statement is paid, or voided (a mistake found later): voided, it stays recorded and its
    bills are free again.

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
      | Flat B | 6720     | Sampletown | Example utca | 12     | 3/1        |
    And "Flat A" has these bills:
      | name      | type        | period                  | total | to pay |
      | water oct | WATER       | 2026-10-01 - 2026-10-31 | 3175  | 3175   |
      | power oct | ELECTRICITY | 2026-10-09 - 2026-11-08 | 12000 | 11000  |
      | water nov | WATER       | 2026-11-01 - 2026-11-30 | 2500  | 0      |
    And "Flat B" has these bills:
      | name      | type  | period                  | total | to pay |
      | water b   | WATER | 2026-10-01 - 2026-10-31 | 4000  | 4000   |

  Scenario: The service adds up what is charged
    When the owner drafts the statement of "Flat A" for 2026-11 with "water oct", "power oct" and the line "Repair, half" of 5000
    Then the statement is a DRAFT with the total 19175
    And its WATER subtotal is 3175 and its ELECTRICITY subtotal is 11000

  Scenario: A bill can charge its total instead of its amount to pay
    When the owner drafts the statement of "Flat A" for 2026-12 with "water nov" charging its total
    Then the statement is a DRAFT with the total 2500

  Scenario: A bill is in one statement only
    Given the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    When the owner drafts the statement of "Flat A" for 2026-12 with "water oct"
    Then it is refused with BILL_IN_STATEMENT, saying "2026-11"

  Scenario: One statement a month
    Given the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    When the owner drafts the statement of "Flat A" for 2026-11 with "power oct"
    Then it is refused with MONTH_TAKEN

  Scenario: Another property's bill does not go in
    When the owner drafts the statement of "Flat A" for 2026-11 with "water b"
    Then it is refused with OTHER_PROPERTY

  Scenario: An unreadable bill does not go in
    Given the electricity bill "odd.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | period               | unknown                               |
    When the owner drafts the statement of "Flat A" for 2026-11 with "odd.pdf"
    Then it is refused with BILL_NOT_PARSED

  Scenario: A draft changes, and is deleted
    Given the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    When the owner changes the draft to "water oct", "power oct"
    Then the statement is a DRAFT with the total 14175
    When the owner deletes the draft
    Then "Flat A" has no statement for 2026-11
    And "water oct" is in no statement

  Scenario: Marking it sent checks the total the owner approved
    Given the owner drafted the statement of "Flat A" for 2026-11 with "water oct", "power oct"
    When the owner marks the statement sent with the total 14000
    Then it is refused with TOTAL_CHANGED
    When the owner marks the statement sent with the total 14175 and the message "November: 14 175 Ft"
    Then the statement is SENT with the total 14175
    And its message is "November: 14 175 Ft"

  Scenario: A sent statement is fixed
    Given the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    And the owner marked the statement sent with the total 3175
    When the owner changes the draft to "water oct", "power oct"
    Then it is refused with NOT_DRAFT

  Scenario: Paid
    Given the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    And the owner marked the statement sent with the total 3175
    When the owner marks the statement paid
    Then the statement is PAID with the total 3175

  Scenario: Voided, its bills are free and its month takes a new statement
    Given the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    And the owner marked the statement sent with the total 3175
    When the owner voids the statement
    Then the statement is VOID with the total 3175
    And "water oct" is in no statement
    When the owner drafts the statement of "Flat A" for 2026-11 with "water oct", "power oct"
    Then the statement is a DRAFT with the total 14175

  Scenario: Bills in no statement yet
    Given the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    When the owner lists the bills of "Flat A" in no statement
    Then the bills listed are "water nov", "power oct"
