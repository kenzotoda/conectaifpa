<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityPresence;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\EventGuest;
use App\Models\EventPresence;
use App\Models\Review;
use App\Models\User;
use App\Notifications\CertificateAvailable;
use App\Services\CertificateIssuer;
use App\Services\CertificateTemplateStore;
use App\Services\SupabaseObjectClient;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualCertificateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->mock(SupabaseObjectClient::class, function ($mock) {
            $mock->shouldReceive('isConfigured')->andReturn(false);
        });
    }

    public function test_manual_participation_reaches_the_account_without_enrolling_or_marking_presence(): void
    {
        Notification::fake();
        [$event, $coordinator] = $this->readyEvent();
        $person = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'name' => 'Ana Presencial',
            'email' => 'ana@example.com',
        ]);
        $other = User::factory()->create([
            'role' => User::ROLE_COORDINATOR,
            'name' => 'Bruno Conta',
            'email' => 'bruno@example.com',
        ]);

        $this->actingAs($coordinator)
            ->get(route('events.certificates.index', $event))
            ->assertOk()
            ->assertSee('Gerar certificado manual')
            ->assertSee('Gerar certificados manuais');

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.manual', $event), [
                'tipo' => Certificate::TYPE_PARTICIPATION,
                'emails' => ['Ana@example.com', 'bruno@example.com', ''],
            ])
            ->assertRedirect()
            ->assertSessionHas('msg');

        $this->assertSame(2, Certificate::query()->where('tipo', Certificate::TYPE_PARTICIPATION)->count());
        $this->assertTrue(
            Certificate::query()->where('user_id', $person->id)->where('tipo', Certificate::TYPE_PARTICIPATION)->exists()
        );
        $this->assertTrue(
            Certificate::query()->where('user_id', $other->id)->where('tipo', Certificate::TYPE_PARTICIPATION)->exists()
        );
        $this->assertTrue(
            Certificate::query()->where('user_id', $person->id)->where('tipo', Certificate::TYPE_PARTICIPATION)->value('emitido_manualmente')
        );
        $this->actingAs($coordinator)
            ->get(route('events.certificates.issued', $event))
            ->assertOk()
            ->assertSee('Emissão')
            ->assertSee('Manual')
            ->assertSee('Ana Presencial');
        $this->assertSame(0, $event->users()->count());
        $this->assertSame(0, EventPresence::query()->where('event_id', $event->id)->count());
        $this->assertSame(0, app(CertificateIssuer::class)->batchParticipation($event->fresh()));
        $this->assertSame(2, Certificate::query()->where('tipo', Certificate::TYPE_PARTICIPATION)->count());

        Notification::assertSentTo($person, CertificateAvailable::class);
        Notification::assertSentTo($other, CertificateAvailable::class);

        $this->actingAs($person)
            ->get(route('certificates.my'))
            ->assertOk()
            ->assertSee('Participação no evento')
            ->assertSee($event->title);

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.manual', $event), [
                'tipo' => Certificate::TYPE_PARTICIPATION,
                'emails' => [$person->email],
            ])
            ->assertRedirect();

        Notification::assertSentToTimes($person, CertificateAvailable::class, 2);
        $this->assertSame(2, Certificate::query()->where('tipo', Certificate::TYPE_PARTICIPATION)->count());
    }

    public function test_manual_activity_reviewer_guest_and_organization_stay_outside_the_normal_lists(): void
    {
        Notification::fake();
        [$event, $coordinator] = $this->readyEvent();
        $activity = Activity::create([
            'event_id' => $event->id,
            'title' => 'Oficina de PHP',
            'type' => Activity::TYPE_WORKSHOP,
            'start_at' => '2026-05-06 10:00:00',
            'end_at' => '2026-05-06 12:00:00',
            'location' => 'Laboratório 2',
            'workload_hours' => 4,
        ]);
        $person = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'name' => 'Lia Conta',
            'email' => 'lia@example.com',
        ]);

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.manual', $event), [
                'tipo' => Certificate::TYPE_ACTIVITY,
                'activity_id' => $activity->id,
                'emails' => [$person->email],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.manual', $event), [
                'tipo' => Certificate::TYPE_REVIEWER,
                'emails' => [$person->email],
            ])
            ->assertRedirect();

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.manual', $event), [
                'tipo' => Certificate::TYPE_GUEST,
                'guest_role' => 'palestrante',
                'emails' => [$person->email],
            ])
            ->assertRedirect();

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.manual', $event), [
                'tipo' => Certificate::TYPE_ORGANIZATION,
                'emails' => [$person->email],
            ])
            ->assertRedirect();

        $this->assertSame(4, Certificate::query()->where('user_id', $person->id)->count());
        $this->assertSame(4, Certificate::query()->where('user_id', $person->id)->where('emitido_manualmente', true)->count());
        $guest = Certificate::query()->where('user_id', $person->id)->where('tipo', Certificate::TYPE_GUEST)->first();
        $this->assertNotNull($guest);
        $this->assertSame('Palestrante', $guest->recipient_role);
        $this->assertNull($guest->event_guest_id);
        $this->assertSame('Organizador', Certificate::query()->where('user_id', $person->id)->where('tipo', Certificate::TYPE_ORGANIZATION)->value('recipient_role'));

        $this->assertSame(0, $event->users()->count());
        $this->assertSame(0, $event->organizers()->count());
        $this->assertSame(0, EventGuest::query()->where('event_id', $event->id)->count());
        $this->assertSame(0, Review::query()->count());
        $this->assertSame(0, ActivityPresence::query()->where('activity_id', $activity->id)->count());
        $this->assertSame(0, app(CertificateIssuer::class)->batchActivity($activity->fresh()));
        $this->assertSame(0, app(CertificateIssuer::class)->batchReviewers($event->fresh()));
        $this->assertSame(0, app(CertificateIssuer::class)->batchGuests($event->fresh()));
        $this->assertSame(0, app(CertificateIssuer::class)->batchOrganization($event->fresh()));

        $this->actingAs($person)
            ->get(route('certificates.my'))
            ->assertOk()
            ->assertSee('Participação em atividade')
            ->assertSee('atuação como avaliador')
            ->assertSee('participação como convidado')
            ->assertSee('participação na organização');

        Notification::assertSentToTimes($person, CertificateAvailable::class, 4);
    }

    public function test_manual_generation_requires_an_existing_account_and_a_finalized_event(): void
    {
        [$event, $coordinator] = $this->readyEvent();
        $outsider = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);

        $this->actingAs($outsider)
            ->post(route('events.certificates.generate.manual', $event), [
                'tipo' => Certificate::TYPE_PARTICIPATION,
                'emails' => [$coordinator->email],
            ])
            ->assertForbidden();

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.manual', $event), [
                'tipo' => Certificate::TYPE_PARTICIPATION,
                'emails' => ['ninguem@example.com'],
            ])
            ->assertSessionHasErrors('emails');

        $this->assertSame(0, Certificate::query()->count());

        $event->forceFill(['finalized_at' => null])->save();

        $this->actingAs($coordinator)
            ->get(route('events.certificates.index', $event))
            ->assertOk()
            ->assertSee('Finalize o evento para gerar certificados manuais.')
            ->assertDontSee('Gerar certificados manuais');

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.manual', $event), [
                'tipo' => Certificate::TYPE_PARTICIPATION,
                'emails' => [$outsider->email],
            ])
            ->assertRedirect()
            ->assertSessionHas('msg', 'Finalize o evento para gerar certificados manuais.');

        $this->assertSame(0, Certificate::query()->count());
    }

    public function test_backfill_marks_legacy_manual_certificates_that_batch_could_not_issue(): void
    {
        [$event, $coordinator] = $this->readyEvent(['finalized_at' => null]);
        $outsider = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'name' => 'Clara Manual',
        ]);
        $enrolled = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'name' => 'Diego Lote',
        ]);
        $event->users()->attach($enrolled->id);
        EventPresence::query()->create([
            'event_id' => $event->id,
            'user_id' => $enrolled->id,
            'presente' => true,
            'presente_presencial' => true,
            'data_marcacao' => now(),
        ]);

        $legacyManual = Certificate::query()->create([
            'user_id' => $outsider->id,
            'tipo' => Certificate::TYPE_PARTICIPATION,
            'event_id' => $event->id,
            'arquivo_pdf' => 'certificates/legacy-manual.pdf',
            'codigo_validacao' => 'LEGACYMANUAL01',
            'data_emissao' => now()->subDay(),
            'emitido_manualmente' => false,
        ]);
        $legacyCoordinator = Certificate::query()->create([
            'user_id' => $coordinator->id,
            'tipo' => Certificate::TYPE_PARTICIPATION,
            'event_id' => $event->id,
            'arquivo_pdf' => 'certificates/legacy-coord.pdf',
            'codigo_validacao' => 'LEGACYCOORD001',
            'data_emissao' => now()->subDay(),
            'emitido_manualmente' => false,
        ]);

        $event->forceFill(['finalized_at' => now()])->save();

        $legacyBatch = Certificate::query()->create([
            'user_id' => $enrolled->id,
            'tipo' => Certificate::TYPE_PARTICIPATION,
            'event_id' => $event->id,
            'arquivo_pdf' => 'certificates/legacy-batch.pdf',
            'codigo_validacao' => 'LEGACYBATCH001',
            'data_emissao' => now(),
            'emitido_manualmente' => false,
        ]);

        app(\App\Services\CertificateManualBackfill::class)->run();

        $this->assertTrue($legacyManual->fresh()->emitido_manualmente);
        $this->assertTrue($legacyCoordinator->fresh()->emitido_manualmente);
        $this->assertFalse($legacyBatch->fresh()->emitido_manualmente);

        $this->actingAs($coordinator)
            ->get(route('events.certificates.issued', $event))
            ->assertOk()
            ->assertSee('Clara Manual')
            ->assertSee('Diego Lote')
            ->assertSee('Manual')
            ->assertSee('Lote');
    }

    public function test_local_flow_unlock_allows_manual_certificates_before_finalization(): void
    {
        Notification::fake();
        [$event, $coordinator] = $this->readyEvent();
        $event->forceFill(['finalized_at' => null])->save();
        $person = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'email' => 'teste@example.com',
        ]);

        $this->app['env'] = 'local';
        config(['app.flow_unlocked' => true]);
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->actingAs($coordinator)
            ->get(route('events.certificates.index', $event))
            ->assertOk()
            ->assertSee('A geração manual está disponível para teste antes da finalização.')
            ->assertSee('Gerar certificados manuais');

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.manual', $event), [
                'tipo' => Certificate::TYPE_PARTICIPATION,
                'emails' => [$person->email],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Certificate::query()->where('user_id', $person->id)->count());
        $this->assertNull($event->fresh()->finalized_at);
        Notification::assertSentTo($person, CertificateAvailable::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: Event, 1: User}
     */
    private function readyEvent(array $overrides = []): array
    {
        $coordinator = User::factory()->create(['role' => User::ROLE_COORDINATOR]);
        $start = now()->addMonth()->startOfDay();

        $event = Event::create(array_merge([
            'user_id' => $coordinator->id,
            'title' => 'Semana de Tecnologia',
            'category' => 'Tecnologia',
            'event_type' => 'Congresso',
            'modality' => 'Presencial',
            'natureza' => 'cientifico',
            'abrangencia' => 'nacional',
            'periodicidade' => 'unico',
            'acesso' => Event::ACCESS_FREE,
            'capacity' => 20,
            'internal_capacity' => 10,
            'external_capacity' => 10,
            'description' => 'Descricao do evento de teste.',
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '18:00:00',
            'campus' => Event::FIXED_CAMPUS,
            'building' => Event::FIXED_BUILDING,
            'venue' => Event::FIXED_VENUE,
            'address' => Event::FIXED_ADDRESS,
            'image' => 'teste.png',
            'coordinator_name' => 'Coordenacao',
            'coordinator_email' => 'coord@example.com',
            'datetime_registration' => $start->copy()->setTime(9, 0),
            'accepts_submissions' => false,
            'certificate_total_hours' => 20,
            'certificate_reviewer_hours' => 12,
            'certificate_guest_hours' => 8,
            'certificate_organization_hours' => 16,
            'finalized_at' => now(),
        ], $overrides));

        app(CertificateTemplateStore::class)->attachLocalFixture($event);

        return [$event, $coordinator];
    }
}
