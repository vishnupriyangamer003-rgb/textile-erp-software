<?php

namespace App\Http\Requests\Production;

use App\Models\Attachment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductionAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'attachable_type' => ['required', 'string', Rule::in(['production_order'])],
            'attachable_id' => ['required', 'integer', 'min:1'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,txt,csv,xls,xlsx'],
            'category' => ['nullable', 'string', Rule::in(array_keys(Attachment::CATEGORIES))],
            'caption' => ['nullable', 'string', 'max:255'],
        ];
    }
}
