<div>
    <x-ui.header title="Riwayat Scan">
        @if($eventId)
            <x-slot:actions>
                <x-ui.button
                    href="{{ route('admin.riwayat-scan.export', array_filter(['event_id' => $eventId, 'session_id' => $sessionId, 'result' => $result, 'search' => $search])) }}"
                    variant="primary"
                >
                    <x-tabler-file-spreadsheet class="w-4 h-4" />
                    Unduh Excel
                </x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.header>

    @if(session('errors')?->any())
        <x-ui.alert type="error" class="mb-4">{{ session('errors')->first() }}</x-ui.alert>
    @endif

    {{-- ── Filter ─────────────────────────────────────────────────────── --}}
    <div class="mb-4 flex flex-wrap gap-3">
        <div class="w-56">
            <x-ui.select wire:model.live="eventId">
                <option value="">— Pilih Event —</option>
                @foreach($events as $ev)
                    <option value="{{ $ev->id }}">{{ $ev->name }}</option>
                @endforeach
            </x-ui.select>
        </div>

        @if($eventId)
            <div class="w-56">
                <x-ui.select wire:model.live="sessionId">
                    <option value="">— Semua Hari —</option>
                    @foreach($sessions as $ses)
                        <option value="{{ $ses->id }}">{{ $ses->name }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="w-48">
                <x-ui.select wire:model.live="result">
                    <option value="">Semua Hasil</option>
                    <option value="accepted">Diterima</option>
                    <option value="warning">Peringatan</option>
                    <option value="rejected">Ditolak</option>
                </x-ui.select>
            </div>
            <div class="w-56">
                <x-ui.input
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama atau nomor HP..."
                />
            </div>
        @endif
    </div>

    @if(!$eventId)
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-6">
            Pilih event untuk melihat riwayat scan (diterima, peringatan, dan ditolak).
        </p>
    @else
        {{-- ── Ringkasan ──────────────────────────────────────────────── --}}
        <div class="mb-4 flex flex-wrap gap-2 text-sm">
            <x-ui.badge color="green">Diterima: {{ $totals['accepted'] ?? 0 }}</x-ui.badge>
            <x-ui.badge color="yellow">Peringatan: {{ $totals['warning'] ?? 0 }}</x-ui.badge>
            <x-ui.badge color="red">Ditolak: {{ $totals['rejected'] ?? 0 }}</x-ui.badge>
        </div>

        {{-- ── Table ──────────────────────────────────────────────────── --}}
        <x-ui.table>
            <thead class="bg-gray-50 dark:bg-gray-700 text-xs uppercase text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-4 py-3">Waktu</th>
                    <th class="px-4 py-3">Peserta</th>
                    <th class="px-4 py-3">Hari</th>
                    <th class="px-4 py-3">Hasil</th>
                    <th class="px-4 py-3">Keterangan</th>
                    <th class="px-4 py-3">Sumber</th>
                    <th class="px-4 py-3">Operator</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($attempts as $attempt)
                    <tr class="bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700/50">
                        <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300 tabular-nums">
                            {{ $attempt->scanned_at?->format('d/m/Y H:i:s') ?? '—' }}
                        </td>
                        <td class="px-4 py-3">
                            @if($attempt->eventParticipant?->participant)
                                <p class="font-medium text-gray-800 dark:text-white">
                                    {{ $attempt->eventParticipant->participant->name }}
                                </p>
                                <p class="text-xs text-gray-400 dark:text-gray-500">
                                    {{ $attempt->eventParticipant->participant->phone_e164 ?? '' }}
                                </p>
                            @else
                                <p class="italic text-gray-400 dark:text-gray-500">Tidak dikenal</p>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                            {{ $attempt->session?->name ?? '—' }}
                        </td>
                        <td class="px-4 py-3">
                            @switch($attempt->result)
                                @case('accepted')
                                    <x-ui.badge color="green">Diterima</x-ui.badge>
                                    @break
                                @case('warning')
                                    <x-ui.badge color="yellow">Peringatan</x-ui.badge>
                                    @break
                                @default
                                    <x-ui.badge color="red">Ditolak</x-ui.badge>
                            @endswitch
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                            <p>{{ $attempt->code?->label() ?? '—' }}</p>
                            @if($attempt->manual_note)
                                <p class="text-xs text-gray-400 dark:text-gray-500">Catatan: {{ $attempt->manual_note }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                            {{ $attempt->source === \App\Enums\ScanSource::Manual ? 'Manual' : 'QR' }}
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                            {{ $attempt->operator?->name ?? '—' }}
                        </td>
                    </tr>
                @empty
                    <x-ui.table-empty message="Belum ada riwayat scan." :colspan="7" />
                @endforelse
            </tbody>
        </x-ui.table>

        <x-ui.pagination :paginator="$attempts" />
    @endif
</div>
