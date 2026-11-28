<?php

namespace Tests\Feature;

use App\Livewire\AdminRiwayatScan;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventSession;
use App\Models\Participant;
use App\Models\ScanAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminRiwayatScanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Event $event;

    private EventSession $session;

    private EventParticipant $enrollment;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'operator', 'guard_name' => 'web']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $this->operator = User::factory()->create();
        $this->operator->assignRole('operator');

        $this->event = Event::factory()->open()->create();
        $this->session = EventSession::factory()->for($this->event)->create();
        $this->enrollment = EventParticipant::factory()
            ->for($this->event)
            ->for(Participant::factory()->state(['name' => 'Budi Santoso']))
            ->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function attempt(string $state = '', array $attributes = []): ScanAttempt
    {
        $factory = ScanAttempt::factory();

        if ($state !== '') {
            $factory = $factory->{$state}();
        }

        return $factory->create(array_merge([
            'event_id' => $this->event->id,
            'session_id' => $this->session->id,
            'event_participant_id' => $this->enrollment->id,
        ], $attributes));
    }

    // ── Access control ──────────────────────────────────────────────────────

    #[Test]
    public function admin_can_access_riwayat_scan_page(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.riwayat-scan.index'))
            ->assertOk()
            ->assertSee('Riwayat Scan');
    }

    #[Test]
    public function guest_cannot_access_riwayat_scan_page(): void
    {
        $this->get(route('admin.riwayat-scan.index'))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function operator_cannot_access_riwayat_scan_page(): void
    {
        $this->actingAs($this->operator)
            ->get(route('admin.riwayat-scan.index'))
            ->assertForbidden();
    }

    // ── Listing & filters ───────────────────────────────────────────────────

    #[Test]
    public function shows_instruction_until_event_selected(): void
    {
        $this->attempt('rejected');

        Livewire::actingAs($this->admin)
            ->test(AdminRiwayatScan::class)
            ->assertSee('Pilih event untuk melihat riwayat scan')
            ->assertDontSee('Budi Santoso');
    }

    #[Test]
    public function lists_accepted_warning_and_rejected_attempts_with_totals(): void
    {
        $this->attempt();
        $this->attempt('warning');
        $this->attempt('rejected');
        $this->attempt('rejected');

        Livewire::actingAs($this->admin)
            ->test(AdminRiwayatScan::class)
            ->set('eventId', $this->event->id)
            ->assertSee('Budi Santoso')
            ->assertSee('Diterima: 1')
            ->assertSee('Peringatan: 1')
            ->assertSee('Ditolak: 2')
            ->assertSee('Duplikat check-in')
            ->assertSee('Token kedaluwarsa');
    }

    #[Test]
    public function filters_by_result(): void
    {
        $this->attempt('warning');
        $this->attempt('rejected');

        Livewire::actingAs($this->admin)
            ->test(AdminRiwayatScan::class)
            ->set('eventId', $this->event->id)
            ->set('result', 'rejected')
            ->assertSee('Token kedaluwarsa')
            ->assertDontSee('Duplikat check-in');
    }

    #[Test]
    public function filters_by_session(): void
    {
        $otherSession = EventSession::factory()->for($this->event)->create();
        $this->attempt('warning');
        $this->attempt('rejected', ['session_id' => $otherSession->id]);

        Livewire::actingAs($this->admin)
            ->test(AdminRiwayatScan::class)
            ->set('eventId', $this->event->id)
            ->set('sessionId', $otherSession->id)
            ->assertSee('Token kedaluwarsa')
            ->assertDontSee('Duplikat check-in');
    }

    #[Test]
    public function filters_by_participant_name(): void
    {
        $other = EventParticipant::factory()
            ->for($this->event)
            ->for(Participant::factory()->state(['name' => 'Siti Aminah']))
            ->create();
        $this->attempt();
        $this->attempt('rejected', ['event_participant_id' => $other->id]);

        Livewire::actingAs($this->admin)
            ->test(AdminRiwayatScan::class)
            ->set('eventId', $this->event->id)
            ->set('search', 'Siti')
            ->assertSee('Siti Aminah')
            ->assertDontSee('Budi Santoso');
    }

    #[Test]
    public function excludes_attempts_from_other_events(): void
    {
        $this->attempt('rejected', ['event_id' => Event::factory()->create()->id]);

        Livewire::actingAs($this->admin)
            ->test(AdminRiwayatScan::class)
            ->set('eventId', $this->event->id)
            ->assertSee('Belum ada riwayat scan.')
            ->assertSee('Ditolak: 0');
    }

    #[Test]
    public function unknown_token_attempt_shows_tidak_dikenal(): void
    {
        $this->attempt('rejected', ['event_participant_id' => null, 'session_id' => null]);

        Livewire::actingAs($this->admin)
            ->test(AdminRiwayatScan::class)
            ->set('eventId', $this->event->id)
            ->assertSee('Tidak dikenal');
    }

    // ── Export ──────────────────────────────────────────────────────────────

    #[Test]
    public function export_returns_excel_file(): void
    {
        $this->attempt('rejected');

        $this->actingAs($this->admin)
            ->get(route('admin.riwayat-scan.export', ['event_id' => $this->event->id, 'result' => 'rejected']))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=riwayat-scan-'.str($this->event->name)->slug().'.xlsx');
    }

    #[Test]
    public function export_button_link_keeps_all_filter_params(): void
    {
        Livewire::actingAs($this->admin)
            ->test(AdminRiwayatScan::class)
            ->set('eventId', $this->event->id)
            ->set('sessionId', $this->session->id)
            ->set('result', 'rejected')
            ->assertSeeHtml('&amp;session_id='.$this->session->id.'&amp;result=rejected"')
            ->assertDontSeeHtml('&amp;amp;');
    }

    #[Test]
    public function export_requires_event(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.riwayat-scan.export'))
            ->assertRedirect(route('admin.riwayat-scan.index'))
            ->assertSessionHasErrors('event_id');
    }

    #[Test]
    public function export_rejects_session_from_another_event(): void
    {
        $foreignSession = EventSession::factory()->for(Event::factory())->create();

        $this->actingAs($this->admin)
            ->get(route('admin.riwayat-scan.export', ['event_id' => $this->event->id, 'session_id' => $foreignSession->id]))
            ->assertRedirect(route('admin.riwayat-scan.index'))
            ->assertSessionHasErrors('session_id');
    }

    #[Test]
    public function export_rejects_invalid_result_filter(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.riwayat-scan.export', ['event_id' => $this->event->id, 'result' => 'bogus']))
            ->assertSessionHasErrors('result');
    }

    #[Test]
    public function operator_cannot_download_export(): void
    {
        $this->actingAs($this->operator)
            ->get(route('admin.riwayat-scan.export', ['event_id' => $this->event->id]))
            ->assertForbidden();
    }

    #[Test]
    public function export_validation_error_is_shown_on_page(): void
    {
        $this->actingAs($this->admin)
            ->followingRedirects()
            ->get(route('admin.riwayat-scan.export'))
            ->assertSee('Pilih event terlebih dahulu sebelum mengunduh riwayat scan.');
    }
}
