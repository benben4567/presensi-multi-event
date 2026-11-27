<?php

namespace App\Jobs;

use App\Actions\ImportPesertaAction;
use App\Models\Event;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use romanzipp\QueueMonitor\Traits\IsMonitored;
use Throwable;

class ImportPesertaJob implements ShouldQueue
{
    use IsMonitored, Queueable;

    /**
     * Never retry: a retry would re-run rows that already succeeded.
     */
    public int $tries = 1;

    /**
     * Keep below the queue connection's retry_after (see README).
     */
    public int $timeout = 600;

    public function __construct(
        public string $eventId,
        public string $storedPath,
        public string $importId,
    ) {}

    public static function cacheKey(string $importId): string
    {
        return "import-peserta:{$importId}";
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public static function putState(string $importId, array $state): void
    {
        Cache::put(self::cacheKey($importId), $state, now()->addDay());
    }

    public function handle(ImportPesertaAction $action): void
    {
        $event = Event::findOrFail($this->eventId);

        try {
            $result = $action->execute(
                $event,
                Storage::path($this->storedPath),
                function (int $processed, int $total): void {
                    if ($processed % 10 === 0) {
                        self::putState($this->importId, ['status' => 'processing', 'processed' => $processed, 'total' => $total]);
                    }
                },
            );

            $total = $result['imported'] + $result['skipped'] + $result['errors'];

            self::putState($this->importId, [
                'status' => 'done',
                'processed' => $total,
                'total' => $total,
                'result' => $result,
            ]);
        } finally {
            Storage::delete($this->storedPath);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Storage::delete($this->storedPath);

        self::putState($this->importId, ['status' => 'failed', 'processed' => 0, 'total' => 0]);
    }
}
