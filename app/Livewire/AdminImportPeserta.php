<?php

namespace App\Livewire;

use App\Jobs\ImportPesertaJob;
use App\Models\Event;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.admin')]
#[Title('Impor Peserta')]
class AdminImportPeserta extends Component
{
    use WithFileUploads;

    public string $eventId;

    #[Validate(['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'])]
    public mixed $file = null;

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    public ?string $importId = null;

    public function import(): void
    {
        if ($this->importId !== null) {
            return;
        }

        $this->validate();

        $event = Event::findOrFail($this->eventId);
        $importId = (string) Str::uuid();
        $extension = strtolower($this->file->getClientOriginalExtension());
        $storedPath = $this->file->storeAs('imports', "{$importId}.{$extension}");

        ImportPesertaJob::putState($importId, ['status' => 'queued', 'processed' => 0, 'total' => 0]);
        ImportPesertaJob::dispatch($event->id, $storedPath, $importId);

        $this->importId = $importId;
        $this->result = null;
        $this->file = null;

        $this->checkProgress();
    }

    public function checkProgress(): void
    {
        if ($this->importId === null) {
            return;
        }

        $state = Cache::get(ImportPesertaJob::cacheKey($this->importId));

        if (($state['status'] ?? null) === 'done') {
            $this->result = $state['result'];
            $this->importId = null;

            $this->dispatch('toast',
                message: "Impor selesai: {$this->result['imported']} ditambahkan, {$this->result['skipped']} dilewati, {$this->result['errors']} error.",
                type: $this->result['errors'] > 0 ? 'warning' : 'success',
            );
        } elseif ($state === null || $state['status'] === 'failed') {
            $this->importId = null;

            $this->dispatch('toast',
                message: 'Impor gagal diproses. Cek daftar peserta sebelum mengunggah ulang.',
                type: 'error',
            );
        }
    }

    public function render(): \Illuminate\View\View
    {
        $event = Event::findOrFail($this->eventId);
        $progress = $this->importId ? Cache::get(ImportPesertaJob::cacheKey($this->importId)) : null;

        return view('livewire.admin-import-peserta', compact('event', 'progress'));
    }
}
