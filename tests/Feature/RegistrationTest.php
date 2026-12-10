<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Laravel\Jetstream\Jetstream;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->get('/register');

        $response->assertStatus(200);
        $response->assertSee('Discente');
        $response->assertSee('Técnico administrativo');
        $response->assertSee('Estudante de escola pública');
        $response->assertSee('Comunidade em geral');
        $response->assertSee('Discente, docente ou técnico de outro campus');
        $response->assertSee('IFPA Belém');
    }

    public function test_registration_screen_cannot_be_rendered_if_support_is_disabled(): void
    {
        if (Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is enabled.');
        }

        $response = $this->get('/register');

        $response->assertStatus(404);
    }

    public function test_new_users_can_register(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'discente',
            'matricula' => '123456789012',
            'curso' => 'Análise e Desenvolvimento de Sistemas (Tecnologia)',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'test@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('123456789012', $user->matricula);
        $this->assertSame('Análise e Desenvolvimento de Sistemas (Tecnologia)', $user->curso);
    }

    public function test_discente_matricula_accepts_between_one_and_twenty_digits(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Short Matricula',
            'email' => 'short-matricula@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'discente',
            'matricula' => '7',
            'curso' => 'Pedagogia (Licenciatura)',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame('7', User::where('email', 'short-matricula@example.com')->value('matricula'));

        auth()->logout();

        $this->post('/register', [
            'name' => 'Same Matricula',
            'email' => 'same-matricula@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'discente',
            'matricula' => '7',
            'curso' => 'Pedagogia (Licenciatura)',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame(2, User::query()->where('matricula', '7')->count());

        auth()->logout();

        $long = str_repeat('9', 20);
        $response = $this->post('/register', [
            'name' => 'Long Matricula',
            'email' => 'long-matricula@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'discente',
            'matricula' => $long,
            'curso' => 'Mestrado Profissional em Engenharia de Materiais',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
        $this->assertSame($long, User::where('email', 'long-matricula@example.com')->value('matricula'));
    }

    public function test_discente_rejects_empty_or_too_long_matricula_and_unknown_course(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $this->post('/register', [
            'name' => 'Invalid Discente',
            'email' => 'invalid-discente@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'discente',
            'matricula' => '',
            'curso' => 'Pedagogia (Licenciatura)',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ])->assertSessionHasErrors('matricula');

        $this->post('/register', [
            'name' => 'Invalid Discente',
            'email' => 'invalid-discente@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'discente',
            'matricula' => str_repeat('1', 21),
            'curso' => 'Pedagogia (Licenciatura)',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ])->assertSessionHasErrors('matricula');

        $this->post('/register', [
            'name' => 'Invalid Discente',
            'email' => 'invalid-discente@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'discente',
            'matricula' => '123',
            'curso' => 'Curso inventado',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ])->assertSessionHasErrors('curso');

        $this->assertGuest();
    }

    public function test_external_participant_can_register_without_matricula(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'External User',
            'email' => 'external@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'estudante_escola_publica',
            'institution' => 'Escola Estadual de Exemplo',
            'curso' => '2 ano',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'external@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_external_participant);
        $this->assertSame('estudante_escola_publica', $user->participant_profile);
        $this->assertNull($user->matricula);
        $this->assertSame('Escola Estadual de Exemplo', $user->institution);
        $this->assertSame('2 ano', $user->curso);
    }

    public function test_docente_registers_without_matricula(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Docente User',
            'email' => 'docente@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'docente',
            'curso' => 'Informatica',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'docente@example.com')->first();
        $this->assertNotNull($user);
        $this->assertFalse($user->is_external_participant);
        $this->assertSame('docente', $user->participant_profile);
        $this->assertNull($user->matricula);
        $this->assertNull($user->institution);
        $this->assertSame('Informatica', $user->curso);
    }

    public function test_general_community_can_register_without_organization(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Comunidade User',
            'email' => 'comunidade@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'comunidade_geral',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'comunidade@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_external_participant);
        $this->assertSame('comunidade_geral', $user->participant_profile);
        $this->assertNull($user->institution);
        $this->assertNull($user->curso);
        $this->assertNull($user->matricula);
    }

    public function test_other_ifpa_campus_registers_as_external_with_optional_matricula(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Campus User',
            'email' => 'castanhal@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'ifpa_outro_campus',
            'institution' => 'IFPA - Castanhal',
            'ifpa_bond' => 'docente',
            'curso' => 'Informatica',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'castanhal@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_external_participant);
        $this->assertSame('ifpa_outro_campus', $user->participant_profile);
        $this->assertSame('docente', $user->ifpa_bond);
        $this->assertSame('IFPA - Castanhal', $user->institution);
        $this->assertSame('Informatica', $user->curso);
        $this->assertNull($user->matricula);
        $this->assertSame('Docente de outro campus', $user->participantProfileLabel());

        auth()->logout();

        $this->post('/register', [
            'name' => 'Campus Discente',
            'email' => 'santarem@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'ifpa_outro_campus',
            'institution' => 'IFPA - Santarém',
            'ifpa_bond' => 'discente',
            'curso' => 'Tecnico em Informatica',
            'matricula' => '12345',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ])->assertRedirect(route('dashboard', absolute: false));

        $discente = User::where('email', 'santarem@example.com')->first();
        $this->assertNotNull($discente);
        $this->assertTrue($discente->is_external_participant);
        $this->assertSame('12345', $discente->matricula);
        $this->assertSame('Discente de outro campus', $discente->participantProfileLabel());

        auth()->logout();

        $this->post('/register', [
            'name' => 'Campus Invalido',
            'email' => 'belem-como-externo@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'participant',
            'participant_profile' => 'ifpa_outro_campus',
            'institution' => 'IFPA - Belém',
            'ifpa_bond' => 'tecnico_administrativo',
            'curso' => 'Pesquisa',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ])->assertSessionHasErrors('institution');

        $this->assertGuest();
    }
}
