<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $viewer = $request->user();
        $role = (string) $request->query('papel', '');
        $email = strtolower(trim((string) $request->query('email', '')));

        $canDesignate = $viewer->isCoordinator() || $viewer->organizedEvents()->exists();

        $allowed = match (true) {
            $canDesignate => [User::ROLE_PARTICIPANT, User::ROLE_GUEST, User::ROLE_ORGANIZER, 'conta'],
            $viewer->isParticipant() => [User::ROLE_PARTICIPANT],
            default => [],
        };

        if (! in_array($role, $allowed, true)) {
            abort(403);
        }

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'found' => false,
                'message' => 'Informe um e-mail válido.',
            ]);
        }

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        $acceptsAnyAccount = in_array($role, [User::ROLE_GUEST, User::ROLE_ORGANIZER, 'conta'], true);

        if (! $user || (! $acceptsAnyAccount && $user->role !== $role)) {
            $message = match ($role) {
                User::ROLE_GUEST, User::ROLE_ORGANIZER, 'conta' => 'Não existe conta com este e-mail. A pessoa precisa criar a conta antes.',
                default => 'Não existe conta de participante com este e-mail. A pessoa precisa criar a conta antes.',
            };

            return response()->json([
                'found' => false,
                'message' => $message,
            ]);
        }

        return response()->json([
            'found' => true,
            'name' => $user->name,
            'email' => $user->email,
            'institution' => $user->isParticipant() ? $user->participantAffiliationForWorks() : null,
        ]);
    }
}
