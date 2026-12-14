Feature: Bills handled outside the hub
  The bills from before the hub kept statements were passed on (or settled, or deliberately not
  charged) in messages sent the old way. They are marked so, once, with a note.

  Rules:
  - A marked bill no longer waits to be passed on, and no statement takes it.
  - Marking is all or none; a bill already in a statement is not marked.
  - A bill marked by mistake is unmarked, and waits again.

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    And "Flat A" has these bills:
      | name      | type        | period                  | total | to pay |
      | water oct | WATER       | 2026-10-01 - 2026-10-31 | 3175  | 3175   |
      | power oct | ELECTRICITY | 2026-10-09 - 2026-11-08 | 12000 | 11000  |
      | water nov | WATER       | 2026-11-01 - 2026-11-30 | 2500  | 2500   |

  Scenario: Marked bills no longer wait, and no statement takes them
    When the owner marks "water oct", "power oct" as handled outside the hub: "passed on before the hub"
    And the owner lists the bills of "Flat A" in no statement
    Then the bills listed are "water nov"
    When the owner drafts the statement of "Flat A" for 2026-12 with "water oct"
    Then it is refused with HANDLED_OUTSIDE

  Scenario: A bill marked by mistake waits again
    Given the owner marked "water oct", "power oct" as handled outside the hub: "passed on before the hub"
    When the owner unmarks "power oct"
    And the owner lists the bills of "Flat A" in no statement
    Then the bills listed are "water nov", "power oct"

  Scenario: A bill passed on in the hub is not marked, nor are the others with it
    Given the owner drafted the statement of "Flat A" for 2026-12 with "water nov"
    When the owner marks "water oct", "water nov" as handled outside the hub: "passed on before the hub"
    Then it is refused with BILL_IN_STATEMENT
    And the owner lists the bills of "Flat A" in no statement
    And the bills listed are "power oct", "water oct"
