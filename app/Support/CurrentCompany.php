<?php

namespace App\Support;

use App\Models\Company;

/**
 * Immutable snapshot of "the company this request operates in".
 *
 * Resolved once per request by SetCurrentCompany and bound in the container,
 * so any controller can type-hint it. A null company simply means the
 * installation has no companies yet (first-run state) or the user is a guest.
 */
final class CurrentCompany
{
    public function __construct(
        public readonly ?Company $company,
    ) {}

    public static function none(): self
    {
        return new self(null);
    }

    public function isSet(): bool
    {
        return $this->company !== null;
    }

    public function id(): ?int
    {
        return $this->company?->id;
    }

    public function name(): ?string
    {
        return $this->company?->name;
    }
}
