<?php

namespace Rushing\Agreements;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Rushing\Agreements\Contracts\Agreement;
use Rushing\Agreements\Models\AgreementVersion;
use Rushing\Agreements\Models\LedgerEntry;

/**
 * The ledger's three jobs: freeze a version of an Agreement's presented content, append an entry for one
 * party's act toward one version, and answer whether a party holds a current Assent.
 *
 * It knows no kinds and no keys. Every string it takes (key, kind, act, behavior, method) is stored as given
 * and never validated: the vocabulary is the seam's. A party is either an Eloquent model (an authenticated
 * principal) or a string, a counterparty's verified contact.
 */
class Ledger
{
    private ?string $connection = null;

    /**
     * Return a ledger whose reads and writes use the named connection.
     *
     * A null connection keeps Laravel's current default. This selection does not create a cross-database
     * transaction; callers own ordering and failure semantics across connections.
     */
    public static function on(?string $connection): self
    {
        $ledger = new self;
        $ledger->connection = $connection;

        return $ledger;
    }

    /**
     * Freeze the Agreement's content as presented now.
     *
     * A version is identified by its key and the SHA-256 digest of its content. Freezing identical content
     * again returns the existing version unchanged, even when the label, effective date or material flag
     * differs: a frozen version is immutable, so a second freeze neither updates it nor refuses.
     *
     * `$summary` is the publisher's own account of what changed (agreements 09), shown to a person asked to agree again.
     * It is stored with the version and immutable with it; null when none was written. The column
     * (`agreement_versions.summary`, nullable text) is only written when a summary is given, so a host that hasn't added
     * it yet keeps freezing summary-less versions unchanged.
     */
    public function freeze(Agreement $agreement, string $label, DateTimeInterface $effectiveAt, bool $material, ?string $summary = null): AgreementVersion
    {
        $content = $agreement->presentedContent();
        $digest = hash('sha256', $content);

        $existing = $this->query(AgreementVersion::class)
            ->where('agreement_key', $agreement->agreementKey())
            ->where('digest', $digest)
            ->first();

        return $existing ?? $this->create(AgreementVersion::class, [
            'agreement_key' => $agreement->agreementKey(),
            'kind' => $agreement->agreementKind(),
            'title' => $agreement->agreementTitle(),
            'content' => $content,
            'digest' => $digest,
            'label' => $label,
            'effective_at' => $effectiveAt,
            'material' => $material,
            // Written only when given, so a host whose table predates the column still freezes without one.
            ...($summary === null ? [] : ['summary' => $summary]),
            'frozen_at' => now(),
        ]);
    }

    /**
     * Append one party's act toward one version.
     *
     * A granting entry names no other entry. A revoking entry (a Withdrawal) must name the granting entry it
     * revokes, for the same Agreement. A REFUSING entry (`refuses: true`, e.g. a counterparty declining a request) is
     * neither: it does not grant and names nothing to revoke, so it is never current and never revokes anything; it
     * records that the party said no. A non-granting entry that names nothing is refused unless it says it refuses,
     * so a Withdrawal that forgot its target is still caught.
     *
     * @param  Model|string  $party  The principal who acted, or a counterparty's verified contact.
     * @param  Model|null  $principal  Who the act was made on behalf of.
     * @param  Model|null  $subject  What the act is about.
     * @param  string|null  $behavior  Where it happened, e.g. an operation's key.
     * @param  string|null  $source  Request context, under intake provenance's name.
     * @param  string|null  $channel  Request context, under intake provenance's name.
     * @param  array<string, mixed>  $context  Request context, under intake provenance's name.
     * @param  bool  $refuses  A refusal (a decline): non-granting and revoking nothing.
     */
    public function append(
        AgreementVersion $version,
        Model|string $party,
        string $act,
        bool $grants,
        string $method,
        ?Model $principal = null,
        ?Model $subject = null,
        ?string $behavior = null,
        ?string $source = null,
        ?string $channel = null,
        array $context = [],
        ?DateTimeInterface $expiresAt = null,
        ?LedgerEntry $revokes = null,
        bool $refuses = false,
    ): LedgerEntry {
        $this->assertConnection($version);

        if ($grants && $revokes !== null) {
            throw new InvalidArgumentException('A granting entry does not revoke another entry.');
        }

        if ($refuses && ($grants || $revokes !== null)) {
            throw new InvalidArgumentException('A refusing entry neither grants nor revokes another entry.');
        }

        if (! $grants && ! $refuses && $revokes === null) {
            throw new InvalidArgumentException('A revoking entry must name the entry it revokes.');
        }

        // Judge the target by its stored row, never the model passed in: an unsaved or altered model would
        // otherwise store a null or wrong `revokes_entry_id` and leave the grant current.
        if ($revokes !== null) {
            $this->assertConnection($revokes);
        }

        $target = $revokes === null ? null : $this->storedTarget($revokes);

        if ($revokes !== null && ($target === null || ! $target->grants || $target->agreement_key !== $version->agreement_key)) {
            throw new InvalidArgumentException('A revoking entry names a stored granting entry for the same agreement.');
        }

        return $this->create(LedgerEntry::class, [
            'agreement_version_id' => $version->getKey(),
            'agreement_key' => $version->agreement_key,
            'act' => $act,
            'grants' => $grants,
            'revokes_entry_id' => $target?->getKey(),
            ...$this->partyColumns($party),
            'principal_type' => $principal?->getMorphClass(),
            'principal_id' => self::morphId($principal),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => self::morphId($subject),
            'behavior' => $behavior,
            'method' => $method,
            'source' => $source,
            'channel' => $channel,
            'context' => $context === [] ? null : $context,
            'expires_at' => $expiresAt,
            'recorded_at' => now(),
        ]);
    }

    /**
     * Whether the party holds a current Assent to the Agreement, for this subject and principal.
     *
     * Current means a granting entry that is for the version in force (the latest version whose effective
     * date has arrived) or for an earlier version that no later material version replaced, that no revoking
     * entry names, and that has not expired. The subject and principal match exactly: an Assent about one
     * subject, or made for one principal, says nothing about another. Reading never freezes a version.
     */
    public function current(string $agreementKey, Model|string $party, ?Model $subject = null, ?Model $principal = null): bool
    {
        $query = $this->currentGrants($agreementKey, $subject);

        if ($query === null) {
            return false;
        }

        foreach ($this->partyColumns($party) as $column => $value) {
            $query->where($column, $value);
        }

        $this->whereMorph($query, 'principal', $principal);

        return $query->exists();
    }

    /**
     * Whether ANY party holds a current Assent made on behalf of the principal (an organisation), about this subject.
     * The same rule as {@see current()}, with the party left open and the principal required: an owner's Assent for an
     * organisation satisfies a Requirement on each of its members.
     */
    public function currentForPrincipal(string $agreementKey, Model $principal, ?Model $subject = null): bool
    {
        $query = $this->currentGrants($agreementKey, $subject);

        if ($query === null) {
            return false;
        }

        $this->whereMorph($query, 'principal', $principal);

        return $query->exists();
    }

    /**
     * The granting entries toward an eligible version that are neither revoked nor expired, about exactly this subject;
     * null when no version is eligible. `current()` and `currentForPrincipal()` narrow it by party and principal.
     */
    private function currentGrants(string $agreementKey, ?Model $subject): ?Builder
    {
        $eligible = $this->eligibleVersionIds($agreementKey);

        if ($eligible === []) {
            return null;
        }

        $now = now();

        $query = $this->query(LedgerEntry::class)
            ->whereIn('agreement_version_id', $eligible)
            ->where('grants', true)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->whereNotExists(fn ($q) => $q->from('agreement_entries as revoking')
                ->whereColumn('revoking.revokes_entry_id', 'agreement_entries.id'));

        $this->whereMorph($query, 'subject', $subject);

        return $query;
    }

    /**
     * The version in force for an Agreement on this ledger's connection: the latest version whose effective date has
     * arrived, ties broken by when it was frozen. Null when none has taken effect. `current()` judges Assents against
     * this same version, so the rule has one owner.
     */
    public function inForce(string $agreementKey): ?AgreementVersion
    {
        return $this->query(AgreementVersion::class)
            ->where('agreement_key', $agreementKey)
            ->where('effective_at', '<=', now())
            ->orderByDesc('effective_at')
            ->orderByDesc('frozen_at')
            ->first();
    }

    /**
     * The versions an Assent may be for: the one in force, and each earlier one with no material version
     * after it up to the one in force. Versions are ordered by effective date, then by when they were frozen.
     *
     * @return list<string>
     */
    private function eligibleVersionIds(string $agreementKey): array
    {
        $inForce = $this->inForce($agreementKey);

        if ($inForce === null) {
            return [];
        }

        $eligible = [$inForce->id];

        if ($inForce->material) {
            return $eligible;
        }

        // Walk back from the version in force, newest first. Each earlier version is eligible until a material
        // version is passed: the material one itself is eligible, and everything before it has been replaced.
        $earlier = $this->query(AgreementVersion::class)
            ->where('agreement_key', $agreementKey)
            ->where('effective_at', '<=', $inForce->effective_at)
            ->whereKeyNot($inForce->id)
            ->orderByDesc('effective_at')
            ->orderByDesc('frozen_at')
            ->get(['id', 'material']);

        foreach ($earlier as $version) {
            $eligible[] = $version->id;

            if ($version->material) {
                break;
            }
        }

        return $eligible;
    }

    /** The revocation target as stored, or null when it has no key or no row. */
    private function storedTarget(LedgerEntry $revokes): ?LedgerEntry
    {
        $key = $revokes->getKey();

        return $key === null ? null : $this->query(LedgerEntry::class)->find($key);
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return Builder<TModel>
     */
    private function query(string $modelClass): Builder
    {
        return $this->connection === null
            ? $modelClass::query()
            : $modelClass::on($this->connection);
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function create(string $modelClass, array $attributes): Model
    {
        return $this->connection === null
            ? $modelClass::create($attributes)
            : $modelClass::on($this->connection)->create($attributes);
    }

    private function assertConnection(Model $model): void
    {
        $expected = $this->connection ?? DB::getDefaultConnection();

        if ($model->getConnection()->getName() !== $expected) {
            throw new InvalidArgumentException('The ledger and model use a different database connection.');
        }
    }

    /** @return array{party_type: string|null, party_id: string|null, counterparty_contact: string|null} */
    private function partyColumns(Model|string $party): array
    {
        if (is_string($party)) {
            return ['party_type' => null, 'party_id' => null, 'counterparty_contact' => $party];
        }

        return ['party_type' => $party->getMorphClass(), 'party_id' => self::morphId($party), 'counterparty_contact' => null];
    }

    private function whereMorph(Builder $query, string $name, ?Model $model): void
    {
        if ($model === null) {
            $query->whereNull("{$name}_type")->whereNull("{$name}_id");

            return;
        }

        $query->where("{$name}_type", $model->getMorphClass())->where("{$name}_id", self::morphId($model));
    }

    /** Morph ids are stored as strings, so integer and UUID keys both fit. */
    private static function morphId(?Model $model): ?string
    {
        return $model === null ? null : (string) $model->getKey();
    }
}
