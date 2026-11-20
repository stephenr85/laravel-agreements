<?php

use Rushing\Agreements\Ledger;
use Rushing\Agreements\Tests\Fixtures\FixtureDocument;
use Rushing\Agreements\Tests\Fixtures\FixtureParty;
use Rushing\Agreements\Tests\Fixtures\TextAgreement;

beforeEach(function (): void {
    $this->ledger = app(Ledger::class);
    $this->owner = FixtureParty::create(['name' => 'Owner']);
    $this->acme = FixtureParty::create(['name' => 'Acme']);
    $this->globex = FixtureParty::create(['name' => 'Globex']);
    $this->v1 = $this->ledger->freeze(new TextAgreement('terms', 'v1'), 'v1', now()->subDay(), true);
});

it('is current for any party once someone assented on behalf of the principal', function (): void {
    $this->ledger->append($this->v1, $this->owner, act: 'accept', grants: true, method: 'step-up', principal: $this->acme);

    expect($this->ledger->currentForPrincipal('terms', $this->acme))->toBeTrue()
        ->and($this->ledger->currentForPrincipal('terms', $this->globex))->toBeFalse();
});

it('does not count an Assent the party made for themselves', function (): void {
    $this->ledger->append($this->v1, $this->owner, act: 'accept', grants: true, method: 'step-up');

    expect($this->ledger->currentForPrincipal('terms', $this->acme))->toBeFalse();
});

it('follows the same rule as current(): material replacement, revocation, expiry and subject', function (): void {
    $note = FixtureDocument::create(['key' => 'n', 'kind' => 'x', 'title' => 'n', 'body' => '.']);
    $grant = $this->ledger->append($this->v1, $this->owner, act: 'accept', grants: true, method: 'step-up', principal: $this->acme, subject: $note);

    expect($this->ledger->currentForPrincipal('terms', $this->acme, $note))->toBeTrue()
        ->and($this->ledger->currentForPrincipal('terms', $this->acme))->toBeFalse();

    $this->ledger->append($this->v1, $this->owner, act: 'withdraw', grants: false, method: 'step-up', principal: $this->acme, subject: $note, revokes: $grant);
    expect($this->ledger->currentForPrincipal('terms', $this->acme, $note))->toBeFalse();

    $this->ledger->append($this->v1, $this->owner, act: 'accept', grants: true, method: 'step-up', principal: $this->acme, expiresAt: now()->addHour());
    expect($this->ledger->currentForPrincipal('terms', $this->acme))->toBeTrue();
    $this->travel(2)->hours();
    expect($this->ledger->currentForPrincipal('terms', $this->acme))->toBeFalse();
});

it('stops being current when a material new version takes effect', function (): void {
    $this->ledger->append($this->v1, $this->owner, act: 'accept', grants: true, method: 'step-up', principal: $this->acme);
    $this->ledger->freeze(new TextAgreement('terms', 'v2'), 'v2', now()->subHour(), true);

    expect($this->ledger->currentForPrincipal('terms', $this->acme))->toBeFalse();
});

it('reads the selected connection', function (): void {
    expect(Ledger::on(null)->currentForPrincipal('terms', $this->acme))->toBeFalse();
});
