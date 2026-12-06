<?php

namespace App\Http\Requests;

use App\Models\Letter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(Letter::TYPES))],
            'letter_number' => ['required', 'string', 'max:120'],
            'letter_date' => ['required', 'date'],
            'received_or_sent_date' => ['nullable', 'date'],
            'sender_or_recipient' => ['required', 'string', 'max:200'],
            'subject' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(Letter::CATEGORIES)],
            'follow_up_status' => ['nullable', Rule::in(Letter::FOLLOW_UP_STATUSES)],
            'disposition_notes' => ['nullable', 'string', 'max:2000'],
            'existing_attachments' => ['nullable', 'array', 'max:2'],
            'existing_attachments.*' => ['string'],
            'pdf_files' => ['nullable', 'array', 'max:2'],
            'pdf_files.*' => ['file', 'mimes:pdf', 'max:5120'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $keptCount = count((array) $this->input('existing_attachments', []));
            $uploadedCount = count($this->file('pdf_files', []));

            if (($keptCount + $uploadedCount) > 2) {
                $validator->errors()->add('pdf_files', 'Maksimal 2 file PDF lampiran per surat (gabungan lampiran lama dan baru).');
            }
        });
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Jenis surat wajib dipilih.',
            'letter_number.required' => 'Nomor surat asli wajib diisi.',
            'letter_date.required' => 'Tanggal surat wajib diisi.',
            'sender_or_recipient.required' => 'Nama instansi pengirim/tujuan wajib diisi.',
            'subject.required' => 'Perihal / ringkasan isi surat wajib diisi.',
            'category.required' => 'Kategori surat wajib dipilih.',
            'pdf_files.max' => 'Maksimal 2 file PDF yang dapat diunggah per surat.',
            'pdf_files.*.mimes' => 'Lampiran harus berupa file PDF (.pdf).',
            'pdf_files.*.max' => 'Ukuran masing-masing file PDF maksimal 5 MB (5120 KB).',
        ];
    }
}
