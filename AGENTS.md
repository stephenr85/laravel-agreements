> You are in **rushing/laravel-agreements** — versioned agreements and an append-only ledger of who agreed to what (the mechanism half of agreements).

A party agrees to an exact text, and that act must stay provable after the text changes. This package
freezes a version of an Agreement's presented content, appends one immutable entry per act toward a
version, and answers whether a party holds a current Assent. It ships the contract, the two models and
the `Ledger`; the consuming app owns the migration.

## The one load-bearing rule: this tier holds no vocabulary

An Agreement's key and kind, an entry's act, behavior and method are **bare strings the mechanism never
validates**. The known kinds (contract, notice, consent, attestation), the declared agreements, the
requirements on behaviors, enforcement and authorization are opinions, and they belong one tier up in
`splicewire/laravel-beam-agreements` (ADR-0127: *the seam is opinionated; the mechanism is not*). The
package depends on nothing in the family, so it ships no policy either: authorization is the seam's.

## The vocabulary

- **Agreement**: anything implementing `Contracts\Agreement` (key, kind, title, presented content).
- **Agreement Version**: content frozen once, with a SHA-256 digest, a label, an effective date, a
  material flag and an optional publisher-written summary of what changed (`summary`, nullable text; agreements 09).
  Identified by key and digest: freezing identical content again returns the existing version unchanged, summary
  included. Not "policy" and not "acceptance": beam uses both words already.
- **Assent**: a granting entry. It is **current** when it is for the version in force (the latest whose
  effective date has arrived) or for an earlier version that no later material version replaced, no
  revoking entry names it, and it has not expired. Subject and principal match exactly.
- **Withdrawal**: a revoking entry. It names the granting entry it revokes.
- **Refusal**: a non-granting entry that revokes nothing (`refuses: true`), e.g. a counterparty declining a request. It
  is never current and never revokes anything; a non-granting entry with no target and no `refuses` is still refused.
- **Party**: an Eloquent model, or a counterparty's verified contact as a string.

## Immutability

Updating or deleting a version or an entry through its model throws, as a committed workflow transition
fact does. Expiry is read from the entry at decision time; no sweeper is needed.

## Migration ownership

The package ships **no DDL**, so it stays consumable by any Laravel app, tenant, shared or neither. The
table shape a host must stand up (`agreement_versions`, `agreement_entries`) is in
`tests/TestCase.php::defineDatabaseMigrations()`, which is the executable copy of it.

## Local dev

```bash
composer install
composer test   # pest
composer pint   # style
```
