<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CertificateManualBackfill
{
    /**
     * Marca certificados antigos que o lote não conseguiria emitir.
     */
    public function run(): int
    {
        $updated = 0;

        $updated += DB::table('certificados')
            ->where('tipo', Certificate::TYPE_GUEST)
            ->whereNotNull('user_id')
            ->whereNull('event_guest_id')
            ->where('emitido_manualmente', false)
            ->update(['emitido_manualmente' => true]);

        $events = DB::table('events')->get(['id', 'finalized_at'])->keyBy('id');

        $certificates = DB::table('certificados')
            ->where('emitido_manualmente', false)
            ->orderBy('id')
            ->get();

        foreach ($certificates as $certificate) {
            $event = $events->get($certificate->event_id);
            if (! $event || ! $this->looksManual($certificate, $event)) {
                continue;
            }

            DB::table('certificados')
                ->where('id', $certificate->id)
                ->update(['emitido_manualmente' => true]);
            $updated++;
        }

        return $updated;
    }

    private function looksManual(object $certificate, object $event): bool
    {
        $tipo = (string) $certificate->tipo;

        if (in_array($tipo, [Certificate::TYPE_PRESENTATION, Certificate::TYPE_COAUTHOR], true)) {
            return false;
        }

        if ($event->finalized_at === null) {
            return true;
        }

        if ($certificate->data_emissao !== null
            && Carbon::parse($certificate->data_emissao)->lt(Carbon::parse($event->finalized_at))) {
            return true;
        }

        return match ($tipo) {
            Certificate::TYPE_PARTICIPATION => $this->participationLooksManual($certificate),
            Certificate::TYPE_ACTIVITY => $this->activityLooksManual($certificate),
            Certificate::TYPE_REVIEWER => $this->reviewerLooksManual($certificate),
            Certificate::TYPE_ORGANIZATION => $this->organizationLooksManual($certificate),
            Certificate::TYPE_GUEST => $certificate->event_guest_id === null,
            default => false,
        };
    }

    private function participationLooksManual(object $certificate): bool
    {
        if (! $this->isEnrolledParticipant($certificate)) {
            return true;
        }

        return ! DB::table('presenca_evento')
            ->where('event_id', $certificate->event_id)
            ->where('user_id', $certificate->user_id)
            ->where('presente', true)
            ->exists();
    }

    private function activityLooksManual(object $certificate): bool
    {
        if (! $this->isEnrolledParticipant($certificate) || $certificate->activity_id === null) {
            return true;
        }

        return ! DB::table('presenca_atividade')
            ->where('activity_id', $certificate->activity_id)
            ->where('user_id', $certificate->user_id)
            ->where('presente', true)
            ->exists();
    }

    private function reviewerLooksManual(object $certificate): bool
    {
        if ($certificate->user_id === null) {
            return true;
        }

        return ! DB::table('reviews')
            ->join('works', 'works.id', '=', 'reviews.work_id')
            ->where('works.event_id', $certificate->event_id)
            ->where('reviews.reviewer_user_id', $certificate->user_id)
            ->whereNotNull('reviews.submitted_at')
            ->exists();
    }

    private function organizationLooksManual(object $certificate): bool
    {
        if ($certificate->user_id === null) {
            return true;
        }

        return ! DB::table('event_organizers')
            ->where('event_id', $certificate->event_id)
            ->where('user_id', $certificate->user_id)
            ->exists();
    }

    private function isEnrolledParticipant(object $certificate): bool
    {
        if ($certificate->user_id === null) {
            return false;
        }

        $role = DB::table('users')->where('id', $certificate->user_id)->value('role');
        if ($role !== User::ROLE_PARTICIPANT) {
            return false;
        }

        return DB::table('event_user')
            ->where('event_id', $certificate->event_id)
            ->where('user_id', $certificate->user_id)
            ->exists();
    }
}
