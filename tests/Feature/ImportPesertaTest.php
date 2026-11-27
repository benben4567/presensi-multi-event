<?php

namespace Tests\Feature;

use App\Actions\ImportPesertaAction;
use App\Jobs\ImportPesertaJob;
use App\Livewire\AdminImportPeserta;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Invitation;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ImportPesertaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->event = Event::factory()->create();
    }

    // ── ImportPesertaAction unit tests ─────────────────────────────────────

    #[Test]
    public function action_imports_valid_rows(): void
    {
        $csv = "nama,no_hp\nBudi Santoso,08123456789\nAni Rahayu,08987654321\n";
        $path = $this->writeTempCsv($csv);

        $action = new ImportPesertaAction;
        $result = $action->execute($this->event, $path);

        $this->assertEquals(2, $result['imported']);
        $this->assertEquals(0, $result['skipped']);
        $this->assertEquals(0, $result['errors']);
        $this->assertCount(2, Participant::all());
        $this->assertCount(2, EventParticipant::all());
        $this->assertCount(2, Invitation::all());
    }

    #[Test]
    public function action_normalizes_phone_to_e164(): void
    {
        $csv = "nama,no_hp\nBudi,08123456789\n";
        $path = $this->writeTempCsv($csv);

        (new ImportPesertaAction)->execute($this->event, $path);

        $this->assertDatabaseHas('participants', ['phone_e164' => '+628123456789']);
    }

    #[Test]
    public function action_skips_invalid_phone(): void
    {
        $csv = "nama,no_hp\nBudi,INVALID_PHONE\n";
        $path = $this->writeTempCsv($csv);

        $result = (new ImportPesertaAction)->execute($this->event, $path);

        $this->assertEquals(0, $result['imported']);
        $this->assertEquals(1, $result['errors']);
        $this->assertCount(1, $result['error_rows']);
        $this->assertStringContainsString('tidak valid', $result['error_rows'][0]['alasan']);
    }

    #[Test]
    public function action_skips_empty_phone(): void
    {
        $csv = "nama,no_hp\nBudi,\n";
        $path = $this->writeTempCsv($csv);

        $result = (new ImportPesertaAction)->execute($this->event, $path);

        $this->assertEquals(0, $result['imported']);
        $this->assertEquals(1, $result['errors']);
    }

    #[Test]
    public function action_skips_duplicate_in_same_event(): void
    {
        $csv = "nama,no_hp\nBudi,08123456789\nBudi Duplikat,08123456789\n";
        $path = $this->writeTempCsv($csv);

        $result = (new ImportPesertaAction)->execute($this->event, $path);

        $this->assertEquals(1, $result['imported']);
        $this->assertEquals(1, $result['skipped']);
        $this->assertCount(1, EventParticipant::all());
    }

    #[Test]
    public function action_allows_same_participant_in_different_events(): void
    {
        $event2 = Event::factory()->create();
        $csv = "nama,no_hp\nBudi,08123456789\n";
        $path = $this->writeTempCsv($csv);

        (new ImportPesertaAction)->execute($this->event, $path);

        $path2 = $this->writeTempCsv($csv);
        $result2 = (new ImportPesertaAction)->execute($event2, $path2);

        $this->assertEquals(1, $result2['imported']);
        $this->assertCount(1, Participant::all());
        $this->assertCount(2, EventParticipant::all());
    }

    #[Test]
    public function action_creates_invitation_with_token(): void
    {
        $csv = "nama,no_hp\nBudi,08123456789\n";
        $path = $this->writeTempCsv($csv);

        (new ImportPesertaAction)->execute($this->event, $path);

        $invitation = Invitation::first();
        $this->assertNotNull($invitation);
        $this->assertNotNull($invitation->token);
        $this->assertNotNull($invitation->token_hash);
        $this->assertEquals(hash('sha256', $invitation->token), $invitation->token_hash);
        $this->assertEquals($this->event->end_at->toDateTimeString(), $invitation->expires_at->toDateTimeString());
    }

    #[Test]
    public function action_stores_extra_columns_as_meta(): void
    {
        $csv = "nama,no_hp,unit,jabatan\nBudi,08123456789,IT,Manager\n";
        $path = $this->writeTempCsv($csv);

        (new ImportPesertaAction)->execute($this->event, $path);

        $participant = Participant::first();
        $this->assertEquals('IT', $participant->meta['unit']);
        $this->assertEquals('Manager', $participant->meta['jabatan']);
    }

    #[Test]
    public function action_skips_row_with_empty_name(): void
    {
        $csv = "nama,no_hp\n,08123456789\n";
        $path = $this->writeTempCsv($csv);

        $result = (new ImportPesertaAction)->execute($this->event, $path);

        $this->assertEquals(0, $result['imported']);
        $this->assertEquals(1, $result['errors']);
    }

    #[Test]
    public function reimport_updates_meta_for_already_enrolled_participant(): void
    {
        $csv1 = "nama,no_hp\nBudi,08123456789\n";
        (new ImportPesertaAction)->execute($this->event, $this->writeTempCsv($csv1));

        $csv2 = "nama,no_hp,jabatan\nBudi,08123456789,Manager\n";
        $result = (new ImportPesertaAction)->execute($this->event, $this->writeTempCsv($csv2));

        $this->assertEquals(1, $result['skipped']);
        $this->assertEquals('Manager', Participant::first()->meta['jabatan']);
    }

    #[Test]
    public function reimport_updates_meta_for_existing_participant_not_yet_enrolled(): void
    {
        $event2 = Event::factory()->create();

        $csv1 = "nama,no_hp\nBudi,08123456789\n";
        (new ImportPesertaAction)->execute($this->event, $this->writeTempCsv($csv1));

        $csv2 = "nama,no_hp,unit\nBudi,08123456789,IT\n";
        $result = (new ImportPesertaAction)->execute($event2, $this->writeTempCsv($csv2));

        $this->assertEquals(1, $result['imported']);
        $this->assertEquals('IT', Participant::first()->meta['unit']);
    }

    #[Test]
    public function action_stores_valid_email(): void
    {
        $csv = "nama,no_hp,email\nBudi,08123456789,budi@example.com\n";
        $path = $this->writeTempCsv($csv);

        (new ImportPesertaAction)->execute($this->event, $path);

        $this->assertDatabaseHas('participants', ['email' => 'budi@example.com']);
    }

    #[Test]
    public function action_allows_missing_email(): void
    {
        $csv = "nama,no_hp\nBudi,08123456789\n";
        $path = $this->writeTempCsv($csv);

        $result = (new ImportPesertaAction)->execute($this->event, $path);

        $this->assertEquals(1, $result['imported']);
        $this->assertNull(Participant::first()->email);
    }

    #[Test]
    public function action_errors_on_invalid_email(): void
    {
        $csv = "nama,no_hp,email\nBudi,08123456789,bukan-email\n";
        $path = $this->writeTempCsv($csv);

        $result = (new ImportPesertaAction)->execute($this->event, $path);

        $this->assertEquals(0, $result['imported']);
        $this->assertEquals(1, $result['errors']);
        $this->assertStringContainsString('Email tidak valid', $result['error_rows'][0]['alasan']);
    }

    #[Test]
    public function reimport_updates_email_for_already_enrolled_participant(): void
    {
        $csv1 = "nama,no_hp\nBudi,08123456789\n";
        (new ImportPesertaAction)->execute($this->event, $this->writeTempCsv($csv1));

        $csv2 = "nama,no_hp,email\nBudi,08123456789,budi@example.com\n";
        (new ImportPesertaAction)->execute($this->event, $this->writeTempCsv($csv2));

        $this->assertEquals('budi@example.com', Participant::first()->email);
    }

    // ── Livewire component ─────────────────────────────────────────────────

    #[Test]
    public function import_component_renders(): void
    {
        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\AdminImportPeserta::class, ['event' => $this->event])
            ->assertOk();
    }

    #[Test]
    public function import_component_requires_file(): void
    {
        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\AdminImportPeserta::class, ['event' => $this->event])
            ->call('import')
            ->assertHasErrors(['file']);
    }

    #[Test]
    public function import_component_shows_result_after_action(): void
    {
        // Test the action result shape that the component will display.
        $csv = "nama,no_hp\nBudi Santoso,08123456789\n";
        $path = $this->writeTempCsv($csv);
        $result = (new ImportPesertaAction)->execute($this->event, $path);

        $this->assertEquals(1, $result['imported']);
        $this->assertArrayHasKey('skipped', $result);
        $this->assertArrayHasKey('errors', $result);
        $this->assertArrayHasKey('error_rows', $result);
        $this->assertArrayHasKey('skipped_rows', $result);
    }

    #[Test]
    public function import_component_queues_job_and_shows_progress(): void
    {
        Storage::fake('local');
        Queue::fake();

        $file = UploadedFile::fake()->createWithContent('peserta.csv', "nama,no_hp\nBudi,08123456789\n");

        $component = Livewire::actingAs($this->admin)
            ->test(AdminImportPeserta::class, ['event' => $this->event])
            ->set('file', $file)
            ->call('import')
            ->assertHasNoErrors()
            ->assertSee('Menunggu antrean...');

        $importId = $component->get('importId');
        $this->assertNotNull($importId);

        Queue::assertPushed(ImportPesertaJob::class, function (ImportPesertaJob $job) use ($importId): bool {
            Storage::disk('local')->assertExists($job->storedPath);

            return $job->eventId === $this->event->id && $job->importId === $importId;
        });

        $this->assertCount(0, Participant::all());
    }

    #[Test]
    public function import_component_shows_result_when_job_finishes(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent('peserta.csv', "nama,no_hp\nBudi,08123456789\nAni,08987654321\nX,INVALID\n");

        Livewire::actingAs($this->admin)
            ->test(AdminImportPeserta::class, ['event' => $this->event])
            ->set('file', $file)
            ->call('import')
            ->assertSet('importId', null)
            ->assertSet('result.imported', 2)
            ->assertSet('result.errors', 1)
            ->assertDispatched('toast')
            ->assertSee('Hasil Impor');

        $this->assertCount(2, EventParticipant::all());
        $this->assertCount(2, Invitation::all());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    #[Test]
    public function import_component_ignores_new_import_while_one_is_running(): void
    {
        Queue::fake();

        ImportPesertaJob::putState('running-id', ['status' => 'processing', 'processed' => 10, 'total' => 315]);

        Livewire::actingAs($this->admin)
            ->test(AdminImportPeserta::class, ['event' => $this->event])
            ->set('importId', 'running-id')
            ->call('import')
            ->assertSet('importId', 'running-id')
            ->assertSee('10 / 315 baris (3%)');

        Queue::assertNothingPushed();
    }

    #[Test]
    public function import_component_reports_failed_job(): void
    {
        ImportPesertaJob::putState('failed-id', ['status' => 'failed', 'processed' => 0, 'total' => 0]);

        Livewire::actingAs($this->admin)
            ->test(AdminImportPeserta::class, ['event' => $this->event])
            ->set('importId', 'failed-id')
            ->call('checkProgress')
            ->assertSet('importId', null)
            ->assertSet('result', null)
            ->assertDispatched('toast', type: 'error');
    }

    #[Test]
    public function job_failure_marks_state_failed_and_deletes_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('imports/x.csv', 'nama,no_hp');

        (new ImportPesertaJob($this->event->id, 'imports/x.csv', 'job-id'))->failed(new \RuntimeException('boom'));

        $this->assertSame('failed', Cache::get(ImportPesertaJob::cacheKey('job-id'))['status']);
        Storage::disk('local')->assertMissing('imports/x.csv');
    }

    #[Test]
    public function action_reports_progress(): void
    {
        $path = $this->writeTempCsv("nama,no_hp\nBudi,08123456789\nAni,08987654321\n");
        $calls = [];

        (new ImportPesertaAction)->execute($this->event, $path, function (int $processed, int $total) use (&$calls): void {
            $calls[] = [$processed, $total];
        });

        $this->assertSame([[0, 2], [1, 2], [2, 2]], $calls);
    }

    // ── QR route ───────────────────────────────────────────────────────────

    #[Test]
    public function qr_route_returns_svg_for_valid_enrollment(): void
    {
        $csv = "nama,no_hp\nBudi,08123456789\n";
        $path = $this->writeTempCsv($csv);
        (new ImportPesertaAction)->execute($this->event, $path);

        $enrollment = EventParticipant::first();

        $this->actingAs($this->admin)
            ->get(route('admin.events.participants.qr', [$this->event, $enrollment]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
    }

    // ── Helper ─────────────────────────────────────────────────────────────

    private function writeTempCsv(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'import_test_').'.csv';
        file_put_contents($path, $content);

        return $path;
    }
}
