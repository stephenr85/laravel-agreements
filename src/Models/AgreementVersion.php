<?php

namespace Rushing\Agreements\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * A frozen version of an Agreement's presented content: stored once, with its SHA-256 digest, a label, the
 * date it takes effect and whether it is material.
 *
 * A version is identified by (`agreement_key`, `digest`). Freezing the same content again returns this row
 * unchanged. Updating or deleting it through the model throws: what a party agreed to must not move.
 *
 * Migration ownership: this package ships the model and never the DDL. The table shape a host stands up is
 * `tests/TestCase.php::defineDatabaseMigrations()`.
 *
 * @property string $id
 * @property string $agreement_key
 * @property string $kind
 * @property string $title
 * @property string $content
 * @property string $digest
 * @property string $label
 * @property \Carbon\CarbonImmutable $effective_at
 * @property bool $material
 * @property string|null $summary the publisher's account of what changed (agreements 09)
 * @property \Carbon\CarbonImmutable $frozen_at
 */
class AgreementVersion extends Model
{
    use HasUuids;

    protected $table = 'agreement_versions';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'material' => 'boolean',
            'effective_at' => 'immutable_datetime',
            'frozen_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A frozen agreement version is immutable.'));
        static::deleting(fn () => throw new LogicException('A frozen agreement version is immutable.'));
    }

    /** @return HasMany<LedgerEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'agreement_version_id');
    }
}
