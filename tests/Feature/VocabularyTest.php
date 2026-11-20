<?php

use Rushing\Agreements\Ledger;
use Rushing\Agreements\Models\AgreementVersion;
use Rushing\Agreements\Models\LedgerEntry;
use Rushing\Agreements\Tests\Fixtures\TextAgreement;

it('stores kind, act and method as bare strings it never validates', function (): void {
    $ledger = app(Ledger::class);

    // The mechanism has no vocabulary: the known kinds, acts and methods are the seam's opinion.
    $version = $ledger->freeze(new TextAgreement('a.key.nobody.declared', 'Words.', 'a-kind-nobody-registered'), 'v1', now(), false);
    $entry = $ledger->append($version, 'grace@example.com', act: 'an act nobody named', grants: true, method: 'carrier-pigeon');

    expect(AgreementVersion::query()->findOrFail($version->id)->kind)->toBe('a-kind-nobody-registered')
        ->and(LedgerEntry::query()->findOrFail($entry->id)->act)->toBe('an act nobody named')
        ->and(LedgerEntry::query()->findOrFail($entry->id)->method)->toBe('carrier-pigeon');
});
