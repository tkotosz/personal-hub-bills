Feature: Properties
  The owner's properties: each has a name and an address, entered when it is created. Bills are
  filed under them; nothing in the code knows a particular property.

  Rules:
  - Two properties cannot have the same name (case ignored).
  - A rename moves no file: the folders are named by the property's id.
  - An archived property keeps its bills and gets no new bills by matching.

  Scenario: A property is created with its address
    When the owner adds the property "Flat A" at "Example utca" 12, "2/5" in 6720 Sampletown
    Then the property "Flat A" is at "6720 Sampletown, Example utca 12 2/5"

  Scenario: A name is one property's only
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    When the owner adds the property "flat a" at "Other utca" 1, "" in 6720 Sampletown
    Then it is refused with NAME_TAKEN

  Scenario: An address needs a street name, not only its kind
    When the owner adds the property "Flat A" at "utca" 12, "" in 6720 Sampletown
    Then it is refused with INVALID_ADDRESS

  Scenario: A rename sends the search documents of its bills again
    Given these properties:
      | name   | postcode | city       | street       | number | floor/door |
      | Flat A | 6720     | Sampletown | Example utca | 12     | 2/5        |
    And "Flat A" has these bills:
      | name      | type  | period                  | total | to pay |
      | water oct | WATER | 2026-10-01 - 2026-10-31 | 3175  | 3175   |
    When the owner renames "Flat A" to "Garden flat"
    Then the search document of "water oct" names "Garden flat"
