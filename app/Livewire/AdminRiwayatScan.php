<?php

namespace App\Livewire;

use App\Models\Event;
use App\Models\ScanAttempt;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('Riwayat Scan')]
class AdminRiwayatScan extends Component
{
    use WithPagination;

    public ?string $eventId = null;

    public ?int $sessionId = null;

    public string $result = '';

    public string $search = '';

    public function updatedEventId(): void
    {
        $this->sessionId = null;
        $this->resetPage();
    }

    public function updatedSessionId(): void
    {
        $this->resetPage();
    }

    public function updatedResult(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): \Illuminate\View\View
    {
        $events = Event::orderByDesc('start_at')->get(['id', 'name']);

        $sessions = $this->eventId
            ? Event::find($this->eventId)?->sessions()->orderBy('start_at')->get(['id', 'name'])
            : collect();

        $attempts = collect();
        $totals = collect();

        if ($this->eventId) {
            $totals = ScanAttempt::query()
                ->forRiwayat($this->eventId, $this->sessionId, '', $this->search)
                ->selectRaw('result, COUNT(*) as total')
                ->groupBy('result')
                ->pluck('total', 'result');

            $attempts = ScanAttempt::query()
                ->with(['eventParticipant.participant', 'session', 'operator'])
                ->forRiwayat($this->eventId, $this->sessionId, $this->result, $this->search)
                ->orderByDesc('scanned_at')
                ->paginate(25);
        }

        return view('livewire.admin-riwayat-scan', compact('events', 'sessions', 'attempts', 'totals'));
    }
}
