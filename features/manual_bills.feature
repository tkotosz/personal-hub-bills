Feature: Manual bills
  A bill that has no PDF (a share of a shared cost written on a note) is entered by hand: its
  property, type, usage period and amount, an optional label and an optional photo.

  Rules:
  - It is PARSED from the start; its amount is its total and its amount to pay.
  - Its photo moves to its property's folder; a photo waiting in the drop folder is refused (it
    would be imported as a bill).

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |

  Scenario: A manual bill with its photo
    Given the owner put the photo "note.jpg" into "bills/photos"
    When the owner adds a HEATING bill of "Flat A" for 2026-10-01 - 2026-10-31 of 8000 labelled "heating share" with the photo "note.jpg"
    Then "heating share" is a PARSED HEATING bill of "Flat A"
    And "heating share" was used from 2026-10-01 to 2026-10-31, totals 8000 and is 8000 to pay
    And its document is in the folder of "Flat A"

  Scenario: A photo in the drop folder is not a manual bill's
    Given the owner put the photo "note.jpg" into "bills/import"
    When the owner adds a HEATING bill of "Flat A" for 2026-10-01 - 2026-10-31 of 8000 labelled "heating share" with the photo "note.jpg"
    Then it is refused with DOCUMENT_IN_IMPORT

  Scenario: A usage period ends on or after its first day
    When the owner adds a HEATING bill of "Flat A" for 2026-10-31 - 2026-10-01 of 8000 labelled "heating share" without a photo
    Then it is refused with INVALID_PERIOD
