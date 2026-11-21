<?php

namespace Rushing\Agreements\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
    }

    /**
     * The package ships ZERO migration by design: the consuming app owns the DDL. This is the executable copy
     * of the table shape a host stands up, `agreement_versions` and `agreement_entries`, plus fixture tables
     * for parties and subjects. Morph ids are strings, so a party with an integer key and a subject with a
     * UUID key both fit.
     */
    protected function defineDatabaseMigrations(): void
    {
        Schema::create('agreement_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('agreement_key');
            $table->string('kind');
            $table->string('title');
            $table->longText('content');
            $table->char('digest', 64);
            $table->string('label');
            $table->timestamp('effective_at');
            $table->boolean('material');
            $table->text('summary')->nullable();
            $table->timestamp('frozen_at');

            $table->unique(['agreement_key', 'digest']);
            $table->index(['agreement_key', 'effective_at']);
        });

        Schema::create('agreement_entries', function (Blueprint $table): void {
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

        Schema::create('fixture_parties', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('fixture_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key');
            $table->string('kind');
            $table->string('title');
            $table->longText('body');
            $table->timestamps();
        });
    }
}
