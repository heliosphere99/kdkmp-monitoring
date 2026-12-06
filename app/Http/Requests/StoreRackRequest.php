<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:32', Rule::unique('racks', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'has_side_a' => ['nullable', 'boolean'],
            'has_side_b' => ['nullable', 'boolean'],
            'levels' => ['required', 'integer', 'min:1', 'max:10'],
            'location_detail' => ['nullable', 'string', 'max:500'],
            'photo_items' => ['nullable', 'array', 'max:1'],
            'photo_items.*' => ['nullable', 'array'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->boolean('has_side_a') && ! $this->boolean('has_side_b')) {
                $validator->errors()->add('has_side_a', 'Pilih minimal satu sisi rak (Sisi A dan/atau Sisi B).');
            }
        });
    }

    public function messages(): array
    {
        return [
            'code.unique' => 'Kode rak sudah digunakan, silakan gunakan kode lain atau kosongkan untuk otomatis.',
            'name.required' => 'Nama rak wajib diisi.',
            'levels.required' => 'Jumlah tingkatan rak wajib diisi.',
            'levels.min' => 'Jumlah tingkatan minimal 1 tingkat.',
            'levels.max' => 'Jumlah tingkatan maksimal 10 tingkat.',
            'photo.image' => 'File foto rak harus berupa gambar (JPG, PNG, atau WEBP).',
        ];
    }
}
