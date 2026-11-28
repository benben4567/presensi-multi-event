<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LaporanExportRequest extends FormRequest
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
                'required',
                'integer',
                Rule::exists('event_sessions', 'id')->where('event_id', (string) $this->input('event_id')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event_id.required' => 'Pilih event terlebih dahulu sebelum mengunduh laporan.',
            'event_id.exists' => 'Event tidak ditemukan. Muat ulang halaman lalu coba lagi.',
            'session_id.required' => 'Pilih hari terlebih dahulu sebelum mengunduh laporan.',
            'session_id.integer' => 'Hari yang dipilih tidak valid.',
            'session_id.exists' => 'Hari yang dipilih bukan milik event ini. Muat ulang halaman lalu coba lagi.',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('admin.laporan.index');
    }
}
