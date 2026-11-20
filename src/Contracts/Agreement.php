<?php

namespace Rushing\Agreements\Contracts;

/**
 * Anything a party can agree to: a content record, a plan, a file-backed legal page. Any class can be an
 * Agreement by implementing this one contract.
 *
 * The method names carry an `agreement` prefix so an Eloquent model can implement the contract without
 * colliding with `getKey()` or its attributes.
 *
 * The key and the kind are bare strings the mechanism never validates. Which kinds exist (contract,
 * notice, consent, attestation) and which keys are declared is the seam's vocabulary, one tier up.
 */
interface Agreement
{
    /** The stable key every version of this Agreement shares, e.g. `terms`. */
    public function agreementKey(): string;

    /** The kind, e.g. `contract` or `consent`. Never validated here. */
    public function agreementKind(): string;

    /** The title as presented. */
    public function agreementTitle(): string;

    /** The content exactly as presented to a party. Freezing digests these bytes. */
    public function presentedContent(): string;
}
