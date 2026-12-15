Feature: The owner's own bills
  Bills that belong to no property: a phone or internet bill, a premium, a subscription. They are
  the owner's own (personal), filed under bills/personal/, and never charged on to a tenant.

  Rules:
  - A bill is placed on a property, or kept personal, or neither (UNASSIGNED).
  - Kept personal by hand, a bill teaches the owner's side its customer, contract and payer
    numbers; a later bill with no place of use (no place-of-use number, no place-of-use address)
    that carries one of them is kept personal by itself.
  - A bill for a place is never kept personal by the account numbers it shares with personal bills.
  - A number learned by mistake can be forgotten; the bills stay where they are.
  - A personal bill is never in a statement; a bill in a statement is not made personal.

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |

  Scenario: A bill with no place of use waits for its place, and is kept personal by hand
    Given the electricity bill "line-nov.pdf" arrived with:
      | customer | C-500 |
    And "line-nov.pdf" is UNASSIGNED
    When the owner keeps "line-nov.pdf" as personal
    Then "line-nov.pdf" is a PARSED ELECTRICITY bill kept personal
    And its document is in the folder of personal bills
    And the owner's own bills know the number "C-500"

  Scenario: A later bill from the same account is kept personal by itself
    Given the electricity bill "line-nov.pdf" arrived with:
      | customer | C-500   |
      | number   | MU-0001 |
    And the owner kept "line-nov.pdf" as personal
    When the electricity bill "line-dec.pdf" arrives with:
      | customer | C-500   |
      | number   | MU-0002 |
    Then "line-dec.pdf" is a PARSED ELECTRICITY bill kept personal
    And its document is in the folder of personal bills

  Scenario: A bill for a place is not kept personal by the account it shares
    Given the electricity bill "line-nov.pdf" arrived with:
      | customer | C-500   |
      | number   | MU-0001 |
    And the owner kept "line-nov.pdf" as personal
    When the electricity bill "power-nov.pdf" arrives with:
      | customer             | C-500                          |
      | place of use address | 9000 Othertown, Nowhere utca 1 |
      | number               | MU-0002                        |
    Then "power-nov.pdf" is UNASSIGNED

  Scenario: A number learned by mistake is forgotten, spaces and case ignored
    Given the electricity bill "line-nov.pdf" arrived with:
      | customer | C-500 |
    And the owner kept "line-nov.pdf" as personal
    When the owner forgets the personal number "c- 500"
    Then the owner's own bills do not know the number "C-500"
    And "line-nov.pdf" is a PARSED ELECTRICITY bill kept personal

  Scenario: A number never learned cannot be forgotten
    When the owner forgets the personal number "C-999"
    Then it is refused with NOT_FOUND

  Scenario: A bill with a place of use moved to the owner's own teaches no numbers
    Given the electricity bill "power-nov.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example u. 12. 2. em. 5. |
      | customer             | C-77                                      |
    And "power-nov.pdf" is a PARSED ELECTRICITY bill of "Flat A"
    When the owner keeps "power-nov.pdf" as personal
    Then "power-nov.pdf" is a PARSED ELECTRICITY bill kept personal
    And its document is in the folder of personal bills
    And the owner's own bills do not know the number "C-77"

  Scenario: A personal bill does not wait to be passed on to a tenant
    Given "Flat A" has these bills:
      | name      | type  | period                  | total | to pay |
      | water oct | WATER | 2026-10-01 - 2026-10-31 | 3000  | 3000   |
    And the owner added a personal PHONE bill for 2026-10-01 - 2026-10-31 of 5000 labeled "phone oct"
    When the owner lists the bills in no statement
    Then the bills listed are "water oct"

  Scenario: A premium paid by transfer is entered by hand as the owner's own
    When the owner adds a personal INSURANCE bill for 2026-11-05 - 2027-11-04 of 36000 labeled "car insurance"
    Then "car insurance" is a PARSED INSURANCE bill kept personal

  Scenario: A personal bill is never in a statement
    Given the owner added a personal PHONE bill for 2026-11-01 - 2026-11-30 of 5000 labeled "phone nov"
    When the owner drafts the statement of "Flat A" for 2026-12 with "phone nov"
    Then it is refused with OTHER_PROPERTY

  Scenario: A bill in a statement is not made personal
    Given "Flat A" has these bills:
      | name      | type  | period                  | total | to pay |
      | water oct | WATER | 2026-10-01 - 2026-10-31 | 3000  | 3000   |
    And the owner drafted the statement of "Flat A" for 2026-12 with "water oct"
    When the owner keeps "water oct" as personal
    Then it is refused with BILL_IN_STATEMENT, saying "never charged on"
