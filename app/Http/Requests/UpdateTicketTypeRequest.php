<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTicketTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // otorisasi dilakukan di controller lewat Policy
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:100'],
            'price' => ['sometimes', 'numeric', 'min:0', 'max:9999999999.99'],
            'quota' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'max_per_order' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ];
    }
}
