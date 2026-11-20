<?php

namespace Rushing\Agreements\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * One party's act toward one frozen version, appended once and never changed.
 *
 * An entry either grants or revokes. A revoking entry (a Withdrawal) names the granting entry it revokes in
 * `revokes_entry_id`. The party is either a principal (`party` morph) or a counterparty with no account,
 * identified by a verified contact (`counterparty_contact`). `principal` is who the act was made on behalf
 * of, and `subject` is what it is about. `source`, `channel` and `context` carry the request context under
 * the names intake provenance already uses. `act`, `behavior` and `method` are bare strings this package
 * never validates.
 *
 * Updating or deleting an entry through the model throws, as a committed workflow transition fact does.
 *
 * @property string $id
 * @property string $agreement_version_id
 * @property string $agreement_key
 * @property string $act
 * @property bool $grants
 * @property string|null $revokes_entry_id
 * @property string|null $party_type
 * @property string|null $party_id
 * @property string|null $counterparty_contact
 * @property string|null $principal_type
 * @property string|null $principal_id
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $behavior
 * @property string $method
 * @property string|null $source
 * @property string|null $channel
 * @property array<string, mixed>|null $context
 * @property \Carbon\CarbonImmutable|null $expires_at
 * @property \Carbon\CarbonImmutable $recorded_at
 */
class LedgerEntry extends Model
{
    use HasUuids;

    protected $table = 'agreement_entries';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'grants' => 'boolean',
            'context' => 'array',
            'expires_at' => 'immutable_datetime',
            'recorded_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A ledger entry is immutable.'));
        static::deleting(fn () => throw new LogicException('A ledger entry is immutable.'));
    }

    /** @return BelongsTo<AgreementVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(AgreementVersion::class, 'agreement_version_id');
    }

    /** The granting entry this one revokes, when it is a Withdrawal. */
    public function revokes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revokes_entry_id');
    }

    public function party(): MorphTo
    {
        return $this->morphTo();
    }

    public function principal(): MorphTo
    {
        return $this->morphTo();
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
