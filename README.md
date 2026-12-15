# bills

A [personal-hub](https://github.com/tkotosz/personal-hub) service built with the
[Turnout](https://turnout.readthedocs.io/) framework: the owner's bills, per property or their
own. Each bill's PDF is kept in the platform's files service (so in Drive), read once into a record
(provider, usage period, amounts) and filed under the property it belongs to, or kept as the
owner's own (**personal**: phone, internet, premiums, subscriptions); fixed charges (common cost,
rent, a mortgage installment, a premium) are bills too, made on schedule. On top of the bills,
monthly **statements** record what was charged on to a tenant, and whether it was sent and paid;
**costs** add the bills up per month, type, property or provider.
Headless: used through Claude (`mcp-tools/admin.graphql`); screens come later in the admin app.

- **Properties** with their address, and the place-of-use identifiers learned from their bills.
- **Import:** a file put into `bills/import/` in files is imported when files announces it
  (`files.file.created` / `.moved`), every hour, or on `importBills`: its text read
  (`pdftotext`), the parser that knows the bill found (`src/Domain/Parsing/`), its property
  matched only by what identifies the place of use (a place-of-use identifier known for one
  property, else the place-of-use address compared loosely; never the billing address or an
  account number), its file moved to `bills/<property id>/` (or `bills/unknown/`); a bill with no
  place of use at all is the owner's own when a customer, contract or payer number on it was
  learned from their own bills (`bills/personal/`). Every file
  gets a record: `PARSED`, `UNREADABLE` (with the reason) or `UNASSIGNED`; the owner is notified of
  the last two. A document whose content is known already is a duplicate and is removed.
- **Bills** can be assigned to a property (it learns their identifiers), corrected by hand (a
  later reading keeps the corrected fields), read again, entered by hand (no PDF), deleted.
  An identifier learned by mistake (known for two properties, so no longer used) is forgotten on
  the wrong property (`forgetIdentifier`).
  Bills passed on before the hub kept statements are marked handled outside it
  (`markBillsHandledOutside`): no statement takes them, and they no longer wait to be passed on.
- **Personal bills:** a bill kept as the owner's own (assigned with `personal: true`, or entered by
  hand without a property) teaches their side its customer, contract and payer numbers
  (`personalIdentifiers`, `forgetPersonalIdentifier`); it is never in a statement.
- **Recurring bills**, of a property or the owner's own, monthly, quarterly or yearly (the first
  month sets the months they fall in), make their bill from the first of the month, covering 1, 3
  or 12 months; missed months are caught up, a month is made once, a new amount applies from a
  month on.
- **Costs:** `costs` adds up the PARSED bills whose usage period starts in a span of months, per
  month, type, property (the owner's own as one group) or provider, per currency (never
  converted), and counts the bills still waiting for their place; `recurringCosts` lists the fixed
  charges running in a month and what they come to per month.
- **Statements:** a bill is in at most one, a property has one a month (both enforced by the
  database); the service adds up what is charged (each bill's amount to pay, or its total);
  marking one sent checks the total the owner approved and shares a ZIP of its documents
  (`bills/statements/<property id>/<month>.zip`, a share link for 30 days); a sent one is paid or
  voided.
- **Search documents** for every bill and statement (`bills.searchDocument.*`), resent on
  `search.reindex.requested`.
- The platform's contract as the starter it was made from has it
  (personal-hub-turnout-starter): admin GraphQL subgraph, CloudEvents through an outbox
  (`bills.bill.*`, `bills.statement.*`, `bills.notification.requested`, …), `/health`, `/metrics`
  (`bills_outbox_pending`, `bills_bills{state}`, `bills_statements{status}`), JSON logs, traces,
  migrations in `-migrate`.

## Running it

personal-hub runs beside it (`../personal-hub`, `make up` there):

```sh
make up        # .env.docker with its database and broker user (bin/add-service), build, start, compose the schemas
make test      # Behat and PHPUnit in a container (the contract tests on the service's own database)
make lint      # PHPStan (level max, the layers) and PHPCS
make down
```

In personal-hub, `make contract-verify` checks it with the other services.

## A new provider

A provider whose bills no parser knows yet: its bills are imported as `UNASSIGNED` ("No parser
knows this bill") and can be assigned and filled in by hand. To read them, add a parser in
`src/Domain/Parsing/` (what it recognizes, the numbers and their kinds, the fields), list it in
`Parsers`, add its made-up bill to `tests/Support/MadeUpBills.php` and a case to
`ParsersTest`; then `reparseBills` reads the waiting bills again.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/`, `src/Application/<UseCase>/`,
`src/Infrastructure/` (PostgreSQL, files and shares over HTTP, pdftotext, in memory), and the ways
in: `src/Presentation/Http/`, `src/Presentation/Cli/` (`db:migrate`, `worker:run`) and
`src/Presentation/Events/`. The five kinds of tests: `features/` (Behat, the business rules),
`tests/Unit/`, `tests/Ports/`, `tests/Contract/` (in memory and PostgreSQL), `tests/EndToEnd/`.
Tests use made-up bills only.
