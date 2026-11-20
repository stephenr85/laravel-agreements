<?php

namespace Rushing\Agreements\Tests\Fixtures;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Rushing\Agreements\Contracts\Agreement;

/** A record-backed Agreement with a UUID key. It also serves as a subject. */
class FixtureDocument extends Model implements Agreement
{
    use HasUuids;

    protected $guarded = [];

    public function agreementKey(): string
    {
        return $this->key;
    }

    public function agreementKind(): string
    {
        return $this->kind;
    }

    public function agreementTitle(): string
    {
        return $this->title;
    }

    public function presentedContent(): string
    {
        return $this->body;
    }
}
