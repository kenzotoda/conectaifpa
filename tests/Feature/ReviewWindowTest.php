<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkReviewer;
use App\Notifications\ReviewerAssigned;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReviewWindowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
    }

    public function test_create_form_asks_for_the_review_deadline(): void
    {
        $coordinator = User::factory()->create();

        $this->actingAs($coordinator)
            ->get('/events/create')
            ->assertOk()
            ->assertSee('Prazo de avaliação')
            ->assertSee('name="review_deadline_at"', false);
    }

    public function test_review_deadline_must_sit_between_submission_and_event_start(): void
    {
        $coordinator = User::factory()->create();
        $event = $this->makeEvent(['user_id' => $coordinator->id]);
        $start = $event->start_date->copy()->setTime(10, 0);
        $submission = $start->copy()->subDays(10);
        $review = $start->copy()->subDays(2);

        $this->actingAs($coordinator)
            ->put('/events/update/'.$event->id, $this->payload($event, [
                'accepts_submissions' => 1,
                'submission_deadline_at' => $submission->format('Y-m-d H:i:s'),
                'accepted_work_types' => [Work::TYPE_RESUMO_SIMPLES],
                'reviewers_min_per_work' => 1,
                'reviewers_max_per_work' => 1,
            ]))
            ->assertSessionHasErrors('review_deadline_at');

        $this->actingAs($coordinator)
            ->put('/events/update/'.$event->id, $this->payload($event, [
                'accepts_submissions' => 1,
                'submission_deadline_at' => $submission->format('Y-m-d H:i:s'),
                'review_deadline_at' => $submission->copy()->subHour()->format('Y-m-d H:i:s'),
                'accepted_work_types' => [Work::TYPE_RESUMO_SIMPLES],
                'reviewers_min_per_work' => 1,
                'reviewers_max_per_work' => 1,
            ]))
            ->assertSessionHasErrors('review_deadline_at');

        $this->actingAs($coordinator)
            ->put('/events/update/'.$event->id, $this->payload($event, [
                'accepts_submissions' => 1,
                'submission_deadline_at' => $submission->format('Y-m-d H:i:s'),
                'review_deadline_at' => $start->format('Y-m-d H:i:s'),
                'accepted_work_types' => [Work::TYPE_RESUMO_SIMPLES],
                'reviewers_min_per_work' => 1,
                'reviewers_max_per_work' => 1,
            ]))
            ->assertSessionHasErrors('review_deadline_at');

        $this->actingAs($coordinator)
            ->put('/events/update/'.$event->id, $this->payload($event, [
                'accepts_submissions' => 1,
                'submission_deadline_at' => $submission->format('Y-m-d H:i:s'),
                'review_deadline_at' => $review->format('Y-m-d H:i:s'),
                'accepted_work_types' => [Work::TYPE_RESUMO_SIMPLES],
                'reviewers_min_per_work' => 1,
                'reviewers_max_per_work' => 1,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $event->refresh();
        $this->assertTrue($event->accepts_submissions);
        $this->assertSame($review->format('Y-m-d H:i'), $event->review_deadline_at->format('Y-m-d H:i'));

        $this->get('/events/'.$event->id)
            ->assertOk()
            ->assertSee('Prazo de avaliação')
            ->assertSee($review->format('d/m/Y'));
    }

    public function test_explicit_review_deadline_closes_the_window_before_the_event_ends(): void
    {
        $open = $this->makeEvent([
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDay(),
            'review_deadline_at' => now()->addDays(3),
        ]);
        $this->assertTrue($open->reviewersEvaluationWindowOpen());

        $closed = $this->makeEvent([
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDays(4),
            'review_deadline_at' => now()->subHour(),
        ]);
        $this->assertFalse($closed->calendarEnded());
        $this->assertTrue($closed->reviewDeadlinePassed());
        $this->assertFalse($closed->reviewersEvaluationWindowOpen());
    }

    public function test_event_without_review_deadline_still_closes_when_the_calendar_ends(): void
    {
        $legacy = $this->makeEvent([
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDays(10),
            'start_date' => now()->subDays(3)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '18:00:00',
            'datetime_registration' => now()->subDays(20),
        ]);

        $this->assertFalse($legacy->hasReviewDeadline());
        $this->assertTrue($legacy->calendarEnded());
        $this->assertFalse($legacy->reviewersEvaluationWindowOpen());
    }

    public function test_distribution_stops_when_the_review_deadline_has_passed(): void
    {
        $coordinator = User::factory()->create();
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $event = $this->makeEvent([
            'user_id' => $coordinator->id,
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDays(3),
            'review_deadline_at' => now()->subHour(),
            'reviewers_min_per_work' => 1,
            'reviewers_max_per_work' => 1,
        ]);
        $work = $this->makeWork($event, $author);

        $this->actingAs($coordinator)
            ->post(route('events.works.reviewers.distribute', $event), [
                'reviewer_ids' => [$reviewer->id],
                'reviewers_per_work' => 1,
            ])
            ->assertSessionHas('msg', 'A distribuição de avaliadores só é permitida dentro do prazo de avaliação.');

        $this->assertSame(0, WorkReviewer::query()->where('work_id', $work->id)->count());
        Notification::assertNothingSent();
    }

    public function test_distribution_assigns_reviewers_inside_the_review_window(): void
    {
        $coordinator = User::factory()->create();
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $event = $this->makeEvent([
            'user_id' => $coordinator->id,
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDay(),
            'review_deadline_at' => now()->addDays(4),
            'reviewers_min_per_work' => 1,
            'reviewers_max_per_work' => 1,
        ]);
        $work = $this->makeWork($event, $author);

        $this->actingAs($coordinator)
            ->post(route('events.works.reviewers.distribute', $event), [
                'reviewer_ids' => [$reviewer->id],
                'reviewers_per_work' => 1,
            ])
            ->assertRedirect();

        $this->assertSame(Work::STATUS_UNDER_REVIEW, $work->fresh()->status);
        $this->assertDatabaseHas('work_reviewers', [
            'work_id' => $work->id,
            'reviewer_user_id' => $reviewer->id,
        ]);
        Notification::assertSentTo($reviewer, ReviewerAssigned::class);
    }

    public function test_distribution_covers_every_eligible_work_and_skips_decided_ones(): void
    {
        $coordinator = User::factory()->create();
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $event = $this->makeEvent([
            'user_id' => $coordinator->id,
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDay(),
            'review_deadline_at' => now()->addDays(4),
            'reviewers_min_per_work' => 1,
            'reviewers_max_per_work' => 1,
        ]);
        $first = $this->makeWork($event, $author);
        $second = $this->makeWork($event, $author);
        $decided = $this->makeWork($event, $author, ['status' => Work::STATUS_REJECTED]);

        $this->actingAs($coordinator)
            ->post(route('events.works.reviewers.distribute', $event), [
                'reviewer_ids' => [$reviewer->id],
                'reviewers_per_work' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('work_reviewers', [
            'work_id' => $first->id,
            'reviewer_user_id' => $reviewer->id,
        ]);
        $this->assertDatabaseHas('work_reviewers', [
            'work_id' => $second->id,
            'reviewer_user_id' => $reviewer->id,
        ]);
        $this->assertDatabaseMissing('work_reviewers', [
            'work_id' => $decided->id,
        ]);
    }

    public function test_coordinator_distribution_skips_the_coordinators_own_submission(): void
    {
        $coordinator = User::factory()->create();
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $event = $this->makeEvent([
            'user_id' => $coordinator->id,
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDay(),
            'review_deadline_at' => now()->addDays(4),
            'coordinator_is_reviewer' => true,
        ]);
        $own = $this->makeWork($event, $coordinator);
        $other = $this->makeWork($event, $author);

        $this->actingAs($coordinator)
            ->post(route('events.works.reviewers.distribute', $event))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('work_reviewers', [
            'work_id' => $own->id,
            'reviewer_user_id' => $coordinator->id,
        ]);
        $this->assertDatabaseHas('work_reviewers', [
            'work_id' => $other->id,
            'reviewer_user_id' => $coordinator->id,
        ]);
    }

    public function test_assigned_reviews_skip_a_removed_work(): void
    {
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $event = $this->makeEvent();
        $kept = $this->makeWork($event, $author, ['title' => 'Trabalho que permanece']);
        $removed = $this->makeWork($event, $author, ['title' => 'Trabalho excluido']);

        foreach ([$kept, $removed] as $work) {
            WorkReviewer::create([
                'work_id' => $work->id,
                'reviewer_user_id' => $reviewer->id,
                'assigned_by' => $event->user_id,
                'assigned_at' => now(),
                'status' => WorkReviewer::STATUS_ASSIGNED,
            ]);
        }

        $removed->delete();

        $this->actingAs($reviewer)
            ->get(route('reviews.assigned'))
            ->assertOk()
            ->assertSee('Trabalho que permanece')
            ->assertDontSee('Trabalho excluido');
    }

    public function test_deleting_a_work_removes_its_review_assignment(): void
    {
        $coordinator = User::factory()->create();
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $event = $this->makeEvent(['user_id' => $coordinator->id]);
        Http::fake();
        $work = $this->makeWork($event, $author, ['title' => 'Trabalho a excluir']);
        WorkReviewer::create([
            'work_id' => $work->id,
            'reviewer_user_id' => $reviewer->id,
            'assigned_by' => $coordinator->id,
            'assigned_at' => now(),
            'status' => WorkReviewer::STATUS_ASSIGNED,
        ]);

        $this->actingAs($coordinator)
            ->delete(route('works.destroy', $work))
            ->assertRedirect(route('events.works.index', $event));

        $this->assertSame(0, WorkReviewer::query()->where('work_id', $work->id)->count());
        $this->actingAs($reviewer)
            ->get(route('reviews.assigned'))
            ->assertOk()
            ->assertDontSee('Trabalho a excluir');
    }

    public function test_coordinator_can_review_directly_when_there_are_no_reviewers(): void
    {
        $coordinator = User::factory()->create();
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $event = $this->makeEvent([
            'user_id' => $coordinator->id,
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDay(),
            'review_deadline_at' => now()->addDays(4),
            'reviewers_min_per_work' => 2,
            'reviewers_max_per_work' => 2,
        ]);
        $work = $this->makeWork($event, $author);

        $this->actingAs($coordinator)
            ->get(route('events.works.index', $event))
            ->assertOk()
            ->assertSee('Eu mesmo vou avaliar os trabalhos')
            ->assertSee('Não há avaliadores cadastrados')
            ->assertDontSee('Vincular minha avaliação');

        $this->actingAs($coordinator)
            ->post(route('events.works.coordinator-reviewer', $event), ['enabled' => 1])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue($event->fresh()->coordinatorActsAsReviewer());
        $this->assertDatabaseHas('work_reviewers', [
            'work_id' => $work->id,
            'reviewer_user_id' => $coordinator->id,
        ]);
        Notification::assertNothingSent();

        $this->actingAs($coordinator)
            ->get(route('events.works.index', $event))
            ->assertOk()
            ->assertSee('Abrir minhas avaliações')
            ->assertDontSee('Vincular minha avaliação');

        $this->actingAs($coordinator)
            ->get(route('reviews.assigned'))
            ->assertOk()
            ->assertSee($event->title);

        $this->actingAs($coordinator)
            ->get(route('reviews.form', $work))
            ->assertOk()
            ->assertSee('já registra a decisão final')
            ->assertDontSee('Versão oficial final')
            ->assertSee('Comentário técnico (interno)')
            ->assertSee('Feedback ao autor')
            ->assertSee('(opcional)')
            ->assertSee('de 0 a 10');

        $this->actingAs($coordinator)
            ->post(route('reviews.submit', $work), [
                'recommendation' => 'reject',
                'score' => '4',
                'comment_to_author' => 'O trabalho não atende ao edital.',
            ])
            ->assertRedirect(route('reviews.assigned'));

        $work->refresh();
        $this->assertSame(Work::STATUS_REJECTED, $work->status);
        $this->assertSame($coordinator->id, (int) $work->decision_by);
        $this->assertSame('4.00', number_format((float) $work->final_score, 2, '.', ''));

        $this->actingAs($coordinator)
            ->get(route('works.show', $work))
            ->assertOk()
            ->assertDontSee('Decisão final da coordenação');
    }

    public function test_direct_acceptance_keeps_the_submitted_file_and_limits_the_score(): void
    {
        $coordinator = User::factory()->create();
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $event = $this->makeEvent([
            'user_id' => $coordinator->id,
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDay(),
            'review_deadline_at' => now()->addDays(4),
        ]);
        $work = $this->makeWork($event, $author, [
            'file_path' => 'arquivo-original.pdf',
        ]);

        $this->actingAs($coordinator)
            ->post(route('events.works.coordinator-reviewer', $event), ['enabled' => 1])
            ->assertRedirect();

        $this->actingAs($coordinator)
            ->post(route('reviews.submit', $work), [
                'recommendation' => 'accept',
                'score' => '11',
            ])
            ->assertSessionHasErrors('score');

        $this->actingAs($coordinator)
            ->post(route('reviews.submit', $work), [
                'recommendation' => 'accept',
                'score' => '8.5',
            ])
            ->assertRedirect(route('reviews.assigned'))
            ->assertSessionHasNoErrors();

        $work->refresh();
        $this->assertSame(Work::STATUS_FINAL_VALIDATED, $work->status);
        $this->assertSame('arquivo-original.pdf', $work->file_path);
        $this->assertNull($work->final_version_file_path);
        $this->assertSame(Work::FINAL_VERSION_SOURCE_DIRECT, $work->final_version_source);
        $this->assertNotNull($work->final_version_validated_at);
        $this->assertSame('8.50', number_format((float) $work->final_score, 2, '.', ''));
    }

    public function test_accepted_correction_keeps_the_author_file(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('', 200)]);
        config([
            'services.supabase.url' => 'https://supabase.test',
            'services.supabase.service_role' => 'test-key',
            'services.supabase.bucket_corrected_works' => 'corrected-test',
        ]);

        $coordinator = User::factory()->create();
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $event = $this->makeEvent([
            'user_id' => $coordinator->id,
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDay(),
            'review_deadline_at' => now()->addDays(4),
        ]);
        $work = $this->makeWork($event, $author, [
            'file_path' => 'versao-corrigida.pdf',
            'status' => Work::STATUS_UNDER_REVIEW,
            'correction_submitted_at' => now(),
        ]);
        WorkReviewer::create([
            'work_id' => $work->id,
            'reviewer_user_id' => $coordinator->id,
            'assigned_by' => $coordinator->id,
            'assigned_at' => now(),
            'status' => WorkReviewer::STATUS_ASSIGNED,
        ]);
        $event->forceFill(['coordinator_is_reviewer' => true])->save();

        $this->actingAs($coordinator)
            ->get(route('reviews.form', $work))
            ->assertOk()
            ->assertDontSee('Versão oficial final');

        $this->actingAs($coordinator)
            ->post(route('reviews.submit', $work), [
                'recommendation' => 'accept',
                'score' => '9',
                'feedback_file' => \Illuminate\Http\UploadedFile::fake()->create('refino.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect(route('reviews.assigned'))
            ->assertSessionHasNoErrors();

        $work->refresh();
        $this->assertSame('versao-corrigida.pdf', $work->file_path);
        $this->assertNull($work->final_version_file_path);
        $this->assertSame(Work::FINAL_VERSION_SOURCE_CORRECTED, $work->final_version_source);
        $this->assertSame(Work::STATUS_FINAL_VALIDATED, $work->status);
    }

    public function test_marking_self_review_assigns_works_immediately_even_when_reviewers_exist(): void
    {
        $coordinator = User::factory()->create();
        User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $event = $this->makeEvent([
            'user_id' => $coordinator->id,
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDay(),
            'review_deadline_at' => now()->addDays(4),
        ]);
        $work = $this->makeWork($event, $author);

        $this->assertFalse($event->coordinatorActsAsReviewer());

        $this->actingAs($coordinator)
            ->get(route('events.works.index', $event))
            ->assertOk()
            ->assertSee('Vinculação de avaliadores')
            ->assertSee('Eu mesmo vou avaliar os trabalhos')
            ->assertSee('Distribuir avaliadores')
            ->assertDontSee('Trabalhos que receberão avaliadores')
            ->assertDontSee('Vincular minha avaliação');

        $this->actingAs($coordinator)
            ->post(route('events.works.coordinator-reviewer', $event), ['enabled' => 1])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue($event->fresh()->coordinatorActsAsReviewer());
        $this->assertDatabaseHas('work_reviewers', [
            'work_id' => $work->id,
            'reviewer_user_id' => $coordinator->id,
        ]);
    }

    public function test_coordinator_can_correct_the_submitted_work_type(): void
    {
        $coordinator = User::factory()->create();
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $event = $this->makeEvent([
            'user_id' => $coordinator->id,
            'accepts_submissions' => true,
        ]);
        $work = $this->makeWork($event, $author, [
            'work_type' => Work::TYPE_RELATORIO_TECNICO,
            'title' => 'Relatorio enviado pelo participante',
        ]);

        $this->actingAs($coordinator)
            ->get(route('events.works.index', $event))
            ->assertOk()
            ->assertSee('Editar título e tipo')
            ->assertSee('Relatório Técnico')
            ->assertSee('Resumo Simples');

        $this->actingAs($author)
            ->patch(route('works.type.update', $work), [
                'title' => 'Novo titulo',
                'work_type' => Work::TYPE_RESUMO_SIMPLES,
            ])
            ->assertForbidden();

        $this->actingAs($coordinator)
            ->patch(route('works.type.update', $work), [
                'title' => 'Titulo corrigido',
                'work_type' => 'tipo-inexistente',
            ])
            ->assertSessionHasErrors('work_type');

        $this->actingAs($coordinator)
            ->patch(route('works.type.update', $work), [
                'title' => '  Titulo   corrigido  ',
                'work_type' => Work::TYPE_RESUMO_SIMPLES,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $work->refresh();
        $this->assertSame(Work::TYPE_RESUMO_SIMPLES, $work->work_type);
        $this->assertSame('Titulo corrigido', $work->title);
        $this->assertSame('Titulo corrigido', $work->certificate_presentation_title);
    }

    public function test_linking_the_coordinator_replaces_other_reviewers(): void
    {
        $coordinator = User::factory()->create();
        $reviewer = User::factory()->create(['role' => User::ROLE_REVIEWER]);
        $author = User::factory()->create(['role' => User::ROLE_PARTICIPANT]);
        $event = $this->makeEvent([
            'user_id' => $coordinator->id,
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->subDay(),
            'review_deadline_at' => now()->addDays(4),
            'coordinator_is_reviewer' => true,
        ]);
        $work = $this->makeWork($event, $author);
        WorkReviewer::create([
            'work_id' => $work->id,
            'reviewer_user_id' => $reviewer->id,
            'assigned_by' => $coordinator->id,
            'assigned_at' => now(),
            'status' => WorkReviewer::STATUS_ASSIGNED,
        ]);

        $this->actingAs($coordinator)
            ->post(route('events.works.reviewers.distribute', $event))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('work_reviewers', [
            'work_id' => $work->id,
            'reviewer_user_id' => $reviewer->id,
        ]);
        $this->assertDatabaseHas('work_reviewers', [
            'work_id' => $work->id,
            'reviewer_user_id' => $coordinator->id,
        ]);
    }

    private function makeEvent(array $overrides = []): Event
    {
        $coordinatorId = $overrides['user_id'] ?? User::factory()->create()->id;
        $start = now()->addMonth()->startOfDay();

        return Event::create(array_merge([
            'user_id' => $coordinatorId,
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
        ], $overrides));
    }

    private function payload(Event $event, array $overrides = []): array
    {
        return array_merge([
            'title' => $event->title,
            'category' => $event->category,
            'modality' => $event->modality,
            'event_type' => $event->event_type,
            'natureza' => 'cientifico',
            'abrangencia' => 'nacional',
            'periodicidade' => 'unico',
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
        ], $overrides);
    }

    private function makeWork(Event $event, User $author, array $overrides = []): Work
    {
        return Work::create(array_merge([
            'event_id' => $event->id,
            'submitter_user_id' => $author->id,
            'title' => null,
            'abstract' => null,
            'work_type' => Work::TYPE_RESUMO_SIMPLES,
            'file_path' => 'arquivo.pdf',
            'status' => Work::STATUS_SUBMITTED,
        ], $overrides));
    }
}
