Feature: Assigning a bill to its property
  A bill no property was found for waits as UNASSIGNED until the owner picks its property once.

  Rules:
  - The property learns the bill's place-of-use identifiers: the later bills of that place
    follow by themselves.
  - The document moves to the property's folder and the bill is read.
  - A bill in an active statement of another property cannot move.
  - An identifier learned by mistake is known for both properties, so ambiguous and no longer used,
    until the wrong property forgets it.

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
      | Flat B | 6720     | Sampletown | Example utca | 12     | 3/1        |

  Scenario: An unassigned bill is assigned, read, and its place's later bills follow
    Given the water bill "water-oct.pdf" arrived with:
      | place of use id | VIZ-0042 |
      | total           | 3175     |
    When the owner assigns "water-oct.pdf" to "Flat B"
    Then "water-oct.pdf" is a PARSED WATER bill of "Flat B"
    And its document is in the folder of "Flat B"
    And "Flat B" knows the identifier "VIZ-0042"
    When the water bill "water-nov.pdf" arrives with:
      | place of use id | VIZ-0042 |
      | number          | MU-0002  |
    Then "water-nov.pdf" is a PARSED WATER bill of "Flat B"

  Scenario: A bill in a statement stays with its property
    Given "Flat A" has these bills:
      | name      | type  | period                  | total | to pay |
      | water oct | WATER | 2026-10-01 - 2026-10-31 | 3175  | 3175   |
    And the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    When the owner assigns "water oct" to "Flat B"
    Then it is refused with BILL_IN_STATEMENT

  Scenario: An identifier learned by mistake is forgotten, and the right property gets its bills
    Given the water bill "water-a.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | place of use id      | VIZ-9001                              |
    And the water bill "water-b.pdf" arrived with:
      | place of use id | VIZ-9001 |
      | number          | MU-0002  |
    And the owner assigned "water-b.pdf" to "Flat B"
    When the owner makes "Flat A" forget the identifier "viz-9001"
    Then "Flat A" does not know the identifier "VIZ-9001"
    When the water bill "water-c.pdf" arrives with:
      | place of use id | VIZ-9001 |
      | number          | MU-0003  |
    Then "water-c.pdf" is a PARSED WATER bill of "Flat B"

  Scenario: An identifier a property does not know cannot be forgotten
    When the owner makes "Flat A" forget the identifier "VIZ-0000"
    Then it is refused with NOT_FOUND
