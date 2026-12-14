Feature: Reading bills again
  Bills can be read again with the current parsers: one bill, or every bill that is not parsed.

  Rules:
  - An unassigned bill is matched again too: a property added since finds its bills.
  - Fields corrected by hand are kept (correct_bill.feature).
  - A bill without a document has nothing to read.
  - A bill charged in a sent statement is not read again: what was charged stays as it was.
  - A document deleted from files by hand leaves the bill unreadable, saying so.

  Scenario: A property added later finds its unassigned bills
    Given the water bill "water.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
    And these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    When the owner has the bills that are not parsed read again
    Then "water.pdf" is a PARSED WATER bill of "Flat A"
    And its document is in the folder of "Flat A"

  Scenario: A bill charged in a sent statement is not read again
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    And the water bill "water.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | total                | 3175                                  |
    And the owner drafted the statement of "Flat A" for 2026-11 with "water.pdf"
    And the owner marked the statement sent with the total 3175
    When the owner has "water.pdf" read again
    Then it is refused with BILL_IN_SENT_STATEMENT

  Scenario: A document gone from files leaves its bill unreadable
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    And the water bill "water.pdf" arrived with:
      | place of use id | VIZ-0042 |
    And the document of "water.pdf" was deleted from files by hand
    When the owner assigns "water.pdf" to "Flat A"
    Then "water.pdf" is UNREADABLE because "Its document is gone from files"

  Scenario: A manual bill has no document to read
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    And "Flat A" has these bills:
      | name      | type  | period                  | total | to pay |
      | water oct | WATER | 2026-10-01 - 2026-10-31 | 3175  | 3175   |
    When the owner has "water oct" read again
    Then it is refused with NO_DOCUMENT
