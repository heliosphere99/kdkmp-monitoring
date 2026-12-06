<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isUpdate = $this->isMethod('PUT') || $this->isMethod('PATCH');

        return [
            'product_id' => 'required|exists:products,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'kode_batch' => 'nullable|string|max:80',
            'qty' => 'required|integer|min:1',
            'qty_sisa' => $isUpdate ? 'required|integer|min:0|lte:qty' : 'nullable|integer|min:0',
            'tanpa_kadaluarsa' => 'nullable|boolean',
            'expired_date' => 'required_unless:tanpa_kadaluarsa,1|nullable|date',
            'notes' => 'nullable|string|max:500',
        ];
    }

    public function attributes(): array
    {
        return [
            'product_id' => 'Produk / Barang',
            'supplier_id' => 'Penyalur / Supplier',
            'kode_batch' => 'Kode Batch / Lot',
            'qty' => 'Jumlah Stok Batch',
            'qty_sisa' => 'Sisa Stok Batch',
            'expired_date' => 'Tanggal Kedaluwarsa',
            'notes' => 'Keterangan',
        ];
    }
}
