<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace App\Support\Masters;

use App\Models\Product;
use App\Models\ProductAttribute;
use DateTime;
use Exception;
use Illuminate\Validation\Rule;

/**
 * Type system for dynamic product attributes (PLAN Phase 2, task 2.3).
 *
 * Every product attribute carries exactly one of eight data types; this service
 * is the single place that decides whether a raw input is acceptable for that
 * type and how it is canonicalised before storage:
 *
 *   text        trimmed string, non-scalar rejected
 *   number      whole number  → value_num mirror
 *   decimal     numeric        → value_num mirror
 *   measurement numeric ≥ 0    → value_num mirror (formal units arrive Phase 3)
 *   dropdown    value must be one of the attribute's options
 *   multiselect non-empty array, every entry an option, JSON-encoded on save
 *   bool        canonical '1' / '0'
 *   date        parseable date → canonical Y-m-d
 *
 * Rules that are NOT type-level (lengths set by the UI, cross-attribute
 * business rules) stay in FormRequests — this class owns the type contract so
 * every caller (CRUD, import, API) gets identical behaviour.
 */
class TypedAttributeValidator
{
    public const MAX_TEXT_LENGTH = 65535;

    /**
     * Validate a full attribute payload for one product.
     *
     * @param  array<string, mixed>  $input  keyed by attribute CODE
     */
    public function validate(Product $product, array $input): TypedValues
    {
        $errors = [];
        $normalized = [];

        $attributes = ProductAttribute::query()
            ->where('company_id', $product->company_id)
            ->with('options')
            ->get()
            ->keyBy('code');

        foreach ($attributes as $code => $attribute) {
            $raw = $input[$code] ?? null;

            if ($this->isBlank($raw)) {
                if ($attribute->is_required) {
                    $errors[$code] = "{$attribute->name} is required.";
                }

                continue;
            }

            if (! $attribute->is_active) {
                $errors[$code] = "{$attribute->name} is inactive and cannot be set.";

                continue;
            }

            [$error, $value, $valueNum] = $this->check($attribute, $raw);

            if ($error !== null) {
                $errors[$code] = $error;

                continue;
            }

            $normalized[$attribute->id] = ['value' => $value, 'value_num' => $valueNum];
        }

        // Anything the caller sent that is not a known attribute code is a bug
        // (or an attempt to smuggle data) — never silently ignore it.
        foreach (array_keys($input) as $code) {
            if (! $attributes->has((string) $code)) {
                $errors[$code] = "Unknown attribute [{$code}].";
            }
        }

        return new TypedValues($errors, $normalized);
    }

    /**
     * Laravel validation rules mirroring this service, so FormRequests can
     * reject obvious garbage before the full pass runs (attribute keys are
     * prefixed with `attributes.`).
     *
     * @return array<string, array<int, mixed>>
     */
    public function laravelRules(int $companyId): array
    {
        $rules = [];

        ProductAttribute::query()
            ->where('company_id', $companyId)
            ->active()
            ->with('options')
            ->get()
            ->each(function (ProductAttribute $attribute) use (&$rules) {
                $key = 'attributes.'.$attribute->code;

                $fieldRules = [$attribute->is_required ? 'required' : 'nullable'];

                $fieldRules[] = match ($attribute->data_type) {
                    'number' => 'integer',
                    'decimal', 'measurement' => 'numeric',
                    'date' => 'date',
                    'dropdown' => Rule::in($attribute->options->pluck('value')->all()),
                    'multiselect' => 'array',
                    'bool' => 'boolean',
                    default => 'string',
                };

                if ($attribute->usesOptions() && $attribute->data_type === 'multiselect') {
                    // membership of every entry is enforced by validate();
                    // here we only pin that entries are strings.
                    $fieldRules[] = 'string';
                }

                $rules[$key] = $fieldRules;
            });

        return $rules;
    }

    /**
     * @return array{0: string|null, 1: string|null, 2: float|null}
     */
    private function check(ProductAttribute $attribute, mixed $raw): array
    {
        return match ($attribute->data_type) {
            'text' => $this->checkText($raw),
            'number' => $this->checkNumber($raw),
            'decimal' => $this->checkDecimal($raw),
            'measurement' => $this->checkMeasurement($raw),
            'dropdown' => $this->checkOption($attribute, $raw),
            'multiselect' => $this->checkMultiSelect($attribute, $raw),
            'bool' => $this->checkBool($raw),
            'date' => $this->checkDate($raw),
            default => ["Unknown data type [{$attribute->data_type}].", null, null],
        };
    }

    /** @return array{0: string|null, 1: string|null, 2: float|null} */
    private function checkText(mixed $raw): array
    {
        if (! is_scalar($raw)) {
            return ['must be text.', null, null];
        }

        $value = trim((string) $raw);

        if (mb_strlen($value) > self::MAX_TEXT_LENGTH) {
            return ['is too long (max '.self::MAX_TEXT_LENGTH.' characters).', null, null];
        }

        return [null, $value, null];
    }

    /** @return array{0: string|null, 1: string|null, 2: float|null} */
    private function checkNumber(mixed $raw): array
    {
        $number = filter_var($raw, FILTER_VALIDATE_INT);

        if ($number === false) {
            return ['must be a whole number.', null, null];
        }

        return [null, (string) $number, (float) $number];
    }

    /** @return array{0: string|null, 1: string|null, 2: float|null} */
    private function checkDecimal(mixed $raw): array
    {
        if (! is_numeric($raw)) {
            return ['must be a number.', null, null];
        }

        $number = (float) $raw;

        return [null, $this->canonicalDecimal($number), $number];
    }

    /** @return array{0: string|null, 1: string|null, 2: float|null} */
    private function checkMeasurement(mixed $raw): array
    {
        if (! is_numeric($raw)) {
            return ['must be a number.', null, null];
        }

        $number = (float) $raw;

        if ($number < 0) {
            return ['cannot be negative.', null, null];
        }

        return [null, $this->canonicalDecimal($number), $number];
    }

    /** @return array{0: string|null, 1: string|null, 2: float|null} */
    private function checkOption(ProductAttribute $attribute, mixed $raw): array
    {
        if (! is_scalar($raw)) {
            return ['must be one of the allowed options.', null, null];
        }

        $value = (string) $raw;
        $allowed = $attribute->options->pluck('value')->all();

        if (! in_array($value, $allowed, true)) {
            $list = $allowed === [] ? 'no options configured' : 'allowed: '.implode(', ', $allowed);

            return ["[{$value}] is not an allowed option ({$list}).", null, null];
        }

        return [null, $value, null];
    }

    /** @return array{0: string|null, 1: string|null, 2: float|null} */
    private function checkMultiSelect(ProductAttribute $attribute, mixed $raw): array
    {
        if (! is_array($raw)) {
            return ['must be a list of allowed options.', null, null];
        }

        $values = array_map('strval', array_values($raw));

        if ($values === []) {
            return ['must select at least one option.', null, null];
        }

        $allowed = $attribute->options->pluck('value')->all();

        foreach ($values as $value) {
            if (! in_array($value, $allowed, true)) {
                return ["[{$value}] is not an allowed option (allowed: ".implode(', ', $allowed).').', null, null];
            }
        }

        $values = array_values(array_unique($values));

        return [null, json_encode($values, JSON_THROW_ON_ERROR), null];
    }

    /** @return array{0: string|null, 1: string|null, 2: float|null} */
    private function checkBool(mixed $raw): array
    {
        $bool = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($bool === null) {
            return ['must be true or false.', null, null];
        }

        return [null, $bool ? '1' : '0', null];
    }

    /** @return array{0: string|null, 1: string|null, 2: float|null} */
    private function checkDate(mixed $raw): array
    {
        if (! is_scalar($raw)) {
            return ['must be a valid date.', null, null];
        }

        $text = trim((string) $raw);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1) {
            // Strict ISO path: createFromFormat would silently roll 2026-02-30
            // over to 03-02, so the parser warnings are checked explicitly.
            $date = DateTime::createFromFormat('!Y-m-d', $text);
            $errors = DateTime::getLastErrors();

            if ($date === false || ($errors !== false && ($errors['warning_count'] + $errors['error_count']) > 0)) {
                return ["[{$text}] is not a valid date.", null, null];
            }

            return [null, $date->format('Y-m-d'), null];
        }

        try {
            $date = new DateTime($text);
        } catch (Exception) {
            return ["[{$text}] is not a valid date.", null, null];
        }

        return [null, $date->format('Y-m-d'), null];
    }

    private function isBlank(mixed $raw): bool
    {
        return $raw === null || $raw === '' || $raw === [];
    }

    /** 12.500000 → "12.5", 3.0 → "3" (keeps stored text tidy, no float noise). */
    private function canonicalDecimal(float $number): string
    {
        $formatted = rtrim(rtrim(number_format($number, 6, '.', ''), '0'), '.');

        return $formatted === '' || $formatted === '-' ? '0' : $formatted;
    }
}
