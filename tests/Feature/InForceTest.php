<?php

use Rushing\Agreements\Ledger;
use Rushing\Agreements\Tests\Fixtures\TextAgreement;

beforeEach(function (): void {
    $this->ledger = app(Ledger::class);
    $this->freeze = fn (string $content, $effectiveAt, bool $material = true, string $key = 'terms') => $this->ledger->freeze(new TextAgreement($key, $content), $content, $effectiveAt, $material);
});

it('is null with no versions, and with only a version that has not taken effect', function (): void {
    expect($this->ledger->inForce('terms'))->toBeNull();

    ($this->freeze)('future', now()->addDay());

    expect($this->ledger->inForce('terms'))->toBeNull();
});

it('is the latest version by effective date, not the latest frozen', function (): void {
    $later = ($this->freeze)('later effective', now()->subHour());
    ($this->freeze)('earlier effective, frozen after', now()->subDay());

    expect($this->ledger->inForce('terms')->id)->toBe($later->id);
});

it('ignores a future-dated version until it takes effect', function (): void {
    $v1 = ($this->freeze)('v1', now()->subDay());
    $v2 = ($this->freeze)('v2', now()->addDays(3));

    expect($this->ledger->inForce('terms')->id)->toBe($v1->id);

    $this->travel(4)->days();

    expect($this->ledger->inForce('terms')->id)->toBe($v2->id);
});

it('breaks an equal effective date by the later freeze', function (): void {
    $effective = now()->subDay()->startOfSecond();
    ($this->freeze)('first', $effective);
    $this->travel(2)->seconds();
    $second = ($this->freeze)('second', $effective);

    expect($this->ledger->inForce('terms')->id)->toBe($second->id);
});

it('is per key', function (): void {
    $terms = ($this->freeze)('terms words', now()->subDay());
    ($this->freeze)('privacy words', now()->subHour(), key: 'privacy');

    expect($this->ledger->inForce('terms')->id)->toBe($terms->id);
});

it('is the version current() judges Assents against', function (): void {
    ($this->freeze)('v1', now()->subDays(2));
    $inForce = ($this->freeze)('v2', now()->subDay());
    $this->ledger->append($this->ledger->inForce('terms'), 'grace@example.com', act: 'accept', grants: true, method: 'form');

    expect($this->ledger->inForce('terms')->id)->toBe($inForce->id)
        ->and($this->ledger->current('terms', 'grace@example.com'))->toBeTrue();
});
