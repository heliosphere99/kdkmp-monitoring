<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveStbShareRequest extends FormRequest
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
            'expiry_preset' => ['required', 'in:1,3,7,30,custom_days,custom_date,unlimited'],
            'custom_days' => ['nullable', 'required_if:expiry_preset,custom_days', 'integer', 'min:1', 'max:3650'],
            'custom_expires_at' => ['nullable', 'required_if:expiry_preset,custom_date', 'date'],
            'show_notes' => ['nullable', 'boolean'],
            'logo_mode' => ['required', 'in:logo_1,logo_2,both'],
            'action_mode' => ['nullable', 'in:save,regenerate'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('expiry_preset') !== 'custom_date') {
                return;
            }

            $raw = trim((string) $this->input('custom_expires_at', ''));
            if ($raw === '') {
                return;
            }

            try {
                $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
                $target = Carbon::parse($raw, $tz);
                if ($target->lessThanOrEqualTo(now($tz))) {
                    $validator->errors()->add('custom_expires_at', 'Tanggal & jam berakhir link harus lebih dari waktu saat ini.');
                }
            } catch (\Throwable) {
                $validator->errors()->add('custom_expires_at', 'Format tanggal berakhir link tidak valid.');
            }
        });
    }
}
