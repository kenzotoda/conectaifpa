<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Event;
use App\Models\EventGuest;
use App\Models\Review;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkAuthor;
use App\Services\CertificateCanvas;
use App\Services\CertificateIssuer;
use App\Services\CertificateTemplateStore;
use App\Services\SupabaseObjectClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OptionalCertificateTest extends TestCase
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

    public function test_role_certificates_are_issued_without_an_opt_in(): void
    {
        [$event, $coordinator] = $this->readyEvent();
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER, 'name' => 'Eva Avaliadora']);
        $this->submittedReview($event, $reviewer);

        $this->actingAs($coordinator)
            ->get(route('events.certificates.index', $event))
            ->assertOk()
            ->assertDontSee('Certificados opcionais')
            ->assertDontSee('Salvar cargas horárias')
            ->assertDontSee('Gerar certificados de coautor')
            ->assertSee('Avaliador, convidado e organização')
            ->assertSee('Informe a carga horária do certificado de avaliador na edição do evento.');

        $event->forceFill(['finalized_at' => null])->save();

        $this->actingAs($coordinator)
            ->put('/events/update/'.$event->id, [
                'title' => $event->title,
                'category' => $event->category,
                'modality' => $event->modality,
                'event_type' => $event->event_type,
                'natureza' => $event->natureza,
                'abrangencia' => $event->abrangencia,
                'periodicidade' => $event->periodicidade,
                'capacity' => $event->capacity,
                'internal_capacity' => $event->internal_capacity,
                'external_capacity' => $event->external_capacity,
                'description' => $event->description,
                'start_date' => $event->start_date->format('Y-m-d'),
                'end_date' => $event->end_date->format('Y-m-d'),
                'start_time' => '10:00',
                'end_time' => '18:00',
                'campus' => Event::FIXED_CAMPUS,
                'building' => Event::FIXED_BUILDING,
                'venue' => Event::FIXED_VENUE,
                'address' => Event::FIXED_ADDRESS,
                'coordinator_name' => $event->coordinator_name,
                'coordinator_email' => $event->coordinator_email,
                'datetime_registration' => $event->datetime_registration->format('Y-m-d H:i:s'),
                'accepts_submissions' => 0,
                'certificate_total_hours' => '8',
                'certificate_reviewer_hours' => '4',
                'certificate_guest_hours' => '8',
                'certificate_organization_hours' => '20',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertEquals(4, (float) $event->certificate_reviewer_hours);
        $this->assertEquals(8, (float) $event->certificate_guest_hours);
        $this->assertEquals(20, (float) $event->certificate_organization_hours);

        $event->forceFill(['finalized_at' => now()])->save();
        app(CertificateTemplateStore::class)->attachLocalFixture($event);

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.reviewers', $event))
            ->assertRedirect()
            ->assertSessionHas('msg');

        $this->assertSame(1, Certificate::query()->where('tipo', Certificate::TYPE_REVIEWER)->count());
    }

    public function test_reviewer_with_a_submitted_opinion_receives_a_certificate_on_their_account(): void
    {
        [$event] = $this->readyEvent();
        $event->update([
            'certificate_reviewer_enabled' => true,
            'certificate_reviewer_hours' => 12,
        ]);
        $finished = User::factory()->create(['role' => User::ROLE_REVIEWER, 'name' => 'Eva Avaliadora']);
        $pending = User::factory()->create(['role' => User::ROLE_REVIEWER, 'name' => 'Otto Pendente']);
        $this->submittedReview($event, $finished);
        $this->submittedReview($event, $pending, submitted: false);

        $this->assertSame(1, app(CertificateIssuer::class)->batchReviewers($event->fresh()));

        $certificate = Certificate::query()->where('tipo', Certificate::TYPE_REVIEWER)->first();
        $this->assertNotNull($certificate);
        $this->assertSame($finished->id, $certificate->user_id);
        $this->assertSame('Eva Avaliadora', $certificate->recipient_name);

        $this->actingAs($finished)
            ->get(route('certificates.my'))
            ->assertOk()
            ->assertSee('atuação como avaliador');

        $this->actingAs($pending)
            ->get(route('certificates.my'))
            ->assertOk()
            ->assertDontSee('Eva Avaliadora');

        $this->get(route('certificates.verify', ['codigo' => $certificate->codigo_validacao]))
            ->assertOk()
            ->assertSee('Eva Avaliadora')
            ->assertSee('Parecer concluído registrado')
            ->assertSee('12.00 hora(s)');
    }

    public function test_coordinator_who_submitted_an_opinion_receives_a_reviewer_certificate(): void
    {
        [$event, $coordinator] = $this->readyEvent();
        $coordinator->update(['name' => 'Carla Coordenadora']);
        $event->update([
            'coordinator_is_reviewer' => true,
            'certificate_reviewer_hours' => 12,
        ]);

        $this->assertSame(0, app(CertificateIssuer::class)->batchReviewers($event->fresh()));

        $this->submittedReview($event, $coordinator->fresh());

        $this->assertSame(1, app(CertificateIssuer::class)->batchReviewers($event->fresh()));

        $certificate = Certificate::query()->where('tipo', Certificate::TYPE_REVIEWER)->first();
        $this->assertSame($coordinator->id, $certificate->user_id);
        $this->assertSame('Carla Coordenadora', $certificate->recipient_name);
        $this->assertSame('Avaliador', $certificate->recipient_role);

        $this->actingAs($coordinator)
            ->get(route('certificates.my'))
            ->assertOk()
            ->assertSee('atuação como avaliador');
    }

    public function test_guest_and_organization_without_accounts_are_downloaded_by_the_coordinator(): void
    {
        [$event, $coordinator] = $this->readyEvent();
        $event->update([
            'certificate_guest_enabled' => true,
            'certificate_organization_enabled' => true,
        ]);
        EventGuest::create([
            'event_id' => $event->id,
            'name' => 'Lia Palestrante',
            'role_type' => 'palestrante',
            'role' => 'Abertura',
        ]);
        EventGuest::create([
            'event_id' => $event->id,
            'name' => 'Caio Monitor',
            'role_type' => 'monitor',
            'role' => 'Apoio',
        ]);

        $issuer = app(CertificateIssuer::class);
        $this->assertSame(2, $issuer->batchGuests($event->fresh()));
        $this->assertSame(0, $issuer->batchOrganization($event->fresh()));

        $guestCertificate = Certificate::query()->where('recipient_name', 'Lia Palestrante')->first();
        $this->assertNull($guestCertificate->user_id);
        $this->assertSame(Certificate::TYPE_GUEST, $guestCertificate->tipo);
        $this->assertSame('Palestrante', $guestCertificate->recipient_role);

        $monitorCertificate = Certificate::query()->where('recipient_name', 'Caio Monitor')->first();
        $this->assertSame(Certificate::TYPE_GUEST, $monitorCertificate->tipo);
        $this->assertSame('Monitor', $monitorCertificate->recipient_role);

        $this->assertFalse((bool) $guestCertificate->emitido_manualmente);
        $this->assertFalse((bool) $monitorCertificate->emitido_manualmente);

        $this->actingAs($coordinator)
            ->get(route('events.certificates.issued', $event))
            ->assertOk()
            ->assertSee('Lia Palestrante')
            ->assertSee('Caio Monitor')
            ->assertSee('Sem conta')
            ->assertSee('Emissão')
            ->assertSee('Lote')
            ->assertDontSee('Manual');

        $this->get(route('certificates.verify', ['codigo' => $guestCertificate->codigo_validacao]))
            ->assertOk()
            ->assertSee('Lia Palestrante')
            ->assertSee('Palestrante');
    }

    public function test_coauthor_pdf_links_to_an_account_only_when_the_email_matches(): void
    {
        [$event] = $this->readyEvent(['accepts_submissions' => true]);
        $event->update(['certificate_coauthor_enabled' => true]);
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $known = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'email' => 'coautor@example.com',
            'name' => 'Conta Coautor',
        ]);
        $work = Work::create([
            'event_id' => $event->id,
            'submitter_user_id' => $author->id,
            'title' => 'Trabalho principal',
            'abstract' => null,
            'work_type' => Work::TYPE_RESUMO_SIMPLES,
            'file_path' => 'arquivo.pdf',
            'status' => Work::STATUS_PRESENTED,
            'certificate_presentation_title' => 'Titulo no certificado',
            'certificate_presentation_hours' => 3,
        ]);
        WorkAuthor::create([
            'work_id' => $work->id,
            'user_id' => $author->id,
            'author_name' => 'Autor Principal',
            'is_main_author' => true,
            'author_order' => 1,
        ]);
        $linked = WorkAuthor::create([
            'work_id' => $work->id,
            'author_name' => 'Nome no trabalho',
            'author_email' => 'Coautor@example.com',
            'is_main_author' => false,
            'author_order' => 2,
        ]);
        $loose = WorkAuthor::create([
            'work_id' => $work->id,
            'author_name' => 'Sem Cadastro',
            'author_email' => 'ninguem@example.com',
            'is_main_author' => false,
            'author_order' => 3,
        ]);

        $this->assertSame('Autor Principal, Nome no trabalho e Sem Cadastro', $work->certificateAuthorNames());
        $this->assertArrayNotHasKey(Certificate::TYPE_COAUTHOR, CertificateCanvas::types());
        $this->assertSame(
            CertificateCanvas::sourceText($event, Certificate::TYPE_PRESENTATION),
            CertificateCanvas::sourceText($event, Certificate::TYPE_COAUTHOR)
        );

        $this->assertSame(2, app(CertificateIssuer::class)->batchCoauthors($event->fresh()));

        $linkedCertificate = Certificate::query()->where('work_author_id', $linked->id)->first();
        $looseCertificate = Certificate::query()->where('work_author_id', $loose->id)->first();

        $this->assertSame($known->id, $linkedCertificate->user_id);
        $this->assertSame('Nome no trabalho', $linkedCertificate->recipient_name);
        $this->assertNull($looseCertificate->user_id);
        $this->assertSame(0, Certificate::query()->where('tipo', Certificate::TYPE_COAUTHOR)->where('recipient_name', 'Autor Principal')->count());

        $this->actingAs($known)
            ->get(route('certificates.my'))
            ->assertOk()
            ->assertSee('coautoria de trabalho');
    }

    public function test_certificate_uses_every_organizer_name_and_the_event_campus(): void
    {
        [$event] = $this->readyEvent();
        $event->update([
            'certificate_organizer' => 'Texto antigo',
            'certificate_institution' => 'Outra instituição',
        ]);
        $ana = User::factory()->create(['role' => User::ROLE_ORGANIZER, 'name' => 'Ana Lima']);
        $bruno = User::factory()->create(['role' => User::ROLE_ORGANIZER, 'name' => 'Bruno Souza']);
        $caio = User::factory()->create(['role' => User::ROLE_ORGANIZER, 'name' => 'Caio Reis']);
        $event->organizers()->sync([$caio->id, $ana->id, $bruno->id]);

        $fresh = $event->fresh();

        $this->assertSame('Ana Lima, Bruno Souza e Caio Reis', $fresh->certificateOrganizerDisplay());
        $this->assertSame(Event::FIXED_CAMPUS, $fresh->certificateInstitutionDisplay());
    }

    public function test_organization_certificates_go_to_every_listed_organizer_including_the_coordinator(): void
    {
        [$event, $coordinator] = $this->readyEvent();
        $event->update(['certificate_organization_enabled' => true]);
        $organizer = User::factory()->create([
            'role' => User::ROLE_ORGANIZER,
            'name' => 'Bruno Organizador',
        ]);
        $event->organizers()->sync([$organizer->id, $coordinator->id]);

        $this->assertSame(2, app(CertificateIssuer::class)->batchOrganization($event->fresh()));

        $organizerCertificate = Certificate::query()->where('user_id', $organizer->id)->first();
        $coordinatorCertificate = Certificate::query()->where('user_id', $coordinator->id)->first();

        $this->assertSame(Certificate::TYPE_ORGANIZATION, $organizerCertificate->tipo);
        $this->assertSame('Organizador', $organizerCertificate->recipient_role);
        $this->assertSame(Certificate::TYPE_ORGANIZATION, $coordinatorCertificate->tipo);
        $this->assertSame('Coordenador', $coordinatorCertificate->recipient_role);
        $this->assertSame(0, Certificate::query()->where('tipo', Certificate::TYPE_ORGANIZATION)->whereNull('user_id')->count());
    }

    public function test_template_is_required_before_generating_and_canvas_can_be_saved(): void
    {
        [$event, $coordinator] = $this->readyEvent();
        $event->forceFill([
            'certificate_template_path' => null,
            'certificate_template_mime' => null,
            'certificate_template_width' => null,
            'certificate_template_height' => null,
        ])->save();

        $this->actingAs($coordinator)
            ->get(route('events.certificates.index', $event))
            ->assertOk()
            ->assertSee('Modelo e textos')
            ->assertSee('1754')
            ->assertSee('{nome}')
            ->assertDontSee('Cadastro de assinaturas');

        $this->actingAs($coordinator)
            ->post(route('events.certificates.generate.participation', $event))
            ->assertRedirect()
            ->assertSessionMissing('msg');

        $this->assertSame(0, Certificate::query()->count());

        $this->actingAs($coordinator)
            ->post(route('events.certificates.template.store', $event), [
                'template' => \Illuminate\Http\UploadedFile::fake()->image('modelo.png', 400, 200),
            ])
            ->assertRedirect()
            ->assertSessionHas('saved_ok', true);

        $event->refresh();
        $this->assertNotNull($event->certificate_template_path);
        $this->assertGreaterThanOrEqual(1754, (int) $event->certificate_template_width);
        $this->assertGreaterThanOrEqual(1240, (int) $event->certificate_template_height);

        $texts = CertificateCanvas::texts($event);
        $texts['participacao'] = 'Certificamos que {nome} esteve em {evento}.';
        $layout = CertificateCanvas::defaultLayout();
        $layout['text']['color'] = '#112233';

        $this->actingAs($coordinator)
            ->post(route('events.certificates.canvas', $event), [
                'texts' => json_encode($texts, JSON_UNESCAPED_UNICODE),
                'layout' => json_encode($layout),
            ])
            ->assertRedirect()
            ->assertSessionHas('saved_ok', true);

        $event->refresh();
        $this->assertSame('Certificamos que {nome} esteve em {evento}.', $event->certificate_texts['participacao']);
        $this->assertSame('#112233', $event->certificate_layout['text']['color']);
    }

    public function test_pdf_template_upload_is_converted_to_a_high_resolution_image(): void
    {
        if (! is_file('C:\\laragon\\bin\\gs\\bin\\gswin64c.exe')) {
            $this->markTestSkipped('Ghostscript não está disponível neste ambiente.');
        }

        [$event, $coordinator] = $this->readyEvent();
        $dompdf = new \Dompdf\Dompdf;
        $dompdf->loadHtml('<html><body style="margin:0"><p>Modelo</p></body></html>');
        $dompdf->setPaper('a4', 'landscape');
        $dompdf->render();
        $path = storage_path('app/testing-template.pdf');
        file_put_contents($path, $dompdf->output());

        $this->actingAs($coordinator)
            ->post(route('events.certificates.template.store', $event), [
                'template' => new \Illuminate\Http\UploadedFile($path, 'modelo.pdf', 'application/pdf', null, true),
            ])
            ->assertRedirect()
            ->assertSessionHas('saved_ok', true);

        $event->refresh();
        $this->assertGreaterThanOrEqual(1754, (int) $event->certificate_template_width);
        $this->assertGreaterThanOrEqual(1240, (int) $event->certificate_template_height);
        $this->assertStringEndsWith('.png', (string) $event->certificate_template_path);
        @unlink($path);
    }

    public function test_certificate_batch_plan_answers_json_when_presentations_are_blocked(): void
    {
        [$event, $coordinator] = $this->readyEvent();

        $this->actingAs($coordinator)
            ->postJson(route('events.certificates.generate.plan', $event), ['batch' => 'presentations'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'Este evento não aceita submissão de trabalhos.');
    }

    public function test_certificate_batch_notice_appears_when_the_page_reloads(): void
    {
        [$event, $coordinator] = $this->readyEvent(['accepts_submissions' => true]);

        $this->actingAs($coordinator)
            ->postJson(route('events.certificates.generate.notice', $event), [
                'batch' => 'presentations',
                'updated' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->actingAs($coordinator)
            ->get(route('events.certificates.index', $event))
            ->assertOk()
            ->assertSee('Geração em lote (apresentação): 2 certificado(s)')
            ->assertSee('cert-batch-loading', false)
            ->assertSee('data-cert-batch="presentations"', false);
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
            'certificate_organizer' => 'Coordenação do evento',
            'certificate_institution' => 'IFPA Campus Belém',
            'finalized_at' => now(),
        ], $overrides));

        app(CertificateTemplateStore::class)->attachLocalFixture($event);

        return [$event, $coordinator];
    }

    private function submittedReview(Event $event, User $reviewer, bool $submitted = true): void
    {
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $work = Work::create([
            'event_id' => $event->id,
            'submitter_user_id' => $author->id,
            'title' => 'Trabalho avaliado',
            'abstract' => null,
            'work_type' => Work::TYPE_RESUMO_SIMPLES,
            'file_path' => 'arquivo.pdf',
            'status' => Work::STATUS_SUBMITTED,
        ]);

        Review::create([
            'work_id' => $work->id,
            'reviewer_user_id' => $reviewer->id,
            'recommendation' => Review::RECOMMENDATION_ACCEPT,
            'submitted_at' => $submitted ? now() : null,
        ]);
    }
}
