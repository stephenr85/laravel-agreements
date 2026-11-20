# rushing/laravel-agreements

Versioned agreements and an append-only ledger of who agreed to what, for any Laravel app.

```php
use Rushing\Agreements\Ledger;

$ledger = app(Ledger::class);

// Freeze the text a person is shown. Identical content returns the same version.
$version = $ledger->freeze($terms, label: '2026-11', effectiveAt: now(), material: true);

// Record the act. A Withdrawal is an entry with grants: false that names the grant it revokes.
$entry = $ledger->append($version, $user, act: 'accept', grants: true, method: 'form');

// Ask whether the party holds a current Assent.
$ledger->current('terms', $user); // true
```

`$terms` is anything implementing `Rushing\Agreements\Contracts\Agreement`. A party is an Eloquent model
or a counterparty's verified contact as a string. Entries also carry the principal acted for, the
subject, the behavior, request context (`source`, `channel`, `context`) and an optional expiry.

The package ships no migration: stand up the two tables in the shape `tests/TestCase.php` defines.
Kinds, keys, acts and methods are bare strings; their vocabulary belongs to the app or a seam package.
