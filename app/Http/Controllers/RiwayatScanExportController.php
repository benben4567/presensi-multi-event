<?php

namespace App\Http\Controllers;

use App\Http\Requests\RiwayatScanExportRequest;
use App\Models\Event;
use App\Models\ScanAttempt;
use Generator;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RiwayatScanExportController extends Controller
{
    private const RESULT_LABELS = [
        'accepted' => 'Diterima',
        'warning' => 'Peringatan',
        'rejected' => 'Ditolak',
    ];

    public function __invoke(RiwayatScanExportRequest $request): StreamedResponse
    {
        $event = Event::findOrFail($request->string('event_id')->toString());
        $sessionId = $request->filled('session_id') ? $request->integer('session_id') : null;
        $result = $request->string('result')->toString();
        $search = $request->string('search')->toString();

        $rows = function () use ($event, $sessionId, $result, $search): Generator {
            $attempts = ScanAttempt::query()
                ->with(['eventParticipant.participant', 'session', 'operator'])
                ->forRiwayat($event->id, $sessionId, $result, $search)
                ->lazyById(500);

            foreach ($attempts as $attempt) {
                $participant = $attempt->eventParticipant?->participant;

                yield [
                    'Waktu' => $attempt->scanned_at?->format('d/m/Y H:i:s') ?? '',
                    'Nama' => $participant?->name ?? 'Tidak dikenal',
                    'No HP' => $participant?->phone_e164 ?? '',
                    'Hari' => $attempt->session?->name ?? '',
                    'Hasil' => self::RESULT_LABELS[$attempt->result] ?? $attempt->result,
                    'Keterangan' => $attempt->code?->label() ?? '',
                    'Pesan' => $attempt->message ?? '',
                    'Sumber' => $attempt->source?->value === 'manual' ? 'Manual' : 'QR',
                    'Catatan Manual' => $attempt->manual_note ?? '',
                    'Operator' => $attempt->operator?->name ?? '',
                ];
            }
        };

        $filename = 'riwayat-scan-'.str($event->name)->slug().'.xlsx';

        return (new FastExcel($rows()))->download($filename);
    }
}
