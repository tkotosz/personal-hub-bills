Feature: Reading bills again
  Bills can be read again with the current parsers: one bill, or every bill that is not parsed.

  Rules:
  - An unassigned bill is matched again too: a property added since finds its bills.
  - Fields corrected by hand are kept (correct_bill.feature).
  - A bill without a document has nothing to read.

  Scenario: A property added later finds its unassigned bills
    Given the water bill "water.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
    And these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    When the owner has the bills that are not parsed read again
    Then "water.pdf" is a PARSED WATER bill of "Flat A"
    And its document is in the folder of "Flat A"

  Scenario: A manual bill has no document to read
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    And "Flat A" has these bills:
      | name      | type  | period                  | total | to pay |
      | water oct | WATER | 2026-10-01 - 2026-10-31 | 3175  | 3175   |
    When the owner has "water oct" read again
    Then it is refused with NO_DOCUMENT
