<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\EventGuest;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LinkedAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_coordinator_creates_only_coordinator_accounts(): void
    {
        $coordinator = User::factory()->create(['role' => User::ROLE_COORDINATOR]);

        $this->actingAs($coordinator)->post('/register/guest', [
            'name' => 'Ana Convidada',
            'email' => 'ana.convidada@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->actingAs($coordinator)->post('/register/organizer', [
            'name' => 'Bruno Organizador',
            'email' => 'bruno.organizador@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->actingAs($coordinator)->post('/register/reviewer', [
            'name' => 'Eva Avaliadora',
            'email' => 'eva.avaliadora@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->actingAs($coordinator)
            ->post('/register/coordinator', [
                'name' => 'Clara Coordenadora',
                'email' => 'clara.nova@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertRedirect(route('accounts.managed'));

        $created = User::query()->where('email', 'clara.nova@example.com')->first();
        $this->assertNotNull($created);
        $this->assertSame(User::ROLE_COORDINATOR, $created->role);
        $this->assertSame($coordinator->id, $created->created_by_user_id);
        $this->assertNull(User::query()->where('email', 'ana.convidada@example.com')->first());

        $this->actingAs($coordinator)
            ->get(route('accounts.managed'))
            ->assertOk()
            ->assertSee('Clara Coordenadora')
            ->assertDontSee('Novo convidado')
            ->assertDontSee('Novo avaliador')
            ->assertDontSee('Novo organizador');
    }

    public function test_public_registration_cannot_create_a_guest_account(): void
    {
        foreach (['guest', 'organizer', 'reviewer'] as $role) {
            $this->post('/register', [
                'name' => 'Conta Invalida',
                'email' => $role.'@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => $role,
            ])->assertSessionHasErrors('role');

            $this->assertNull(User::query()->where('email', $role.'@example.com')->first());
        }
    }

    public function test_email_lookup_fills_only_the_matching_role(): void
    {
        $participant = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'name' => 'Carla Participante',
            'email' => 'carla@example.com',
            'participant_profile' => User::PROFILE_DISCENTE,
            'curso' => 'Informática',
        ]);
        $other = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'email' => 'outro@example.com',
        ]);

        $this->actingAs($participant)
            ->getJson(route('accounts.lookup', ['email' => 'carla@example.com', 'papel' => 'participant']))
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('name', 'Carla Participante');

        $this->actingAs($other)
            ->getJson(route('accounts.lookup', ['email' => 'carla@example.com', 'papel' => 'guest']))
            ->assertForbidden();
    }

    public function test_coauthor_must_be_an_existing_participant_and_keeps_that_name(): void
    {
        $author = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'name' => 'Autor Principal',
            'email' => 'autor@example.com',
        ]);
        $coauthor = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'name' => 'Coautor Real',
            'email' => 'coautor@example.com',
            'participant_profile' => User::PROFILE_DISCENTE,
            'curso' => 'Informática',
        ]);
        $event = Event::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Evento',
            'category' => 'Tecnologia',
            'event_type' => 'Congresso',
            'modality' => 'Presencial',
            'capacity' => 20,
            'internal_capacity' => 10,
            'external_capacity' => 10,
            'description' => 'Descricao',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'campus' => Event::FIXED_CAMPUS,
            'building' => Event::FIXED_BUILDING,
            'venue' => Event::FIXED_VENUE,
            'address' => Event::FIXED_ADDRESS,
            'image' => 'teste.png',
            'coordinator_name' => 'Coordenacao',
            'coordinator_email' => 'coord@example.com',
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->addDay(),
        ]);
        $work = Work::create([
            'event_id' => $event->id,
            'submitter_user_id' => $author->id,
            'work_type' => 'resumo_simples',
            'file_path' => 'arquivo.pdf',
            'status' => Work::STATUS_SUBMITTED,
        ]);

        $this->actingAs($author)
            ->put(route('works.update', $work), [
                'work_type' => 'resumo_simples',
                'coauthors_manual' => [
                    ['author_email' => 'ninguem@example.com', 'author_name' => 'Nome Inventado'],
                ],
            ])
            ->assertSessionHasErrors('coauthors_manual.0.author_email');

        $this->assertNull($work->authors()->where('author_email', 'ninguem@example.com')->first());

        $this->actingAs($author)
            ->put(route('works.update', $work), [
                'work_type' => 'resumo_simples',
                'coauthors_manual' => [
                    ['author_email' => 'coautor@example.com', 'author_name' => 'Nome Inventado', 'institution' => 'Outra'],
                ],
            ])
            ->assertRedirect();

        $saved = $work->authors()->where('is_main_author', false)->first();
        $this->assertSame($coauthor->id, $saved->user_id);
        $this->assertSame('Coautor Real', $saved->author_name);
        $this->assertSame('coautor@example.com', $saved->author_email);
    }

    public function test_submission_with_unknown_coauthor_is_refused_before_the_file_is_stored(): void
    {
        config([
            'services.supabase.url' => 'https://supabase.test',
            'services.supabase.service_role' => 'test-key',
            'services.supabase.bucket_works' => 'works-test',
        ]);
        Http::fake();

        $author = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'email' => 'autor@example.com',
        ]);
        $event = Event::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Evento',
            'category' => 'Tecnologia',
            'event_type' => 'Congresso',
            'modality' => 'Presencial',
            'capacity' => 20,
            'internal_capacity' => 10,
            'external_capacity' => 10,
            'description' => 'Descricao',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'campus' => Event::FIXED_CAMPUS,
            'building' => Event::FIXED_BUILDING,
            'venue' => Event::FIXED_VENUE,
            'address' => Event::FIXED_ADDRESS,
            'image' => 'teste.png',
            'coordinator_name' => 'Coordenacao',
            'coordinator_email' => 'coord@example.com',
            'accepts_submissions' => true,
            'submission_deadline_at' => now()->addDay(),
        ]);
        $event->users()->attach($author->id);

        $this->actingAs($author)
            ->post(route('events.works.store', $event), [
                'title' => 'Trabalho sem coautor cadastrado',
                'work_type' => 'resumo_simples',
                'file' => UploadedFile::fake()->create('trabalho.pdf', 20, 'application/pdf'),
                'coauthors_manual' => [
                    ['author_email' => 'sem-conta@example.com', 'author_name' => 'Herica Ellen'],
                ],
            ])
            ->assertSessionHasErrors('coauthors_manual.0.author_email');

        $this->assertSame(0, Work::query()->count());
        Http::assertNothingSent();
    }

    public function test_guest_only_sees_linked_events_and_cannot_open_event_creation(): void
    {
        $guest = User::factory()->create([
            'role' => User::ROLE_GUEST,
            'name' => 'Diana Convidada',
            'email' => 'diana@example.com',
        ]);
        $linked = Event::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Evento Vinculado',
            'category' => 'Tecnologia',
            'event_type' => 'Congresso',
            'modality' => 'Presencial',
            'capacity' => 20,
            'internal_capacity' => 10,
            'external_capacity' => 10,
            'description' => 'Descricao',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'campus' => Event::FIXED_CAMPUS,
            'building' => Event::FIXED_BUILDING,
            'venue' => Event::FIXED_VENUE,
            'address' => Event::FIXED_ADDRESS,
            'image' => 'teste.png',
            'coordinator_name' => 'Coordenacao',
            'coordinator_email' => 'coord@example.com',
        ]);
        Event::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Evento Alheio',
            'category' => 'Tecnologia',
            'event_type' => 'Congresso',
            'modality' => 'Presencial',
            'capacity' => 20,
            'internal_capacity' => 10,
            'external_capacity' => 10,
            'description' => 'Descricao',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'campus' => Event::FIXED_CAMPUS,
            'building' => Event::FIXED_BUILDING,
            'venue' => Event::FIXED_VENUE,
            'address' => Event::FIXED_ADDRESS,
            'image' => 'teste.png',
            'coordinator_name' => 'Coordenacao',
            'coordinator_email' => 'coord@example.com',
        ]);
        EventGuest::create([
            'event_id' => $linked->id,
            'user_id' => $guest->id,
            'name' => $guest->name,
            'email' => $guest->email,
            'role_type' => 'palestrante',
        ]);

        $this->actingAs($guest)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Evento Vinculado')
            ->assertDontSee('Evento Alheio');

        $this->actingAs($guest)
            ->get('/events/create')
            ->assertForbidden();
    }

    public function test_organizer_manages_only_designated_events(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_COORDINATOR]);
        $organizer = User::factory()->create(['role' => User::ROLE_ORGANIZER]);
        $assigned = $this->simpleEvent($owner, 'Evento Designado');
        $other = $this->simpleEvent($owner, 'Evento Alheio');
        $assigned->organizers()->sync([$organizer->id]);

        $this->actingAs($organizer)
            ->get('/events/create')
            ->assertForbidden();

        $this->actingAs($organizer)
            ->get('/events/edit/'.$assigned->id)
            ->assertOk()
            ->assertSee('Editar Evento');

        $this->actingAs($organizer)
            ->get('/events/edit/'.$other->id)
            ->assertForbidden();

        $this->actingAs($organizer)
            ->get(route('events.certificates.index', $assigned))
            ->assertOk();

        $this->actingAs($organizer)
            ->get(route('events.certificates.index', $other))
            ->assertForbidden();

        $this->actingAs($organizer)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Evento Designado')
            ->assertDontSee('Evento Alheio')
            ->assertDontSee('Novo evento');
    }

    public function test_coordinator_sees_my_certificates_only_when_one_exists(): void
    {
        $coordinator = User::factory()->create(['role' => User::ROLE_COORDINATOR]);
        $event = $this->simpleEvent($coordinator, 'Evento do Coordenador');

        $this->actingAs($coordinator)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Meus certificados');

        Certificate::create([
            'user_id' => $coordinator->id,
            'tipo' => Certificate::TYPE_ORGANIZATION,
            'event_id' => $event->id,
            'arquivo_pdf' => 'certificates/'.$event->id.'/coord.pdf',
            'codigo_validacao' => 'COORD-CERT-1',
            'data_emissao' => now(),
        ]);

        $this->actingAs($coordinator->fresh())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Meus certificados');
    }

    public function test_coordinator_can_look_up_their_own_email_as_an_organizer(): void
    {
        $coordinator = User::factory()->create([
            'role' => User::ROLE_COORDINATOR,
            'name' => 'Clara Coordenadora',
            'email' => 'clara@example.com',
        ]);
        $other = User::factory()->create([
            'role' => User::ROLE_COORDINATOR,
            'email' => 'outro.coordenador@example.com',
        ]);

        $this->actingAs($coordinator)
            ->getJson(route('accounts.lookup', ['email' => 'clara@example.com', 'papel' => 'organizer']))
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('name', 'Clara Coordenadora');

        $participant = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'name' => 'Paulo Participante',
            'email' => 'paulo@example.com',
        ]);

        $this->actingAs($coordinator)
            ->getJson(route('accounts.lookup', ['email' => $other->email, 'papel' => 'organizer']))
            ->assertOk()
            ->assertJsonPath('found', true);

        $this->actingAs($coordinator)
            ->getJson(route('accounts.lookup', ['email' => $participant->email, 'papel' => 'organizer']))
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('name', 'Paulo Participante');

        $this->actingAs($coordinator)
            ->get('/events/create')
            ->assertOk()
            ->assertSee('Incluir meu e-mail');
    }

    public function test_activity_guest_is_optional_and_another_coordinator_can_be_linked(): void
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_COORDINATOR,
            'email' => 'dono@example.com',
        ]);
        $other = User::factory()->create([
            'role' => User::ROLE_COORDINATOR,
            'name' => 'Outro Coordenador',
            'email' => 'outro.coordenador@example.com',
        ]);
        $participant = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'email' => 'participante@example.com',
        ]);

        $this->actingAs($owner)
            ->getJson(route('accounts.lookup', ['email' => $other->email, 'papel' => 'guest']))
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('name', 'Outro Coordenador');

        $this->actingAs($owner)
            ->getJson(route('accounts.lookup', ['email' => $participant->email, 'papel' => 'guest']))
            ->assertOk()
            ->assertJsonPath('found', true);

        $start = now()->addMonth()->startOfDay();
        $event = Event::create([
            'user_id' => $owner->id,
            'title' => 'Evento com atividade',
            'category' => 'Tecnologia',
            'event_type' => 'Congresso',
            'modality' => 'Presencial',
            'natureza' => 'cientifico',
            'abrangencia' => 'local',
            'periodicidade' => 'unico',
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
        ]);

        $this->actingAs($owner)
            ->postJson(route('events.validate-step'), [
                'step' => 4,
                'start_date' => $start->toDateString(),
                'end_date' => $start->copy()->addDay()->toDateString(),
                'start_time' => '10:00',
                'end_time' => '18:00',
                'activities_new' => [[
                    'title' => 'Abertura',
                    'type' => Activity::TYPE_LECTURE,
                    'activity_date' => $start->toDateString(),
                    'start_time' => '10:00',
                    'end_time' => '11:00',
                    'location' => 'Auditório',
                ]],
            ])
            ->assertOk();

        $this->actingAs($owner)
            ->put('/events/update/'.$event->id, [
                'title' => $event->title,
                'category' => $event->category,
                'modality' => $event->modality,
                'event_type' => $event->event_type,
                'natureza' => 'cientifico',
                'abrangencia' => 'local',
                'periodicidade' => 'unico',
                'capacity' => $event->capacity,
                'internal_capacity' => $event->internal_capacity,
                'external_capacity' => $event->external_capacity,
                'description' => $event->description,
                'start_date' => $start->toDateString(),
                'end_date' => $start->copy()->addDay()->toDateString(),
                'start_time' => '10:00',
                'end_time' => '18:00',
                'campus' => Event::FIXED_CAMPUS,
                'building' => Event::FIXED_BUILDING,
                'venue' => Event::FIXED_VENUE,
                'address' => Event::FIXED_ADDRESS,
                'coordinator_name' => $event->coordinator_name,
                'coordinator_email' => $event->coordinator_email,
                'datetime_registration' => $start->copy()->setTime(9, 0)->format('Y-m-d H:i:s'),
                'accepts_submissions' => 0,
                'guests_new' => [[
                    'email' => $other->email,
                    'name' => 'Nome inventado',
                    'role_type' => 'palestrante',
                ]],
                'activities_new' => [
                    [
                        'title' => 'Abertura',
                        'type' => Activity::TYPE_LECTURE,
                        'activity_date' => $start->toDateString(),
                        'start_time' => '10:00',
                        'end_time' => '11:00',
                        'location' => 'Auditório',
                    ],
                    [
                        'title' => 'Mesa com coordenador',
                        'type' => Activity::TYPE_LECTURE,
                        'activity_date' => $start->toDateString(),
                        'start_time' => '11:00',
                        'end_time' => '12:00',
                        'location' => 'Sala 2',
                        'guest_refs' => ['new:0'],
                    ],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $guest = EventGuest::query()->where('event_id', $event->id)->first();
        $this->assertNotNull($guest);
        $this->assertSame($other->id, $guest->user_id);
        $this->assertSame('Outro Coordenador', $guest->name);

        $opening = Activity::query()->where('event_id', $event->id)->where('title', 'Abertura')->first();
        $this->assertNotNull($opening);
        $this->assertNull($opening->guest_id);
        $this->assertSame(0, $opening->eventGuests()->count());

        $panel = Activity::query()->where('event_id', $event->id)->where('title', 'Mesa com coordenador')->first();
        $this->assertSame($guest->id, $panel->guest_id);

        $this->actingAs($owner)
            ->get('/events/edit/'.$event->id)
            ->assertOk()
            ->assertSee('conta já criada', false)
            ->assertSee('(opcional)', false);
    }

    public function test_coordinator_can_enroll_in_another_event_but_not_in_one_they_created(): void
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_COORDINATOR,
            'name' => 'Dono do Evento',
        ]);
        $other = User::factory()->create([
            'role' => User::ROLE_COORDINATOR,
            'name' => 'Outra Coordenacao',
        ]);
        $own = $this->simpleEvent($owner, 'Evento Proprio');
        $foreign = $this->simpleEvent($other, 'Evento de Outra Pessoa');

        $this->actingAs($owner)
            ->get('/events/'.$own->id)
            ->assertOk()
            ->assertDontSee('Realizar inscrição')
            ->assertSee('não se inscreve nele como participante');

        $this->actingAs($owner)
            ->post('/events/join/'.$own->id)
            ->assertRedirect()
            ->assertSessionHas('msg', 'Você criou este evento e não pode se inscrever nele como participante.');

        $this->assertFalse($own->users()->where('users.id', $owner->id)->exists());

        $this->actingAs($owner)
            ->get('/events/'.$foreign->id)
            ->assertOk()
            ->assertSee('Realizar inscrição');

        $this->actingAs($owner)
            ->post('/events/join/'.$foreign->id)
            ->assertRedirect('/dashboard');

        $this->assertTrue($foreign->users()->where('users.id', $owner->id)->exists());

        $this->actingAs($owner)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Eventos em que estou inscrito')
            ->assertSee('Evento de Outra Pessoa')
            ->assertDontSee('Novo avaliador')
            ->assertDontSee('Novo convidado')
            ->assertDontSee('Novo organizador');
    }

    public function test_participant_can_be_designated_as_organizer_and_still_manage_that_event(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_COORDINATOR]);
        $participant = User::factory()->create([
            'role' => User::ROLE_PARTICIPANT,
            'name' => 'Lia Participante',
            'email' => 'lia@example.com',
        ]);
        $assigned = $this->simpleEvent($owner, 'Evento com Organizador');
        $other = $this->simpleEvent($owner, 'Evento sem essa pessoa');
        $assigned->organizers()->sync([$participant->id]);

        $this->actingAs($participant)
            ->get('/events/create')
            ->assertForbidden();

        $this->actingAs($participant)
            ->get('/events/edit/'.$assigned->id)
            ->assertOk()
            ->assertSee('lia@example.com');

        $this->actingAs($participant)
            ->get('/events/edit/'.$other->id)
            ->assertForbidden();

        $this->actingAs($participant)
            ->get(route('events.certificates.index', $assigned))
            ->assertOk();

        $this->actingAs($participant)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Eventos que organizo')
            ->assertSee('Evento com Organizador')
            ->assertSee('Certificados e presença')
            ->assertDontSee('Evento sem essa pessoa');
    }

    public function test_existing_organizer_account_becomes_participant_and_stays_on_the_event(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_COORDINATOR]);
        $organizer = User::factory()->create([
            'role' => User::ROLE_ORGANIZER,
            'name' => 'Org Antigo',
            'email' => 'org.antigo@example.com',
        ]);
        $event = $this->simpleEvent($owner, 'Evento ja existente');
        $event->organizers()->sync([$organizer->id]);

        $migration = include database_path('migrations/2026_12_09_031000_convert_designation_roles_to_participants.php');
        $migration->up();

        $organizer->refresh();
        $this->assertSame(User::ROLE_PARTICIPANT, $organizer->role);
        $this->assertTrue($event->organizers()->where('users.id', $organizer->id)->exists());

        $this->actingAs($owner)
            ->get('/events/edit/'.$event->id)
            ->assertOk()
            ->assertSee('org.antigo@example.com');
    }

    private function simpleEvent(User $owner, string $title): Event
    {
        return Event::create([
            'user_id' => $owner->id,
            'title' => $title,
            'category' => 'Tecnologia',
            'event_type' => 'Congresso',
            'modality' => 'Presencial',
            'capacity' => 20,
            'internal_capacity' => 10,
            'external_capacity' => 10,
            'description' => 'Descricao',
            'start_date' => now()->addMonth()->toDateString(),
            'end_date' => now()->addMonth()->addDay()->toDateString(),
            'campus' => Event::FIXED_CAMPUS,
            'building' => Event::FIXED_BUILDING,
            'venue' => Event::FIXED_VENUE,
            'address' => Event::FIXED_ADDRESS,
            'image' => 'teste.png',
            'coordinator_name' => 'Coordenacao',
            'coordinator_email' => 'coord@example.com',
        ]);
    }
}
