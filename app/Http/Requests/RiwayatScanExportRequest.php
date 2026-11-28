<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RiwayatScanExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'event_id' => ['required', 'string', 'exists:events,id'],
            'session_id' => [
                'nullable',
                'integer',
                Rule::exists('event_sessions', 'id')->where('event_id', (string) $this->input('event_id')),
            ],
            'result' => ['nullable', Rule::in(['accepted', 'warning', 'rejected'])],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event_id.required' => 'Pilih event terlebih dahulu sebelum mengunduh riwayat scan.',
            'event_id.exists' => 'Event tidak ditemukan. Muat ulang halaman lalu coba lagi.',
            'session_id.integer' => 'Hari yang dipilih tidak valid.',
            'session_id.exists' => 'Hari yang dipilih bukan milik event ini. Muat ulang halaman lalu coba lagi.',
            'result.in' => 'Filter hasil tidak valid.',
            'search.max' => 'Kata kunci pencarian maksimal 100 karakter.',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('admin.riwayat-scan.index');
    }
}
