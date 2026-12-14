Feature: Importing bills from the drop folder
  A bill's PDF is put into the drop folder (bills/import/ in files); the service imports it: it
  reads the text, finds the parser that knows the bill, and files the bill under its property.

  Rules:
  - A property is found only by what identifies the place of use: first a place-of-use
    identifier (place-of-use ID, meter or POD number) known for exactly one property, then the
    place-of-use address, compared loosely with the properties' addresses.
  - Never by the billing address, never by an account, customer or payer number.
  - A bill matched by its address teaches its property the bill's place-of-use identifiers.
  - An identifier known for two properties is ambiguous and no longer used.
  - A place-of-use address printed without floor and door fits every flat of the house: it matches
    only when one property is there.
  - No property: the bill is UNASSIGNED, its file goes to bills/unknown/, the owner is notified.
  - Its property known: the bill is PARSED, or UNREADABLE with the reason (the owner is notified).
  - A document whose content is a bill already is a duplicate: removed from the drop folder. So is
    a bill whose provider and number are known: the same bill as another file (the provider's
    email and its website give different files).
  - Every file gets a record.

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
      | Flat B | 6720     | Sampletown | Example utca | 12     | 3/1        |

  Scenario: A bill matched by its place-of-use address is read and filed under its property
    When the electricity bill "power-nov.pdf" arrives with:
      | place of use address | 6720 Sampletown, Example u. 12. 2. em. 5. |
      | place of use id      | HU-E-1001                                 |
      | customer             | C-77                                      |
      | period               | 2026-10-09 - 2026-11-08                   |
      | total                | 12000                                     |
      | to pay               | 11000                                     |
      | balance              | -1000                                     |
    Then "power-nov.pdf" is a PARSED ELECTRICITY bill of "Flat A"
    And "power-nov.pdf" was used from 2026-10-09 to 2026-11-08, totals 12000 and is 11000 to pay
    And its document is in the folder of "Flat A"
    And "Flat A" knows the identifier "HU-E-1001"
    And "Flat A" does not know the identifier "C-77"

  Scenario: A place-of-use address on two lines, the floor written with a leading zero
    When the gas bill "gas.pdf" arrives with:
      | place of use address | 6720 Sampletown            |
      | place of use street  | Example utca 12. 03 em. 01 |
    Then "gas.pdf" is a PARSED GAS bill of "Flat B"

  Scenario: An address without floor and door fits both flats of the house
    When the electricity bill "power.pdf" arrives with:
      | place of use address | 6720 Sampletown, Example utca 12 |
    Then "power.pdf" is UNASSIGNED

  Scenario: A later bill follows by its learned identifier, whatever address it is billed to
    Given the electricity bill "power-oct.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | place of use id      | HU-E-1001                             |
    When the electricity bill "power-nov.pdf" arrives with:
      | place of use id | HU-E-1001                                 |
      | billed to       | 6720 Sampletown, Example utca 12. 3/1     |
      | number          | MU-0002                                   |
    Then "power-nov.pdf" is a PARSED ELECTRICITY bill of "Flat A"

  Scenario: The billing address never decides the property
    When the water bill "water.pdf" arrives with:
      | place of use id | VIZ-0042                              |
      | billed to       | 6720 Sampletown, Example utca 12. 3/1 |
    Then "water.pdf" is UNASSIGNED
    And its document is in the folder of unknown bills
    And the owner is notified that "water.pdf" needs its property

  Scenario: A shared customer number does not match
    Given the gas bill "gas-a.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | customer             | GAS-CUSTOMER-1                        |
    When the gas bill "gas-b.pdf" arrives with:
      | customer | GAS-CUSTOMER-1 |
      | number   | MU-0002        |
    Then "gas-b.pdf" is UNASSIGNED

  Scenario: An identifier found on two properties is no longer used
    Given the water bill "water-a.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | place of use id      | SHARED-1                              |
    And the water bill "water-b.pdf" arrived with:
      | place of use id | SHARED-1 |
      | number          | MU-0002  |
    And the owner assigned "water-b.pdf" to "Flat B"
    When the water bill "water-c.pdf" arrives with:
      | place of use id | SHARED-1 |
      | number          | MU-0003  |
    Then "water-c.pdf" is UNASSIGNED
    And the identifier "SHARED-1" of "Flat A" is ambiguous

  Scenario: A known identifier comes before the address
    Given the water bill "water-a.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | place of use id      | VIZ-7001                              |
    When the water bill "water-b.pdf" arrives with:
      | place of use address | 6720 Sampletown, Example utca 12. 3/1 |
      | place of use id      | VIZ-7001                              |
      | number               | MU-0002                               |
    Then "water-b.pdf" is a PARSED WATER bill of "Flat A"

  Scenario: An archived property gets no new bills by matching
    Given the owner archived "Flat A"
    When the electricity bill "power.pdf" arrives with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
    Then "power.pdf" is UNASSIGNED

  Scenario: A bill no parser knows is recorded, not left in the folder
    When the unknown provider bill "phone.pdf" arrives with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
    Then "phone.pdf" is UNASSIGNED because "No parser knows this bill"
    And its document is in the folder of unknown bills

  Scenario: A scanned bill without text is recorded as unassigned
    When a scanned bill "scan.pdf" arrives
    Then "scan.pdf" is UNASSIGNED because "No text in it (a scanned image?)"

  Scenario: A bill whose fields cannot be read is unreadable, with the reason
    When the electricity bill "odd.pdf" arrives with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | period               | unknown                               |
    Then "odd.pdf" is UNREADABLE because "Missing: period"
    And its document is in the folder of "Flat A"
    And the owner is notified that "odd.pdf" could not be read

  Scenario: The same document twice is one bill
    Given the water bill "water.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
    When the same document arrives again as "water (copy).pdf"
    Then there is 1 bill
    And the drop folder is empty

  Scenario: The same bill as another file is one bill
    Given the electricity bill "power.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | number               | MU-7001                               |
    When the electricity bill "power (website).pdf" arrives with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | number               | MU-7001                               |
      | billed to            | 6720 Sampletown, Example utca 12. 2/5 |
    Then there is 1 bill
    And the drop folder is empty

  Scenario: A run that stopped before moving the file finishes the move
    Given the water bill "water.pdf" was recorded but its file stayed in the drop folder
    When the drop folder is imported
    Then there is 1 bill
    And the drop folder is empty

  Scenario: Every reading of each provider
    When the gas bill "gas.pdf" arrives with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | kind                 | settlement                            |
      | period               | 2026-07-01 - 2026-09-30               |
      | total                | 30000                                 |
    And the heating bill "heat.pdf" arrives with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | period               | 2026-10-01 - 2026-10-31               |
      | total                | 25000                                 |
    And the water (old layout) bill "water.pdf" arrives with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | period               | 2026-10-01 - 2026-10-31               |
      | total                | 3175                                  |
    Then "gas.pdf" is a PARSED GAS bill of "Flat A"
    And "gas.pdf" is a SETTLEMENT
    And "heat.pdf" is a PARSED HEATING bill of "Flat A"
    And "water.pdf" is a PARSED WATER bill of "Flat A"
    And "water.pdf" was used from 2026-10-01 to 2026-10-31, totals 3175 and is 3175 to pay
