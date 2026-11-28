<?php

namespace App\Models;

use App\Enums\ScanResultCode;
use App\Enums\ScanSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScanAttempt extends Model
{
    /** @use HasFactory<\Database\Factories\ScanAttemptFactory> */
    use HasFactory;

    protected $fillable = [
        'event_id',
        'event_participant_id',
        'session_id',
        'device_uuid',
        'operator_user_id',
        'source',
        'result',
        'code',
        'message',
        'token_fingerprint',
        'manual_note',
        'scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'source' => ScanSource::class,
            'code' => ScanResultCode::class,
            'scanned_at' => 'datetime',
        ];
    }

    /**
     * Filter scan attempts for the Riwayat Scan page and its Excel export.
     */
    public function scopeForRiwayat(Builder $query, string $eventId, ?int $sessionId = null, string $result = '', string $search = ''): void
    {
        $query->where('event_id', $eventId)
            ->when($sessionId, fn (Builder $q) => $q->where('session_id', $sessionId))
            ->when($result !== '', fn (Builder $q) => $q->where('result', $result))
            ->when($search !== '', fn (Builder $q) => $q->whereHas(
                'eventParticipant.participant',
                fn (Builder $p) => $p->where(fn (Builder $w) => $w
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('phone_e164', 'like', "%{$search}%")
                )
            ));
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function eventParticipant(): BelongsTo
    {
        return $this->belongsTo(EventParticipant::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(EventSession::class, 'session_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_user_id');
    }
}
