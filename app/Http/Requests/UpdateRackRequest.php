<?php

namespace App\Http\Requests;

use App\Models\Rack;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Rack|null $rack */
        $rack = $this->route('rack');

        return [
            'code' => ['required', 'string', 'max:32', Rule::unique('racks', 'code')->ignore($rack?->id)],
            'name' => ['required', 'string', 'max:120'],
            'has_side_a' => ['nullable', 'boolean'],
            'has_side_b' => ['nullable', 'boolean'],
            'levels' => ['required', 'integer', 'min:1', 'max:10'],
            'location_detail' => ['nullable', 'string', 'max:500'],
            'photo_items' => ['nullable', 'array', 'max:1'],
            'photo_items.*' => ['nullable', 'array'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_photo' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $hasA = $this->boolean('has_side_a');
            $hasB = $this->boolean('has_side_b');

            if (! $hasA && ! $hasB) {
                $validator->errors()->add('has_side_a', 'Pilih minimal satu sisi rak (Sisi A dan/atau Sisi B).');
                return;
            }

            /** @var Rack|null $rack */
            $rack = $this->route('rack');
            if ($rack) {
                if (! $hasA && $rack->items()->where('side', 'A')->exists()) {
                    $validator->errors()->add('has_side_a', 'Sisi A tidak dapat dinonaktifkan karena masih terdapat barang display di Sisi A.');
                }
                if (! $hasB && $rack->items()->where('side', 'B')->exists()) {
                    $validator->errors()->add('has_side_b', 'Sisi B tidak dapat dinonaktifkan karena masih terdapat barang display di Sisi B.');
                }
                $newLevels = (int) $this->input('levels', 1);
                if ($rack->items()->where('level_number', '>', $newLevels)->exists()) {
                    $validator->errors()->add('levels', "Jumlah tingkatan tidak dapat dikurangi menjadi {$newLevels} karena masih ada barang display di tingkat lebih tinggi.");
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Kode rak wajib diisi.',
            'code.unique' => 'Kode rak sudah digunakan rak lain.',
            'name.required' => 'Nama rak wajib diisi.',
            'levels.min' => 'Jumlah tingkatan minimal 1 tingkat.',
            'levels.max' => 'Jumlah tingkatan maksimal 10 tingkat.',
        ];
    }
}
