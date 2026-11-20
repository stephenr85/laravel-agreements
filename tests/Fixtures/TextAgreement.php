<?php

namespace Rushing\Agreements\Tests\Fixtures;

use Rushing\Agreements\Contracts\Agreement;

/** A plain-object Agreement, as a file-backed source would be. */
final class TextAgreement implements Agreement
{
    public function __construct(
        private string $key,
        private string $content,
        private string $kind = 'contract',
        private string $title = 'Terms',
    ) {}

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
        return $this->content;
    }
}
