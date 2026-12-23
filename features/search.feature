Feature: Search documents
  Every bill and statement is a search document for the platform's search service: a bill by its
  provider, type and usage period, its property and amount; a statement by its property and month.
  Search can ask for all of them again.

  Background:
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |

  Scenario: A bill's search document
    When the electricity bill "power.pdf" arrives with:
      | place of use address | 6720 Sampletown, Example utca 12. 2/5 |
      | period               | 2026-10-09 - 2026-11-08               |
      | to pay               | 11000                                 |
    Then the search document of "power.pdf" is titled "MVM Next electricity 2026-10-09 – 2026-11-08"
    And the search document of "power.pdf" names "Flat A"
    And the search document of "power.pdf" links to its bill
    And the search document of "power.pdf" can be found by meaning

  Scenario: Search asks for every document again
    Given "Flat A" has these bills:
      | name      | type  | period                  | total | to pay |
      | water oct | WATER | 2026-10-01 - 2026-10-31 | 3175  | 3175   |
      | water nov | WATER | 2026-11-01 - 2026-11-30 | 3175  | 3175   |
    And the owner drafted the statement of "Flat A" for 2026-11 with "water oct"
    When search asks every service to send its documents again
    Then 3 documents are sent again, then the reindex is completed
