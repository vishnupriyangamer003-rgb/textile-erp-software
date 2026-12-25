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

namespace App\Http\Requests\Masters;

use App\Models\ProductAttribute;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Typed attribute definition (PLAN Phase 2 tasks 2.3/2.6).
 *
 * The option list arrives as a textarea (`options_text`, one option per line,
 * with optional `Value | CODE` syntax for explicit variant SKU tokens) and is
 * normalized into `options[]` (`['value' => ..., 'code' => ...]`) before
 * validation, so the UI never has to submit a nested repeater.
 */
class ProductAttributeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $attribute = $this->route('attribute');

        return $attribute === null || $attribute->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $attribute = $this->route('attribute');
        $companyId = app(CurrentCompany::class)->id();

        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required', 'string', 'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('product_attributes', 'code')
                    ->where('company_id', $companyId)
                    ->ignore($attribute?->id),
            ],
            'data_type' => ProductAttribute::dataTypeRule(),
            'unit_hint' => ['nullable', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:255'],
            'options' => ['nullable', 'array'],
            'options.*.value' => ['required', 'string', 'max:150', 'distinct'],
            'options.*.code' => ['nullable', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/'],
            'is_variant' => ['sometimes', 'boolean'],
            'is_required' => ['sometimes', 'boolean'],
            'is_filterable' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var ProductAttribute|null $attribute */
            $attribute = $this->route('attribute');
            $dataType = (string) $this->input('data_type');
            $optionBased = in_array($dataType, ProductAttribute::TYPE_OPTION_BASED, true);
            $isVariant = $this->boolean('is_variant');
            $options = $this->parsedOptions();

            if ($attribute !== null && $dataType !== $attribute->data_type && $attribute->productAttributeValues()->exists()) {
                $validator->errors()->add(
                    'data_type',
                    'Products already store values for this attribute, so its data type cannot change.',
                );
            }

            if ($isVariant && ! $optionBased) {
                $validator->errors()->add(
                    'is_variant',
                    'Only dropdown or multiselect attributes can define product variants.',
                );
            }

            if ($isVariant && $optionBased && $options === []) {
                $validator->errors()->add(
                    'options',
                    'A variant attribute needs at least one option (e.g. Colour: Red | R, Blue | B).',
                );
            }

            if ($optionBased && $options === []) {
                $validator->errors()->add('options', 'Dropdown and multiselect attributes need at least one option.');
            }

            $codes = collect($options)
                ->pluck('code')
                ->filter(fn (?string $code): bool => $code !== null && $code !== '');

            if ($codes->count() !== $codes->unique()->count()) {
                $validator->errors()->add('options', 'Option SKU codes must be unique within an attribute.');
            }
        });
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }

        if ($this->has('options_text')) {
            $lines = is_array($this->input('options_text'))
                ? $this->input('options_text')
                : preg_split('/\r\n|\r|\n/', (string) $this->input('options_text'));

            $options = collect($lines)
                ->filter(fn ($line): bool => trim((string) $line) !== '')
                ->map(fn ($line): array => $this->parseOptionLine((string) $line))
                ->values()
                ->all();

            $this->merge(['options' => $options]);
        } elseif (is_array($this->input('options'))) {
            $options = collect($this->input('options'))
                ->map(function (mixed $entry): array {
                    if (is_array($entry)) {
                        $code = isset($entry['code']) && trim((string) $entry['code']) !== ''
                            ? strtoupper(trim((string) $entry['code']))
                            : null;

                        return [
                            'value' => trim((string) ($entry['value'] ?? '')),
                            'code' => $code,
                        ];
                    }

                    return $this->parseOptionLine((string) $entry);
                })
                ->filter(fn (array $entry): bool => $entry['value'] !== '' || $entry['code'] !== null)
                ->values()
                ->all();

            $this->merge(['options' => $options]);
        }
    }

    /**
     * Normalized option list ready for persistence.
     *
     * @return array<int, array{value: string, code: string|null}>
     */
    public function parsedOptions(): array
    {
        return collect((array) $this->input('options', []))
            ->filter(fn (mixed $entry): bool => is_array($entry) && trim((string) ($entry['value'] ?? '')) !== '')
            ->map(fn (array $entry): array => [
                'value' => trim((string) $entry['value']),
                'code' => isset($entry['code']) && trim((string) $entry['code']) !== ''
                    ? strtoupper(trim((string) $entry['code']))
                    : null,
            ])
            ->values()
            ->all();
    }

    public function attributes(): array
    {
        return [
            'code' => 'attribute code',
            'options' => 'options',
            'options.*.value' => 'option value',
            'options.*.code' => 'option code',
            'data_type' => 'data type',
        ];
    }

    /** @return array{value: string, code: string|null} */
    private function parseOptionLine(string $line): array
    {
        [$rawValue, $rawCode] = array_pad(explode('|', $line, 2), 2, null);

        $value = trim((string) $rawValue);
        $code = $rawCode !== null && trim($rawCode) !== ''
            ? strtoupper(trim($rawCode))
            : null;

        return ['value' => $value, 'code' => $code];
    }
}
