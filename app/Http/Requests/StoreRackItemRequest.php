<?php

namespace App\Http\Requests;

use App\Models\Rack;
use App\Models\RackItem;
use Illuminate\Foundation\Http\FormRequest;

class StoreRackItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function isUpdate(): bool
    {
        return $this->route('rackItem') !== null;
    }

    public function rules(): array
    {
        if ($this->isUpdate()) {
            $productRules = [
                'product_id' => ['required', 'integer', 'exists:products,id'],
            ];
        } else {
            $productRules = [
                'product_id' => ['nullable', 'integer', 'exists:products,id', 'required_without:product_ids'],
                'product_ids' => ['nullable', 'array', 'max:200', 'required_without:product_id'],
                'product_ids.*' => ['integer', 'exists:products,id'],
            ];
        }

        return array_merge([
            'rack_id' => ['required', 'integer', 'exists:racks,id'],
            'side' => ['required', 'in:A,B'],
            'level_number' => ['required', 'integer', 'min:1', 'max:10'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], $productRules);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $rack = Rack::find($this->input('rack_id'));
            if (! $rack) {
                return;
            }

            $side = strtoupper((string) $this->input('side'));
            if (! in_array($side, $rack->sides_list, true)) {
                $validator->errors()->add('side', "Rak {$rack->name} tidak memiliki Sisi {$side}.");
            }

            $level = (int) $this->input('level_number');
            if ($level < 1 || $level > (int) $rack->levels) {
                $validator->errors()->add('level_number', "Tingkat harus antara 1 s.d. {$rack->levels} untuk rak {$rack->name}.");
            }

            // Cegah duplikasi barang yang sama di posisi (rak/sisi/tingkat) yang sama saat edit
            if ($this->isUpdate()) {
                /** @var RackItem $current */
                $current = $this->route('rackItem');
                $duplicate = RackItem::where('rack_id', $rack->id)
                    ->where('side', $side)
                    ->where('level_number', $level)
                    ->where('product_id', (int) $this->input('product_id'))
                    ->where('id', '!=', $current->id)
                    ->exists();

                if ($duplicate) {
                    $validator->errors()->add('product_id', "Barang ini sudah ada di {$rack->name} · Sisi {$side} · Tingkat {$level}.");
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'rack_id.required' => 'Silakan pilih rak tujuan.',
            'product_id.required' => 'Silakan pilih barang dari Master Produk.',
            'product_id.required_without' => 'Silakan pilih minimal satu barang.',
            'product_ids.required_without' => 'Silakan pilih minimal satu barang.',
            'product_ids.max' => 'Maksimal 200 barang sekali susun.',
            'side.required' => 'Silakan pilih sisi rak (A / B).',
            'level_number.required' => 'Silakan pilih tingkatan rak.',
        ];
    }
}
