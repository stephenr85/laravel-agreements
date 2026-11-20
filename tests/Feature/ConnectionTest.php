<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Rushing\Agreements\Ledger;
use Rushing\Agreements\Models\AgreementVersion;
use Rushing\Agreements\Models\LedgerEntry;
use Rushing\Agreements\Tests\Fixtures\TextAgreement;

beforeEach(function (): void {
    foreach (['central', 'tenant'] as $connection) {
        config()->set("database.connections.{$connection}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        DB::purge($connection);
        createLedgerTables($connection);
    }
});

afterEach(function (): void {
    DB::setDefaultConnection('testing');
});

function createLedgerTables(string $connection): void
{
    Schema::connection($connection)->create('agreement_versions', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('agreement_key');
        $table->string('kind');
        $table->string('title');
        $table->longText('content');
        $table->char('digest', 64);
        $table->string('label');
        $table->timestamp('effective_at');
        $table->boolean('material');
        $table->timestamp('frozen_at');
        $table->unique(['agreement_key', 'digest']);
        $table->index(['agreement_key', 'effective_at']);
    });

    Schema::connection($connection)->create('agreement_entries', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->foreignUuid('agreement_version_id')->constrained('agreement_versions');
        $table->string('agreement_key');
        $table->string('act');
        $table->boolean('grants');
        $table->foreignUuid('revokes_entry_id')->nullable()->constrained('agreement_entries');
        $table->string('party_type')->nullable();
        $table->string('party_id')->nullable();
        $table->string('counterparty_contact')->nullable();
        $table->string('principal_type')->nullable();
        $table->string('principal_id')->nullable();
        $table->string('subject_type')->nullable();
        $table->string('subject_id')->nullable();
        $table->string('behavior')->nullable();
        $table->string('method');
        $table->string('source')->nullable();
        $table->string('channel')->nullable();
        $table->json('context')->nullable();
        $table->timestamp('expires_at')->nullable();
        $table->timestamp('recorded_at');
        $table->index(['agreement_key', 'party_type', 'party_id']);
        $table->index(['agreement_key', 'counterparty_contact']);
        $table->index('revokes_entry_id');
    });
}

it('freezes and reuses versions only on the selected connection without changing the default', function (): void {
    $default = DB::getDefaultConnection();
    $ledger = Ledger::on('central');

    $version = $ledger->freeze(new TextAgreement('terms', 'Central terms.'), 'v1', now()->subDay(), true);
    $reused = $ledger->freeze(new TextAgreement('terms', 'Central terms.'), 'v2', now(), false);

    expect($default)->toBe('testing')
        ->and(DB::getDefaultConnection())->toBe($default)
        ->and($version->getConnection()->getName())->toBe('central')
        ->and($reused->id)->toBe($version->id)
        ->and(AgreementVersion::on('central')->count())->toBe(1)
        ->and(AgreementVersion::query()->count())->toBe(0);
});

it('routes appends, stored-target lookup, current reads and relations to the selected connection', function (): void {
    $ledger = Ledger::on('central');
    $version = $ledger->freeze(new TextAgreement('terms', 'Central terms.'), 'v1', now()->subDay(), true);

    expect($ledger->current('terms', 'ada@example.test'))->toBeFalse();

    $grant = $ledger->append($version, 'ada@example.test', act: 'accept', grants: true, method: 'form');
    expect($grant->getConnection()->getName())->toBe('central')
        ->and($version->entries()->count())->toBe(1)
        ->and($ledger->current('terms', 'ada@example.test'))->toBeTrue()
        ->and(LedgerEntry::query()->count())->toBe(0);

    $withdrawal = $ledger->append($version, 'ada@example.test', act: 'withdraw', grants: false, method: 'form', revokes: $grant);

    expect($withdrawal->getConnection()->getName())->toBe('central')
        ->and($withdrawal->revokes->is($grant))->toBeTrue()
        ->and($ledger->current('terms', 'ada@example.test'))->toBeFalse()
        ->and(LedgerEntry::on('central')->count())->toBe(2)
        ->and(LedgerEntry::query()->count())->toBe(0);
});

it('uses the active default when no connection is selected', function (): void {
    DB::setDefaultConnection('tenant');
    $ledger = Ledger::on(null);

    $version = $ledger->freeze(new TextAgreement('tenant-terms', 'Tenant terms.'), 'v1', now()->subDay(), true);
    $ledger->append($version, 'ada@example.test', act: 'accept', grants: true, method: 'form');

    expect($version->getConnection()->getName())->toBe('tenant')
        ->and($ledger->current('tenant-terms', 'ada@example.test'))->toBeTrue()
        ->and(AgreementVersion::on('tenant')->count())->toBe(1)
        ->and(AgreementVersion::on('central')->count())->toBe(0)
        ->and(AgreementVersion::on('testing')->count())->toBe(0)
        ->and(LedgerEntry::on('tenant')->count())->toBe(1);
});

it('does not find a tenant assent when the selected connection has no eligible versions', function (): void {
    $tenant = Ledger::on('tenant');
    $version = $tenant->freeze(new TextAgreement('terms', 'Tenant terms.'), 'v1', now()->subDay(), true);
    $tenant->append($version, 'ada@example.test', act: 'accept', grants: true, method: 'form');

    expect(Ledger::on('central')->current('terms', 'ada@example.test'))->toBeFalse()
        ->and($tenant->current('terms', 'ada@example.test'))->toBeTrue();
});

it('reads the version in force on the selected connection only', function (): void {
    $central = Ledger::on('central');
    $version = $central->freeze(new TextAgreement('terms', 'Central terms.'), 'v1', now()->subDay(), true);

    expect($central->inForce('terms')?->id)->toBe($version->id)
        ->and(Ledger::on('tenant')->inForce('terms'))->toBeNull()
        ->and(Ledger::on(null)->inForce('terms'))->toBeNull();
});

it('rejects versions and revocation targets supplied from a different connection', function (): void {
    $central = Ledger::on('central');
    $centralVersion = $central->freeze(new TextAgreement('terms', 'Central terms.'), 'v1', now()->subDay(), true);
    $tenant = Ledger::on(null);
    DB::setDefaultConnection('tenant');
    $tenantVersion = $tenant->freeze(new TextAgreement('terms', 'Tenant terms.'), 'v1', now()->subDay(), true);
    $tenantGrant = $tenant->append($tenantVersion, 'ada@example.test', act: 'accept', grants: true, method: 'form');

    expect(fn () => $central->append($tenantVersion, 'ada@example.test', act: 'accept', grants: true, method: 'form'))
        ->toThrow(InvalidArgumentException::class, 'different database connection')
        ->and(fn () => $central->append($centralVersion, 'ada@example.test', act: 'withdraw', grants: false, method: 'form', revokes: $tenantGrant))
        ->toThrow(InvalidArgumentException::class, 'different database connection')
        ->and(LedgerEntry::on('central')->count())->toBe(0);

    $centralGrant = $central->append($centralVersion, 'ada@example.test', act: 'accept', grants: true, method: 'form');

    expect(fn () => $tenant->append($centralVersion, 'ada@example.test', act: 'accept', grants: true, method: 'form'))
        ->toThrow(InvalidArgumentException::class, 'different database connection')
        ->and(fn () => $tenant->append($tenantVersion, 'ada@example.test', act: 'withdraw', grants: false, method: 'form', revokes: $centralGrant))
        ->toThrow(InvalidArgumentException::class, 'different database connection')
        ->and(LedgerEntry::on('tenant')->count())->toBe(1);
});
