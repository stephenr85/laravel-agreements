<?php

use Rushing\Agreements\Ledger;
use Rushing\Agreements\Models\AgreementVersion;
use Rushing\Agreements\Tests\Fixtures\TextAgreement;

beforeEach(function (): void {
    $this->ledger = app(Ledger::class);
});

it('stores the presented content once with its digest, label, effective date and material flag', function (): void {
    $version = $this->ledger->freeze(new TextAgreement('terms', 'You agree to the terms.', 'contract', 'Terms of Service'), 'v1', now()->subDay(), true);

    $stored = AgreementVersion::query()->findOrFail($version->id);

    expect($stored->agreement_key)->toBe('terms')
        ->and($stored->kind)->toBe('contract')
        ->and($stored->title)->toBe('Terms of Service')
        ->and($stored->content)->toBe('You agree to the terms.')
        ->and($stored->digest)->toBe(hash('sha256', 'You agree to the terms.'))
        ->and($stored->label)->toBe('v1')
        ->and($stored->effective_at->toDateString())->toBe(now()->subDay()->toDateString())
        ->and($stored->material)->toBeTrue()
        ->and($stored->frozen_at)->not->toBeNull();
});

// agreements 09: the publisher's summary of what changed is stored with the version and immutable with it.
it('stores the publisher\'s summary with the version, and a re-freeze of identical content keeps the original', function (): void {
    $version = $this->ledger->freeze(new TextAgreement('terms', 'Version two words.'), 'v2', now()->subDay(), true, 'We now share data with processors.');

    expect(AgreementVersion::query()->findOrFail($version->id)->summary)->toBe('We now share data with processors.');

    $again = $this->ledger->freeze(new TextAgreement('terms', 'Version two words.'), 'v2b', now(), true, 'A different summary.');
    expect($again->id)->toBe($version->id)
        ->and(AgreementVersion::query()->findOrFail($version->id)->summary)->toBe('We now share data with processors.');

    $none = $this->ledger->freeze(new TextAgreement('privacy', 'Privacy words.'), 'v1', now(), false);
    expect(AgreementVersion::query()->findOrFail($none->id)->summary)->toBeNull();
});

it('freezes without a summary on a table that predates the summary column', function (): void {
    Illuminate\Support\Facades\Schema::table('agreement_versions', fn (Illuminate\Database\Schema\Blueprint $t) => $t->dropColumn('summary'));

    $version = $this->ledger->freeze(new TextAgreement('terms', 'Old-table words.'), 'v1', now(), false);

    expect(AgreementVersion::query()->findOrFail($version->id)->label)->toBe('v1');
});

it('returns the existing version unchanged when identical content is frozen again', function (): void {
    $first = $this->ledger->freeze(new TextAgreement('terms', 'Same words.'), 'v1', now()->subDay(), false);

    // Different label, effective date and material flag: the version is identified by key and digest, and
    // a frozen version is immutable, so the second freeze neither updates it nor refuses.
    $second = $this->ledger->freeze(new TextAgreement('terms', 'Same words.', title: 'Renamed'), 'v2', now()->addYear(), true);

    expect($second->id)->toBe($first->id)
        ->and($second->label)->toBe('v1')
        ->and($second->title)->toBe('Terms')
        ->and($second->material)->toBeFalse()
        ->and(AgreementVersion::query()->count())->toBe(1);
});

it('freezes a new version when the content changes', function (): void {
    $first = $this->ledger->freeze(new TextAgreement('terms', 'Old words.'), 'v1', now()->subDay(), false);
    $second = $this->ledger->freeze(new TextAgreement('terms', 'New words.'), 'v2', now(), true);

    expect($second->id)->not->toBe($first->id)
        ->and(AgreementVersion::query()->count())->toBe(2);
});

it('keeps identical content under two keys as two versions', function (): void {
    $this->ledger->freeze(new TextAgreement('terms', 'Shared words.'), 'v1', now(), false);
    $this->ledger->freeze(new TextAgreement('privacy', 'Shared words.'), 'v1', now(), false);

    expect(AgreementVersion::query()->count())->toBe(2);
});

it('never freezes on a read', function (): void {
    expect($this->ledger->current('terms', 'someone@example.com'))->toBeFalse()
        ->and(AgreementVersion::query()->count())->toBe(0);
});
