<?php

use Rushing\Agreements\Ledger;
use Rushing\Agreements\Tests\Fixtures\FixtureDocument;
use Rushing\Agreements\Tests\Fixtures\FixtureParty;
use Rushing\Agreements\Tests\Fixtures\TextAgreement;

beforeEach(function (): void {
    $this->ledger = app(Ledger::class);
    $this->party = FixtureParty::create(['name' => 'Ada']);

    $this->freeze = fn (string $content, $effectiveAt, bool $material, string $key = 'terms') => $this->ledger->freeze(new TextAgreement($key, $content), $content, $effectiveAt, $material);

    $this->grant = fn ($version, $party = null, ...$extra) => $this->ledger->append(...[
        'version' => $version,
        'party' => $party ?? $this->party,
        'act' => 'accept',
        'grants' => true,
        'method' => 'form',
        ...$extra,
    ]);
});

it('is current for a grant toward the version in force', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDay(), true);
    ($this->grant)($v1);

    expect($this->ledger->current('terms', $this->party))->toBeTrue();
});

it('is not current with no entry at all', function (): void {
    ($this->freeze)('v1', now()->subDay(), true);

    expect($this->ledger->current('terms', $this->party))->toBeFalse();
});

it('is current for a grant toward an earlier version when only non-material versions followed', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDays(3), true);
    ($this->freeze)('v2', now()->subDays(2), false);
    ($this->freeze)('v3', now()->subDay(), false);
    ($this->grant)($v1);

    expect($this->ledger->current('terms', $this->party))->toBeTrue();
});

it('is not current for a grant toward a version a later material version replaced', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDays(3), true);
    ($this->freeze)('v2', now()->subDays(2), true);
    ($this->freeze)('v3', now()->subDay(), false);
    ($this->grant)($v1);

    expect($this->ledger->current('terms', $this->party))->toBeFalse();
});

it('is current for a grant toward the material version that replaced the earlier ones', function (): void {
    ($this->freeze)('v1', now()->subDays(3), true);
    $v2 = ($this->freeze)('v2', now()->subDays(2), true);
    ($this->freeze)('v3', now()->subDay(), false);
    ($this->grant)($v2);

    expect($this->ledger->current('terms', $this->party))->toBeTrue();
});

it('keeps a grant current until a future-dated material version takes effect', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDay(), true);
    $v2 = ($this->freeze)('v2', now()->addDays(7), true);
    ($this->grant)($v1);

    // v2 is frozen but not yet in force, so v1 is the version in force.
    expect($this->ledger->current('terms', $this->party))->toBeTrue();

    $this->travel(8)->days();

    expect($this->ledger->current('terms', $this->party))->toBeFalse();

    ($this->grant)($v2);

    expect($this->ledger->current('terms', $this->party))->toBeTrue();
});

it('is not current for a grant toward a version that has not taken effect yet', function (): void {
    ($this->freeze)('v1', now()->subDay(), true);
    $v2 = ($this->freeze)('v2', now()->addDays(7), true);
    ($this->grant)($v2);

    expect($this->ledger->current('terms', $this->party))->toBeFalse();
});

it('is not current once a revoking entry names the grant', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDay(), true);
    $grant = ($this->grant)($v1);
    $this->ledger->append($v1, $this->party, act: 'withdraw', grants: false, method: 'form', revokes: $grant);

    expect($this->ledger->current('terms', $this->party))->toBeFalse();
});

it('stays current when a revoking entry names a different grant', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDay(), true);
    $first = ($this->grant)($v1);
    ($this->grant)($v1);
    $this->ledger->append($v1, $this->party, act: 'withdraw', grants: false, method: 'form', revokes: $first);

    expect($this->ledger->current('terms', $this->party))->toBeTrue();
});

it('is not current once the grant has expired', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDay(), true);
    ($this->grant)($v1, null, expiresAt: now()->addHour());

    expect($this->ledger->current('terms', $this->party))->toBeTrue();

    $this->travel(2)->hours();

    expect($this->ledger->current('terms', $this->party))->toBeFalse();
});

it('isolates by subject', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDay(), true);
    $sample = FixtureDocument::create(['key' => 's1', 'kind' => 'x', 'title' => 'Sample 1', 'body' => '.']);
    $other = FixtureDocument::create(['key' => 's2', 'kind' => 'x', 'title' => 'Sample 2', 'body' => '.']);
    ($this->grant)($v1, null, subject: $sample);

    expect($this->ledger->current('terms', $this->party, subject: $sample))->toBeTrue()
        ->and($this->ledger->current('terms', $this->party, subject: $other))->toBeFalse()
        ->and($this->ledger->current('terms', $this->party))->toBeFalse();
});

it('isolates by the principal acted for', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDay(), true);
    $acme = FixtureParty::create(['name' => 'Acme']);
    $globex = FixtureParty::create(['name' => 'Globex']);
    ($this->grant)($v1, null, principal: $acme);

    expect($this->ledger->current('terms', $this->party, principal: $acme))->toBeTrue()
        ->and($this->ledger->current('terms', $this->party, principal: $globex))->toBeFalse()
        ->and($this->ledger->current('terms', $this->party))->toBeFalse();
});

it('isolates by party, including a counterparty contact', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDay(), true);
    ($this->grant)($v1, 'grace@example.com');

    expect($this->ledger->current('terms', 'grace@example.com'))->toBeTrue()
        ->and($this->ledger->current('terms', 'other@example.com'))->toBeFalse()
        ->and($this->ledger->current('terms', $this->party))->toBeFalse();
});

it('isolates by agreement key', function (): void {
    $terms = ($this->freeze)('v1', now()->subDay(), true);
    ($this->freeze)('v1', now()->subDay(), true, 'privacy');
    ($this->grant)($terms);

    expect($this->ledger->current('privacy', $this->party))->toBeFalse();
});
