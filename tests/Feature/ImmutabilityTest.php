<?php

use Rushing\Agreements\Ledger;
use Rushing\Agreements\Models\AgreementVersion;
use Rushing\Agreements\Models\LedgerEntry;
use Rushing\Agreements\Tests\Fixtures\TextAgreement;

beforeEach(function (): void {
    $this->ledger = app(Ledger::class);
    $this->version = $this->ledger->freeze(new TextAgreement('terms', 'Words.'), 'v1', now(), true);
    $this->entry = $this->ledger->append($this->version, 'grace@example.com', act: 'accept', grants: true, method: 'form');
});

it('throws when a version is updated through its model', function (): void {
    $this->version->update(['label' => 'changed']);
})->throws(LogicException::class, 'immutable');

it('throws when a version is saved with a change', function (): void {
    $this->version->content = 'Other words.';
    $this->version->save();
})->throws(LogicException::class, 'immutable');

it('throws when a version is deleted through its model', function (): void {
    $this->version->delete();
})->throws(LogicException::class, 'immutable');

it('throws when an entry is updated through its model', function (): void {
    $this->entry->update(['grants' => false]);
})->throws(LogicException::class, 'immutable');

it('throws when an entry is deleted through its model', function (): void {
    $this->entry->delete();
})->throws(LogicException::class, 'immutable');

it('leaves both rows as they were after a refused change', function (): void {
    try {
        $this->entry->update(['act' => 'changed']);
    } catch (LogicException) {
    }

    try {
        $this->version->delete();
    } catch (LogicException) {
    }

    expect(LedgerEntry::query()->findOrFail($this->entry->id)->act)->toBe('accept')
        ->and(AgreementVersion::query()->whereKey($this->version->id)->exists())->toBeTrue();
});
