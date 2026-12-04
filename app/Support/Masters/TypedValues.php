<?php

namespace App\Support\Masters;

/**
 * Result of a typed-attribute validation pass.
 *
 * `errors()`     keyed by attribute CODE → human message (UI ready)
 * `normalized()` keyed by attribute ID   → ['value' => string|null, 'value_num' => float|null]
 *                ready to persist into product_attribute_values
 */
class TypedValues
{
    /**
     * @param  array<string, string>  $errors
     * @param  array<int, array{value: string|null, value_num: float|null}>  $normalized
     */
    public function __construct(
        private readonly array $errors,
        private readonly array $normalized,
    ) {}

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<int, array{value: string|null, value_num: float|null}> */
    public function normalized(): array
    {
        return $this->normalized;
    }

    /** First error message, handy for flash toasts. */
    public function firstError(): ?string
    {
        foreach ($this->errors as $message) {
            return $message;
        }

        return null;
    }
}
