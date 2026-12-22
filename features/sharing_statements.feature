Feature: Sharing a statement's documents
  The owner sends the tenant a link to the statement's bills: a ZIP of their documents in files
  (bills/statements/<property>/<month>.zip) and a share link to it for 30 days.

  Rules:
  - Marking a statement sent shares its documents, unless the owner marks it sent without sharing;
    sharing can be asked (again) at any time.
  - The shares service being down leaves the statement sent without a link, saying why.
  - Bills without a document (manual, recurring) have nothing to put in the ZIP.

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    And the water bill "water.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | total                | 3175                                  |
    And the electricity bill "power.pdf" arrived with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | total                | 12000                                 |
    And the owner drafted the statement of "Flat A" for 2026-11 with "water.pdf", "power.pdf"

  Scenario: Sent, its documents are shared
    When the owner marks the statement sent with the total 15175
    Then the statement has a share link for 30 days
    And the statement's ZIP holds "power.pdf", "water.pdf"

  Scenario: Sent without sharing, the link is made when asked for
    When the owner marks the statement sent with the total 15175, without sharing it
    Then the statement is SENT with the total 15175
    And the statement was not shared
    When the owner shares the statement again
    Then the statement has a share link for 30 days

  Scenario: Shares being down does not stop the sending
    Given the shares service is down
    When the owner marks the statement sent with the total 15175
    Then the statement is SENT with the total 15175
    And the statement has no share link, because "shares is down"
    When the shares service is back
    And the owner shares the statement again
    Then the statement has a share link for 30 days

  Scenario: Nothing to share
    Given "Flat A" has these bills:
      | name      | type | period                  | total | to pay |
      | rent dec  | RENT | 2026-12-01 - 2026-12-31 | 90000 | 90000  |
    And the owner drafted the statement of "Flat A" for 2026-12 with "rent dec"
    When the owner shares the statement again
    Then it is refused with NOTHING_TO_SHARE
