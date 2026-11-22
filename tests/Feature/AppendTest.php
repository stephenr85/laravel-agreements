<?php

use Rushing\Agreements\Ledger;
use Rushing\Agreements\Models\LedgerEntry;
use Rushing\Agreements\Tests\Fixtures\FixtureDocument;
use Rushing\Agreements\Tests\Fixtures\FixtureParty;
use Rushing\Agreements\Tests\Fixtures\TextAgreement;

beforeEach(function (): void {
    $this->ledger = app(Ledger::class);
    $this->version = $this->ledger->freeze(new TextAgreement('voice-use', 'You may use my voice.', 'consent'), 'v1', now()->subDay(), true);
});

it('records every field of an entry', function (): void {
    $party = FixtureParty::create(['name' => 'Ada']);
    $principal = FixtureParty::create(['name' => 'Acme team']);
    $subject = FixtureDocument::create(['key' => 'sample', 'kind' => 'x', 'title' => 'Sample', 'body' => '...']);
    $expires = now()->addMonth();

    $entry = $this->ledger->append(
        $this->version,
        $party,
        act: 'consent',
        grants: true,
        method: 'form',
        principal: $principal,
        subject: $subject,
        behavior: 'voice-samples.store',
        source: 'web',
        channel: 'upload-form',
        context: ['ip' => '203.0.113.7', 'user_agent' => 'Test'],
        expiresAt: $expires,
    );

    $stored = LedgerEntry::query()->findOrFail($entry->id);

    expect($stored->agreement_version_id)->toBe($this->version->id)
        ->and($stored->version->is($this->version))->toBeTrue()
        ->and($stored->agreement_key)->toBe('voice-use')
        ->and($stored->act)->toBe('consent')
        ->and($stored->grants)->toBeTrue()
        ->and($stored->revokes_entry_id)->toBeNull()
        ->and($stored->party->is($party))->toBeTrue()
        ->and($stored->party_id)->toBe((string) $party->id)
        ->and($stored->counterparty_contact)->toBeNull()
        ->and($stored->principal->is($principal))->toBeTrue()
        ->and($stored->subject->is($subject))->toBeTrue()
        ->and($stored->behavior)->toBe('voice-samples.store')
        ->and($stored->method)->toBe('form')
        ->and($stored->source)->toBe('web')
        ->and($stored->channel)->toBe('upload-form')
        ->and($stored->context)->toBe(['ip' => '203.0.113.7', 'user_agent' => 'Test'])
        ->and($stored->expires_at->toDateTimeString())->toBe($expires->toDateTimeString())
        ->and($stored->recorded_at)->not->toBeNull();
});

it('records a counterparty by verified contact with no account', function (): void {
    $entry = $this->ledger->append($this->version, 'grace@example.com', act: 'consent', grants: true, method: 'signed-link');

    expect($entry->counterparty_contact)->toBe('grace@example.com')
        ->and($entry->party_type)->toBeNull()
        ->and($entry->party_id)->toBeNull()
        ->and($entry->expires_at)->toBeNull()
        ->and($entry->context)->toBeNull();
});

it('records a Withdrawal that names the entry it revokes', function (): void {
    $grant = $this->ledger->append($this->version, 'grace@example.com', act: 'consent', grants: true, method: 'form');
    $withdrawal = $this->ledger->append($this->version, 'grace@example.com', act: 'withdraw', grants: false, method: 'form', revokes: $grant);

    expect($withdrawal->grants)->toBeFalse()
        ->and($withdrawal->revokes->is($grant))->toBeTrue();
});

it('refuses a revoking entry that names nothing', function (): void {
    $this->ledger->append($this->version, 'grace@example.com', act: 'withdraw', grants: false, method: 'form');
})->throws(InvalidArgumentException::class, 'must name the entry it revokes');

it('refuses a granting entry that names an entry to revoke', function (): void {
    $grant = $this->ledger->append($this->version, 'grace@example.com', act: 'consent', grants: true, method: 'form');

    $this->ledger->append($this->version, 'grace@example.com', act: 'consent', grants: true, method: 'form', revokes: $grant);
})->throws(InvalidArgumentException::class);

it('refuses to revoke a revoking entry', function (): void {
    $grant = $this->ledger->append($this->version, 'grace@example.com', act: 'consent', grants: true, method: 'form');
    $withdrawal = $this->ledger->append($this->version, 'grace@example.com', act: 'withdraw', grants: false, method: 'form', revokes: $grant);

    $this->ledger->append($this->version, 'grace@example.com', act: 'withdraw', grants: false, method: 'form', revokes: $withdrawal);
})->throws(InvalidArgumentException::class);

it('refuses an unsaved revocation target and writes no row', function (): void {
    // review-r1 P2: an unsaved entry has no key, so the withdrawal would store a null target and the grant
    // it meant to revoke would stay current.
    $grant = $this->ledger->append($this->version, 'grace@example.com', act: 'consent', grants: true, method: 'form');
    $unsaved = new LedgerEntry(['agreement_key' => 'voice-use', 'grants' => true]);

    expect(fn () => $this->ledger->append($this->version, 'grace@example.com', act: 'withdraw', grants: false, method: 'form', revokes: $unsaved))
        ->toThrow(InvalidArgumentException::class);

    expect(LedgerEntry::query()->count())->toBe(1)
        ->and($this->ledger->current('voice-use', 'grace@example.com'))->toBeTrue()
        ->and($grant->exists)->toBeTrue();
});

it('judges a revocation target by its stored row, not the model passed in', function (): void {
    $grant = $this->ledger->append($this->version, 'grace@example.com', act: 'consent', grants: true, method: 'form');
    $withdrawal = $this->ledger->append($this->version, 'grace@example.com', act: 'withdraw', grants: false, method: 'form', revokes: $grant);

    // In memory the withdrawal now claims to grant; its stored row does not.
    $withdrawal->grants = true;

    expect(fn () => $this->ledger->append($this->version, 'grace@example.com', act: 'withdraw', grants: false, method: 'form', revokes: $withdrawal))
        ->toThrow(InvalidArgumentException::class);

    expect(LedgerEntry::query()->count())->toBe(2);
});

it('refuses to revoke an entry for another agreement', function (): void {
    $other = $this->ledger->freeze(new TextAgreement('terms', 'Other words.'), 'v1', now()->subDay(), true);
    $grant = $this->ledger->append($other, 'grace@example.com', act: 'accept', grants: true, method: 'form');

    $this->ledger->append($this->version, 'grace@example.com', act: 'withdraw', grants: false, method: 'form', revokes: $grant);
})->throws(InvalidArgumentException::class);

it('records a refusal (a decline) that neither grants nor revokes, and is never current', function (): void {
    $refusal = $this->ledger->append($this->version, 'grace@example.com', act: 'decline', grants: false, method: 'signed-link', refuses: true);

    expect($refusal->grants)->toBeFalse()
        ->and($refusal->revokes_entry_id)->toBeNull()
        ->and($this->ledger->current('voice-use', 'grace@example.com'))->toBeFalse();

    // A later grant is current, and the earlier refusal revoked nothing.
    $this->ledger->append($this->version, 'grace@example.com', act: 'consent', grants: true, method: 'signed-link');
    expect($this->ledger->current('voice-use', 'grace@example.com'))->toBeTrue();
});

it('does not let a refusal revoke a grant: an existing grant stays current', function (): void {
    $this->ledger->append($this->version, 'grace@example.com', act: 'consent', grants: true, method: 'signed-link');
    $this->ledger->append($this->version, 'grace@example.com', act: 'decline', grants: false, method: 'signed-link', refuses: true);

    expect($this->ledger->current('voice-use', 'grace@example.com'))->toBeTrue();
});

it('refuses a refusing entry that also grants or revokes', function (): void {
    $grant = $this->ledger->append($this->version, 'grace@example.com', act: 'consent', grants: true, method: 'form');

    expect(fn () => $this->ledger->append($this->version, 'grace@example.com', act: 'decline', grants: true, method: 'form', refuses: true))
        ->toThrow(InvalidArgumentException::class, 'A refusing entry neither grants nor revokes another entry.')
        ->and(fn () => $this->ledger->append($this->version, 'grace@example.com', act: 'decline', grants: false, method: 'form', revokes: $grant, refuses: true))
        ->toThrow(InvalidArgumentException::class, 'A refusing entry neither grants nor revokes another entry.');
});
