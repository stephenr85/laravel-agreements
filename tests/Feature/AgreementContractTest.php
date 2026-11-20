<?php

use Rushing\Agreements\Contracts\Agreement;
use Rushing\Agreements\Ledger;
use Rushing\Agreements\Tests\Fixtures\FixtureDocument;
use Rushing\Agreements\Tests\Fixtures\TextAgreement;

it('freezes a plain object that implements the contract', function (): void {
    $agreement = new TextAgreement('privacy', 'We keep your data safe.', 'notice', 'Privacy Notice');

    $version = app(Ledger::class)->freeze($agreement, '2026-11', now(), false);

    expect($agreement)->toBeInstanceOf(Agreement::class)
        ->and($version->agreement_key)->toBe('privacy')
        ->and($version->kind)->toBe('notice')
        ->and($version->title)->toBe('Privacy Notice')
        ->and($version->content)->toBe('We keep your data safe.');
});

it('freezes an Eloquent record that implements the contract', function (): void {
    $document = FixtureDocument::create([
        'key' => 'plan-pro',
        'kind' => 'contract',
        'title' => 'Pro plan agreement',
        'body' => 'You will be charged monthly.',
    ]);

    $version = app(Ledger::class)->freeze($document, '1', now(), true);

    expect($version->agreement_key)->toBe('plan-pro')
        ->and($version->title)->toBe('Pro plan agreement')
        ->and($version->digest)->toBe(hash('sha256', 'You will be charged monthly.'));
});
