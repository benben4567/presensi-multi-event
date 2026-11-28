<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceAction;
use App\Http\Requests\LaporanExportRequest;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventSession;
use Generator;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanExportController extends Controller
{
    public function __invoke(LaporanExportRequest $request): StreamedResponse
    {
        $event = Event::findOrFail($request->string('event_id')->toString());
        $session = EventSession::findOrFail($request->integer('session_id'));

        $rows = function () use ($event, $session): Generator {
            $enrollments = EventParticipant::query()
                ->with([
                    'participant',
                    'attendanceLogs' => fn ($q) => $q->where('session_id', $session->id),
                ])
                ->where('event_id', $event->id)
                ->lazyById(500);

            foreach ($enrollments as $enrollment) {
                $checkIn = $enrollment->attendanceLogs->firstWhere('action', AttendanceAction::CheckIn)?->scanned_at;
                $checkOut = $enrollment->attendanceLogs->firstWhere('action', AttendanceAction::CheckOut)?->scanned_at;

                yield [
                    'Nama' => $enrollment->participant->name,
                    'No HP' => $enrollment->participant->phone_e164 ?? '',
                    'Check-In' => $checkIn?->format('d/m/Y H:i:s') ?? '',
                    'Check-Out' => $checkOut?->format('d/m/Y H:i:s') ?? '',
                    'Status' => $checkIn ? 'Hadir' : 'Tidak Hadir',
                ];
            }
        };

        $filename = 'laporan-presensi-'.str($event->name)->slug().'-'.str($session->name)->slug().'.xlsx';

        return (new FastExcel($rows()))->download($filename);
    }
}
