<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\EventGuest;
use App\Models\EventPresence;
use App\Models\Review;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkAuthor;
use App\Models\WorkPresentation;
use App\Notifications\CertificateAvailable;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Image\Cache as DompdfImageCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CertificateIssuer
{
    /** @var array<int, string|null> */
    private array $templateDataUris = [];

    public function __construct(
        private SupabaseObjectClient $objects,
        private CertificateTemplateStore $templates,
    ) {}

    public function batchParticipation(Event $event): int
    {
        $count = 0;
        $presences = EventPresence::query()
            ->where('event_id', $event->id)
            ->where('presente', true)
            ->get();

        foreach ($presences as $presence) {
            $user = User::find($presence->user_id);
            if (! $user || ! $user->isParticipant()) {
                continue;
            }
            if ($this->issueParticipation($user, $event)) {
                $count++;
            }
        }

        return $count;
    }

    public function batchActivity(Activity $activity): int
    {
        $event = $activity->event;

        $count = 0;
        foreach ($activity->activityPresences()->where('presente', true)->cursor() as $presence) {
            $user = User::find($presence->user_id);
            if (! $user || ! $user->isParticipant()) {
                continue;
            }
            if ($this->issueActivity($user, $activity, $event)) {
                $count++;
            }
        }

        return $count;
    }

    public function batchPresentations(Event $event): int
    {
        $event->loadMissing('works.presentation');

        $count = 0;
        $works = Work::query()
            ->where('event_id', $event->id)
            ->whereHas('presentation', fn ($q) => $q->where('attendance_status', WorkPresentation::ATTENDANCE_APRESENTADO))
            ->with(['presentation', 'authors'])
            ->get();

        foreach ($works as $work) {
            $userId = $this->mainPresenterUserId($work);
            if ($userId === null) {
                continue;
            }

            $user = User::find($userId);
            if (! $user || ! $user->isParticipant()) {
                continue;
            }

            if ($this->issuePresentation($user, $work, $event)) {
                $count++;
            }
        }

        return $count;
    }

    public function issueParticipation(User $user, Event $event, bool $manual = false): bool
    {
        if (! $manual && ! $user->isParticipant()) {
            return false;
        }

        if (! $manual && ! $event->isFinalized()) {
            return false;
        }

        $present = EventPresence::query()
            ->where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->where('presente', true)
            ->first();

        if (! $manual && ! $present) {
            return false;
        }

        $channel = CertificateDocument::attendanceChannel($present, $event);
        $contentFingerprint = $this->participationCertificateContentFingerprint($user, $event, $channel);

        $existing = Certificate::query()
            ->where('user_id', $user->id)
            ->where('tipo', Certificate::TYPE_PARTICIPATION)
            ->where('event_id', $event->id)
            ->whereNull('activity_id')
            ->whereNull('work_id')
            ->first();

        if ($existing && (string) ($existing->conteudo_hash ?? '') === $contentFingerprint) {
            if ($manual) {
                $this->markIssuedManually($existing);
                $this->notifyCertificateAvailable($user, $event, Certificate::TYPE_PARTICIPATION, null, null);
            }

            return $manual;
        }

        if ($existing && filled($existing->codigo_validacao)) {
            $code = (string) $existing->codigo_validacao;
            $relativePath = filled($existing->arquivo_pdf)
                ? (string) $existing->arquivo_pdf
                : $this->pdfRelativePath($event->id, $code);
        } else {
            $code = $this->uniqueValidationCode();
            $relativePath = $this->pdfRelativePath($event->id, $code);
        }

        $hours = $event->certificate_total_hours;
        $data = [
            'recipientName' => $user->name,
            'eventTitle' => $event->title,
            'organizer' => $event->certificateOrganizerDisplay(),
            'institution' => $event->certificateInstitutionDisplay(),
            'hours' => $hours !== null ? (string) $hours : '-',
            'activityTitle' => null,
            'activityTypeLabel' => null,
            'workTitle' => null,
            'issuedDate' => now()->format('d/m/Y'),
            'validationCode' => $code,
        ];
        $data = array_merge($data, CertificateDocument::pdfFields($user, $event, $code, Certificate::TYPE_PARTICIPATION, null, $channel));

        $this->writePdf($event, Certificate::TYPE_PARTICIPATION, $data, $relativePath);

        if ($existing) {
            $existing->arquivo_pdf = $relativePath;
            $existing->codigo_validacao = $code;
            $existing->conteudo_hash = $contentFingerprint;
            if ($manual) {
                $existing->emitido_manualmente = true;
            }
            $existing->save();

            if ($manual) {
                $this->notifyCertificateAvailable($user, $event, Certificate::TYPE_PARTICIPATION, null, null);
            }

            return true;
        }

        Certificate::create([
            'user_id' => $user->id,
            'tipo' => Certificate::TYPE_PARTICIPATION,
            'event_id' => $event->id,
            'activity_id' => null,
            'work_id' => null,
            'arquivo_pdf' => $relativePath,
            'codigo_validacao' => $code,
            'conteudo_hash' => $contentFingerprint,
            'data_emissao' => now(),
            'emitido_manualmente' => $manual,
        ]);

        $this->notifyCertificateAvailable($user, $event, Certificate::TYPE_PARTICIPATION, null, null);

        return true;
    }

    private function participationCertificateContentFingerprint(User $user, Event $event, ?string $channel): string
    {
        $hours = $event->certificate_total_hours;

        $payload = [
            'canvas' => CertificateCanvas::revision($event),
            'texto' => CertificateCanvas::sourceText($event, Certificate::TYPE_PARTICIPATION),
            'recipient' => $user->name,
            'eventTitle' => $event->title,
            'organizer' => $event->certificateOrganizerDisplay(),
            'institution' => $event->certificateInstitutionDisplay(),
            'hours' => $hours !== null ? (string) $hours : '',
            'period' => CertificateDocument::period($event),
            'place' => CertificateDocument::attendancePlace($event, $channel),
            'modality' => CertificateDocument::modality($event),
            'matricula' => CertificateDocument::matricula($user),
            'presence' => CertificateDocument::presenceText(Certificate::TYPE_PARTICIPATION, $channel),
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    public function issueActivity(User $user, Activity $activity, Event $event, bool $manual = false): bool
    {
        if (! $manual && ! $user->isParticipant()) {
            return false;
        }

        if ((int) $activity->event_id !== (int) $event->id) {
            return false;
        }

        if (! $manual && ! $event->isFinalized()) {
            return false;
        }

        $presence = $activity->activityPresences()
            ->where('user_id', $user->id)
            ->first();

        if (! $manual && (! $presence || ! $presence->presente)) {
            return false;
        }

        $contentFingerprint = $this->activityCertificateContentFingerprint($user, $activity, $event);

        $existing = Certificate::query()
            ->where('user_id', $user->id)
            ->where('tipo', Certificate::TYPE_ACTIVITY)
            ->where('event_id', $event->id)
            ->where('activity_id', $activity->id)
            ->whereNull('work_id')
            ->first();

        if ($existing && (string) ($existing->conteudo_hash ?? '') === $contentFingerprint) {
            if ($manual) {
                $this->markIssuedManually($existing);
                $this->notifyCertificateAvailable($user, $event, Certificate::TYPE_ACTIVITY, $activity->id, null);
            }

            return $manual;
        }

        if ($existing && filled($existing->codigo_validacao)) {
            $code = (string) $existing->codigo_validacao;
            $relativePath = filled($existing->arquivo_pdf)
                ? (string) $existing->arquivo_pdf
                : $this->pdfRelativePath($event->id, $code);
        } else {
            $code = $this->uniqueValidationCode();
            $relativePath = $this->pdfRelativePath($event->id, $code);
        }

        $hours = $activity->workload_hours;
        $typeLabel = Activity::typeLabels()[$activity->type] ?? $activity->type;

        $data = [
            'recipientName' => $user->name,
            'eventTitle' => $event->title,
            'organizer' => $event->certificateOrganizerDisplay(),
            'institution' => $event->certificateInstitutionDisplay(),
            'hours' => $hours !== null ? (string) $hours : '-',
            'activityTitle' => $activity->title,
            'activityTypeLabel' => $typeLabel,
            'workTitle' => null,
            'issuedDate' => now()->format('d/m/Y'),
            'validationCode' => $code,
        ];
        $data = array_merge($data, CertificateDocument::pdfFields($user, $event, $code, Certificate::TYPE_ACTIVITY, $activity));

        $this->writePdf($event, Certificate::TYPE_ACTIVITY, $data, $relativePath);

        if ($existing) {
            $existing->arquivo_pdf = $relativePath;
            $existing->codigo_validacao = $code;
            $existing->conteudo_hash = $contentFingerprint;
            if ($manual) {
                $existing->emitido_manualmente = true;
            }
            $existing->save();

            if ($manual) {
                $this->notifyCertificateAvailable($user, $event, Certificate::TYPE_ACTIVITY, $activity->id, null);
            }

            return true;
        }

        Certificate::create([
            'user_id' => $user->id,
            'tipo' => Certificate::TYPE_ACTIVITY,
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'work_id' => null,
            'arquivo_pdf' => $relativePath,
            'codigo_validacao' => $code,
            'conteudo_hash' => $contentFingerprint,
            'data_emissao' => now(),
            'emitido_manualmente' => $manual,
        ]);

        $this->notifyCertificateAvailable($user, $event, Certificate::TYPE_ACTIVITY, $activity->id, null);

        return true;
    }

    private function activityCertificateContentFingerprint(User $user, Activity $activity, Event $event): string
    {
        $payload = [
            'canvas' => CertificateCanvas::revision($event),
            'texto' => CertificateCanvas::sourceText($event, Certificate::TYPE_ACTIVITY),
            'recipient' => $user->name,
            'activity' => $activity->title,
            'eventTitle' => $event->title,
            'organizer' => $event->certificateOrganizerDisplay(),
            'institution' => $event->certificateInstitutionDisplay(),
            'hours' => $activity->workload_hours !== null ? (string) $activity->workload_hours : '',
            'period' => CertificateDocument::period($event),
            'activityPeriod' => CertificateDocument::activityPeriod($activity),
            'place' => CertificateDocument::activityPlace($activity, $event),
            'modality' => CertificateDocument::modality($event),
            'matricula' => CertificateDocument::matricula($user),
            'presence' => CertificateDocument::presenceText(Certificate::TYPE_ACTIVITY),
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    public function issuePresentation(User $user, Work $work, Event $event): bool
    {
        if (! $user->isParticipant()) {
            return false;
        }

        if ((int) $work->event_id !== (int) $event->id) {
            return false;
        }

        if (! $event->isFinalized()) {
            return false;
        }

        $presentation = $work->presentation;
        if (! $presentation || $presentation->attendance_status !== WorkPresentation::ATTENDANCE_APRESENTADO) {
            return false;
        }

        if (! $this->userIsMainPresenter($user, $work)) {
            return false;
        }

        if ($work->coordinatorTitle() === '') {
            return false;
        }

        $contentFingerprint = $this->presentationCertificateContentFingerprint($user, $work, $event);

        $existing = Certificate::query()
            ->where('user_id', $user->id)
            ->where('tipo', Certificate::TYPE_PRESENTATION)
            ->where('event_id', $event->id)
            ->whereNull('activity_id')
            ->where('work_id', $work->id)
            ->first();

        if ($existing && (string) ($existing->conteudo_hash ?? '') === $contentFingerprint) {
            return false;
        }

        if ($existing) {
            $code = filled($existing->codigo_validacao)
                ? (string) $existing->codigo_validacao
                : $this->uniqueValidationCode();
            $relativePath = filled($existing->arquivo_pdf)
                ? (string) $existing->arquivo_pdf
                : $this->pdfRelativePath($event->id, $code);
        } else {
            $code = $this->uniqueValidationCode();
            $relativePath = $this->pdfRelativePath($event->id, $code);
        }

        $recipientName = $work->certificateAuthorNames();
        if ($recipientName === '') {
            $mainAuthor = WorkAuthor::query()
                ->where('work_id', $work->id)
                ->where('is_main_author', true)
                ->first();
            $recipientName = $mainAuthor?->author_name ?: $user->name;
        }

        $data = [
            'recipientName' => $recipientName,
            'eventTitle' => $event->title,
            'organizer' => $event->certificateOrganizerDisplay(),
            'institution' => $event->certificateInstitutionDisplay(),
            'activityTitle' => null,
            'activityTypeLabel' => null,
            'workTitle' => $work->displayTitleForPresentationCertificate(),
            'workType' => $work->certificateWorkTypeLabel(),
            'issuedDate' => now()->format('d/m/Y'),
            'validationCode' => $code,
        ];
        $data = array_merge($data, CertificateDocument::pdfFields($user, $event, $code, Certificate::TYPE_PRESENTATION));

        $this->writePdf($event, Certificate::TYPE_PRESENTATION, $data, $relativePath);

        if ($existing) {
            $existing->arquivo_pdf = $relativePath;
            $existing->codigo_validacao = $code;
            $existing->data_emissao = now();
            $existing->conteudo_hash = $contentFingerprint;
            $existing->save();

            return true;
        }

        Certificate::create([
            'user_id' => $user->id,
            'tipo' => Certificate::TYPE_PRESENTATION,
            'event_id' => $event->id,
            'activity_id' => null,
            'work_id' => $work->id,
            'arquivo_pdf' => $relativePath,
            'codigo_validacao' => $code,
            'conteudo_hash' => $contentFingerprint,
            'data_emissao' => now(),
        ]);

        $this->notifyCertificateAvailable($user, $event, Certificate::TYPE_PRESENTATION, null, $work->id);

        return true;
    }

    /**
     * Identifica o texto e metadados que entram no corpo do PDF de apresentação (exceto data de emissão e imagens das assinaturas).
     * Usado para não regenerar nem contar como "processado" quando nada mudou.
     */
    private function presentationCertificateContentFingerprint(User $user, Work $work, Event $event): string
    {
        $recipientName = $work->certificateAuthorNames();
        if ($recipientName === '') {
            $mainAuthor = WorkAuthor::query()
                ->where('work_id', $work->id)
                ->where('is_main_author', true)
                ->first();
            $recipientName = $mainAuthor?->author_name ?: $user->name;
        }

        $payload = [
            'canvas' => CertificateCanvas::revision($event),
            'texto' => CertificateCanvas::sourceText($event, Certificate::TYPE_PRESENTATION),
            'recipient' => $recipientName,
            'eventTitle' => $event->title,
            'organizer' => $event->certificateOrganizerDisplay(),
            'institution' => $event->certificateInstitutionDisplay(),
            'workTitle' => $work->displayTitleForPresentationCertificate(),
            'workType' => $work->certificateWorkTypeLabel(),
            'period' => CertificateDocument::period($event),
            'place' => CertificateDocument::place($event),
            'modality' => CertificateDocument::modality($event),
            'matricula' => CertificateDocument::matricula($user),
            'presence' => CertificateDocument::presence(Certificate::TYPE_PRESENTATION),
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Gerar/atualizar certificados de todas as atividades raiz deste evento (um lote cada).
     */
    public function batchActivitiesForEvent(Event $event): int
    {
        $activities = $event->activities()->whereNull('parent_activity_id')->orderBy('start_at')->get();
        $total = 0;
        foreach ($activities as $activity) {
            $total += $this->batchActivity($activity);
        }

        return $total;
    }

    public function eligibleReviewers(Event $event): Collection
    {
        $ids = Review::query()
            ->whereNotNull('submitted_at')
            ->whereHas('work', fn ($query) => $query->where('event_id', $event->id))
            ->distinct()
            ->pluck('reviewer_user_id');

        return User::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get();
    }

    public function eligibleGuests(Event $event): Collection
    {
        return EventGuest::query()
            ->where('event_id', $event->id)
            ->whereNotNull('role_type')
            ->where('role_type', '!=', '')
            ->orderBy('name')
            ->get();
    }

    public function eligibleOrganization(Event $event): Collection
    {
        return EventGuest::query()
            ->where('event_id', $event->id)
            ->whereIn('role_type', EventGuest::ORGANIZATION_CERTIFICATE_ROLES)
            ->orderBy('name')
            ->get();
    }

    public function eligibleCoauthors(Event $event): Collection
    {
        return WorkAuthor::query()
            ->where('is_main_author', false)
            ->where('author_name', '!=', '')
            ->whereHas('work', function ($query) use ($event) {
                $query->where('event_id', $event->id)
                    ->where('status', Work::STATUS_PRESENTED);
            })
            ->with('work')
            ->orderBy('author_name')
            ->get();
    }

    public function batchReviewers(Event $event): int
    {
        if (! $event->isFinalized()) {
            return 0;
        }

        $count = 0;
        foreach ($this->eligibleReviewers($event) as $user) {
            if ($this->issueReviewer($user, $event)) {
                $count++;
            }
        }

        return $count;
    }

    public function batchGuests(Event $event): int
    {
        if (! $event->isFinalized()) {
            return 0;
        }

        $count = 0;
        foreach ($this->eligibleGuests($event) as $guest) {
            if ($this->issueNamedGuest($guest, $event, Certificate::TYPE_GUEST)) {
                $count++;
            }
        }

        return $count;
    }

    public function batchOrganization(Event $event): int
    {
        if (! $event->isFinalized()) {
            return 0;
        }

        $count = 0;
        foreach ($event->organizers()->get() as $user) {
            if ($this->issueOrganizer($user, $event)) {
                $count++;
            }
        }

        return $count;
    }

    public function batchCoauthors(Event $event): int
    {
        if (! $event->isFinalized()) {
            return 0;
        }

        $count = 0;
        foreach ($this->eligibleCoauthors($event) as $author) {
            if ($this->issueCoauthor($author, $event)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Um item por requisição, para a geração em lote não estourar o tempo do gateway.
     *
     * @return list<array{kind: string, id: int, activity_id?: int, label: string}>
     */
    public function batchTargets(Event $event, string $batch): array
    {
        return match ($batch) {
            'participation' => $this->participationTargets($event),
            'presentations' => array_merge($this->presentationTargets($event), $this->coauthorTargets($event)),
            'activities' => $this->activityTargets($event),
            'reviewers' => $this->userTargets($this->eligibleReviewers($event), 'reviewer'),
            'guests' => $this->guestTargets($event),
            'organization' => $this->userTargets($event->organizers()->get(), 'organization'),
            default => [],
        };
    }

    /**
     * @param  array{kind?: string, id?: int, activity_id?: int}  $target
     */
    public function issueBatchTarget(Event $event, array $target): bool
    {
        $kind = (string) ($target['kind'] ?? '');
        $id = (int) ($target['id'] ?? 0);
        if ($id <= 0) {
            return false;
        }

        return match ($kind) {
            'participation' => $this->issueUserTarget($id, fn (User $user) => $this->issueParticipation($user, $event)),
            'reviewer' => $this->issueUserTarget($id, fn (User $user) => $this->issueReviewer($user, $event)),
            'organization' => $this->issueOrganizerTarget($event, $id),
            'presentation' => $this->issuePresentationTarget($event, $id),
            'coauthor' => $this->issueCoauthorTarget($event, $id),
            'activity' => $this->issueActivityTarget($event, $id, (int) ($target['activity_id'] ?? 0)),
            'guest' => $this->issueGuestTarget($event, $id),
            default => false,
        };
    }

    /**
     * @return list<array{kind: string, id: int, label: string}>
     */
    private function participationTargets(Event $event): array
    {
        $targets = [];
        $presences = EventPresence::query()
            ->where('event_id', $event->id)
            ->where('presente', true)
            ->with('user')
            ->orderBy('id')
            ->get();

        foreach ($presences as $presence) {
            $user = $presence->user;
            if (! $user || ! $user->isParticipant()) {
                continue;
            }
            $targets[] = ['kind' => 'participation', 'id' => (int) $user->id, 'label' => (string) $user->name];
        }

        return $targets;
    }

    /**
     * @return list<array{kind: string, id: int, label: string}>
     */
    private function presentationTargets(Event $event): array
    {
        $works = Work::query()
            ->where('event_id', $event->id)
            ->whereHas('presentation', fn ($q) => $q->where('attendance_status', WorkPresentation::ATTENDANCE_APRESENTADO))
            ->with(['presentation', 'authors'])
            ->orderBy('id')
            ->get();

        $pending = [];
        foreach ($works as $work) {
            $userId = $this->mainPresenterUserId($work);
            if ($userId !== null) {
                $pending[] = [$work, $userId];
            }
        }

        $users = User::query()
            ->whereIn('id', array_column($pending, 1))
            ->get()
            ->keyBy('id');

        $targets = [];
        foreach ($pending as [$work, $userId]) {
            $user = $users->get($userId);
            if (! $user || ! $user->isParticipant()) {
                continue;
            }
            $title = trim((string) $work->title);
            $targets[] = [
                'kind' => 'presentation',
                'id' => (int) $work->id,
                'label' => $title !== '' ? $title : (string) $user->name,
            ];
        }

        return $targets;
    }

    /**
     * @return list<array{kind: string, id: int, label: string}>
     */
    private function coauthorTargets(Event $event): array
    {
        $targets = [];
        foreach ($this->eligibleCoauthors($event) as $author) {
            $targets[] = [
                'kind' => 'coauthor',
                'id' => (int) $author->id,
                'label' => (string) $author->author_name,
            ];
        }

        return $targets;
    }

    /**
     * @return list<array{kind: string, id: int, activity_id: int, label: string}>
     */
    private function activityTargets(Event $event): array
    {
        $targets = [];
        $activities = $event->activities()->whereNull('parent_activity_id')->orderBy('start_at')->orderBy('id')->get();

        foreach ($activities as $activity) {
            $presences = $activity->activityPresences()->where('presente', true)->with('user')->orderBy('id')->get();
            foreach ($presences as $presence) {
                $user = $presence->user;
                if (! $user || ! $user->isParticipant()) {
                    continue;
                }
                $targets[] = [
                    'kind' => 'activity',
                    'id' => (int) $user->id,
                    'activity_id' => (int) $activity->id,
                    'label' => $user->name.' · '.$activity->title,
                ];
            }
        }

        return $targets;
    }

    /**
     * @param  Collection<int, User>  $users
     * @return list<array{kind: string, id: int, label: string}>
     */
    private function userTargets(Collection $users, string $kind): array
    {
        $targets = [];
        foreach ($users as $user) {
            $targets[] = ['kind' => $kind, 'id' => (int) $user->id, 'label' => (string) $user->name];
        }

        return $targets;
    }

    /**
     * @return list<array{kind: string, id: int, label: string}>
     */
    private function guestTargets(Event $event): array
    {
        $targets = [];
        foreach ($this->eligibleGuests($event) as $guest) {
            $targets[] = ['kind' => 'guest', 'id' => (int) $guest->id, 'label' => (string) $guest->name];
        }

        return $targets;
    }

    private function issueUserTarget(int $userId, callable $issue): bool
    {
        $user = User::query()->find($userId);

        return $user ? (bool) $issue($user) : false;
    }

    private function issueOrganizerTarget(Event $event, int $userId): bool
    {
        $user = User::query()->find($userId);
        if (! $user || ! $event->organizers()->where('users.id', $user->id)->exists()) {
            return false;
        }

        return $this->issueOrganizer($user, $event);
    }

    private function issuePresentationTarget(Event $event, int $workId): bool
    {
        $work = Work::query()
            ->where('event_id', $event->id)
            ->whereKey($workId)
            ->with(['presentation', 'authors'])
            ->first();
        if (! $work) {
            return false;
        }

        $userId = $this->mainPresenterUserId($work);
        $user = $userId ? User::query()->find($userId) : null;
        if (! $user) {
            return false;
        }

        return $this->issuePresentation($user, $work, $event);
    }

    private function issueCoauthorTarget(Event $event, int $authorId): bool
    {
        $author = WorkAuthor::query()
            ->whereKey($authorId)
            ->whereHas('work', fn ($query) => $query->where('event_id', $event->id))
            ->first();
        if (! $author) {
            return false;
        }

        return $this->issueCoauthor($author, $event);
    }

    private function issueActivityTarget(Event $event, int $userId, int $activityId): bool
    {
        if ($activityId <= 0) {
            return false;
        }

        $activity = Activity::query()->where('event_id', $event->id)->whereKey($activityId)->first();
        $user = User::query()->find($userId);
        if (! $activity || ! $user) {
            return false;
        }

        return $this->issueActivity($user, $activity, $event);
    }

    private function issueGuestTarget(Event $event, int $guestId): bool
    {
        $guest = EventGuest::query()->where('event_id', $event->id)->whereKey($guestId)->first();
        if (! $guest) {
            return false;
        }

        return $this->issueNamedGuest($guest, $event, Certificate::TYPE_GUEST);
    }

    public function issueReviewer(User $user, Event $event, bool $manual = false): bool
    {
        $hours = $this->optionalEventHours($event, Certificate::TYPE_REVIEWER);
        $body = 'Certificamos que <strong>'.e($user->name).'</strong> atuou como <strong>avaliador</strong> dos trabalhos submetidos ao evento <strong>'.e($event->title).'</strong>'
            .$this->hoursClause($hours)
            .', sob a organização de <strong>'.e($event->certificateOrganizerDisplay()).'</strong>, na instituição <strong>'.e($event->certificateInstitutionDisplay()).'</strong>.';

        return $this->persistOptional(
            $event,
            Certificate::TYPE_REVIEWER,
            'Certificado de avaliador',
            $body,
            ['user_id' => $user->id, 'event_guest_id' => null, 'work_author_id' => null, 'work_id' => null],
            [
                'user_id' => $user->id,
                'recipient_name' => $user->name,
                'recipient_role' => 'Avaliador',
            ],
            $user,
            $user->name,
            'Avaliador',
            $hours,
            null,
            null,
            $manual,
            $manual
        );
    }

    public function issueOrganizer(User $user, Event $event, bool $manual = false): bool
    {
        $hours = $this->optionalEventHours($event, Certificate::TYPE_ORGANIZATION);
        $role = $user->isCoordinator() ? 'Coordenador' : 'Organizador';
        $body = 'Certificamos que <strong>'.e($user->name).'</strong> integrou a organização do evento <strong>'.e($event->title).'</strong>, na função de <strong>'.e($role).'</strong>'
            .$this->hoursClause($hours)
            .', na instituição <strong>'.e($event->certificateInstitutionDisplay()).'</strong>.';

        return $this->persistOptional(
            $event,
            Certificate::TYPE_ORGANIZATION,
            'Certificado de organização',
            $body,
            ['user_id' => $user->id, 'event_guest_id' => null, 'work_author_id' => null, 'work_id' => null],
            [
                'user_id' => $user->id,
                'recipient_name' => $user->name,
                'recipient_role' => $role,
            ],
            $user,
            $user->name,
            $role,
            $hours,
            null,
            null,
            $manual,
            $manual
        );
    }

    public function issueNamedGuest(EventGuest $guest, Event $event, string $tipo): bool
    {
        $account = $guest->relationLoaded('user') ? $guest->user : ($guest->user_id ? User::query()->find($guest->user_id) : null);
        $role = EventGuest::roleTypeLabels()[$guest->role_type] ?? $guest->role_type;
        $hours = $this->optionalEventHours($event, $tipo);
        $function = e($role);

        if ($tipo === Certificate::TYPE_ORGANIZATION) {
            $title = 'Certificado de organização';
            $body = 'Certificamos que <strong>'.e($guest->name).'</strong> integrou a organização do evento <strong>'.e($event->title).'</strong>, na função de <strong>'.$function.'</strong>'
                .$this->hoursClause($hours)
                .', na instituição <strong>'.e($event->certificateInstitutionDisplay()).'</strong>.';
        } else {
            $title = 'Certificado de convidado';
            $body = 'Certificamos que <strong>'.e($guest->name).'</strong> participou como <strong>'.$function.'</strong> do evento <strong>'.e($event->title).'</strong>'
                .$this->hoursClause($hours)
                .', sob a organização de <strong>'.e($event->certificateOrganizerDisplay()).'</strong>, na instituição <strong>'.e($event->certificateInstitutionDisplay()).'</strong>.';
        }

        return $this->persistOptional(
            $event,
            $tipo,
            $title,
            $body,
            ['event_guest_id' => $guest->id],
            [
                'user_id' => $account?->id,
                'event_guest_id' => $guest->id,
                'recipient_name' => $guest->name,
                'recipient_role' => $role,
            ],
            $account,
            $account?->name ?: $guest->name,
            $role,
            $hours,
            null
        );
    }

    public function issueManualGuest(User $user, Event $event, string $roleType): bool
    {
        $role = EventGuest::roleTypeLabels()[$roleType] ?? null;
        if ($role === null || ! in_array($roleType, EventGuest::GUEST_CERTIFICATE_ROLES, true)) {
            return false;
        }

        $hours = $this->optionalEventHours($event, Certificate::TYPE_GUEST);

        return $this->persistOptional(
            $event,
            Certificate::TYPE_GUEST,
            'Certificado de convidado',
            '',
            [
                'user_id' => $user->id,
                'event_guest_id' => null,
                'work_author_id' => null,
                'work_id' => null,
            ],
            [
                'user_id' => $user->id,
                'event_guest_id' => null,
                'recipient_name' => $user->name,
                'recipient_role' => $role,
            ],
            $user,
            $user->name,
            $role,
            $hours,
            null,
            null,
            true,
            true
        );
    }

    public function issueCoauthor(WorkAuthor $author, Event $event): bool
    {
        $work = $author->work ?? $author->work()->first();
        if (! $work) {
            return false;
        }

        $user = $this->accountForCoauthor($author);
        $name = trim((string) $author->author_name);
        $authors = $work->certificateAuthorNames();

        return $this->persistOptional(
            $event,
            Certificate::TYPE_COAUTHOR,
            'Certificado de apresentação',
            '',
            ['work_author_id' => $author->id],
            [
                'user_id' => $user?->id,
                'work_id' => $work->id,
                'work_author_id' => $author->id,
                'recipient_name' => $name,
                'recipient_role' => 'Coautor',
            ],
            $user,
            $name,
            'Coautor',
            null,
            $work->displayTitleForPresentationCertificate(),
            $authors !== '' ? $authors : $name
        );
    }

    /**
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $attributes
     */
    private function persistOptional(
        Event $event,
        string $tipo,
        string $documentTitle,
        string $bodyHtml,
        array $identity,
        array $attributes,
        ?User $notifyUser,
        string $recipientName,
        string $recipientRole,
        ?string $hours,
        ?string $workTitle,
        ?string $bodyName = null,
        bool $resendMail = false,
        bool $manual = false
    ): bool {
        $query = Certificate::query()
            ->where('event_id', $event->id)
            ->where('tipo', $tipo);

        foreach ($identity as $column => $value) {
            if ($value === null) {
                $query->whereNull($column);
            } else {
                $query->where($column, $value);
            }
        }

        $existing = $query->first();
        $workType = $this->certificateWorkType($attributes['work_id'] ?? null);
        $fingerprint = $this->optionalFingerprint($event, $tipo, $recipientName, $recipientRole, $hours, $workTitle, $notifyUser, $bodyName, $workType);

        if ($existing && $existing->conteudo_hash === $fingerprint) {
            if ($manual) {
                $this->markIssuedManually($existing);
            }

            if ($resendMail && $notifyUser) {
                $this->notifyCertificateAvailable($notifyUser, $event, $tipo, null, $attributes['work_id'] ?? null);
            }

            return $resendMail && $notifyUser !== null;
        }

        $code = $existing?->codigo_validacao ?: $this->uniqueValidationCode();
        $relativePath = $this->pdfRelativePath($event->id, $code);
        $textTipo = $tipo === Certificate::TYPE_COAUTHOR ? Certificate::TYPE_PRESENTATION : $tipo;
        $viewData = array_merge([
            'title' => $documentTitle,
            'recipientName' => ($bodyName !== null && $bodyName !== '') ? $bodyName : $recipientName,
            'recipientRole' => $recipientRole,
            'eventTitle' => $event->title,
            'organizer' => $event->certificateOrganizerDisplay(),
            'institution' => $event->certificateInstitutionDisplay(),
            'hours' => $hours ?? '',
            'workTitle' => $workTitle ?? '',
            'workType' => $workType,
            'issuedDate' => now()->format('d/m/Y'),
            'validationCode' => $code,
        ], CertificateDocument::pdfFields($notifyUser, $event, $code, $textTipo));

        $this->writePdf($event, $textTipo, $viewData, $relativePath);

        $payload = array_merge($attributes, [
            'tipo' => $tipo,
            'event_id' => $event->id,
            'arquivo_pdf' => $relativePath,
            'codigo_validacao' => $code,
            'conteudo_hash' => $fingerprint,
            'data_emissao' => now(),
            'emitido_manualmente' => $manual || (bool) ($existing?->emitido_manualmente),
        ]);

        if ($existing) {
            $existing->fill($payload);
            $existing->save();
        } else {
            Certificate::create($payload);
        }

        if ($notifyUser && (! $existing || $resendMail)) {
            $this->notifyCertificateAvailable($notifyUser, $event, $tipo, null, $attributes['work_id'] ?? null);
        }

        return true;
    }

    private function optionalEventHours(Event $event, string $tipo): ?string
    {
        $value = match ($tipo) {
            Certificate::TYPE_REVIEWER => $event->certificate_reviewer_hours,
            Certificate::TYPE_GUEST => $event->certificate_guest_hours,
            Certificate::TYPE_ORGANIZATION => $event->certificate_organization_hours,
            default => null,
        };

        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    private function hoursClause(?string $hours): string
    {
        if ($hours === null || $hours === '' || $hours === '-') {
            return '';
        }

        return ', com carga horária de <strong>'.e($hours).' hora(s)</strong>';
    }

    private function optionalFingerprint(
        Event $event,
        string $tipo,
        string $recipientName,
        string $recipientRole,
        ?string $hours,
        ?string $workTitle,
        ?User $user,
        ?string $bodyName = null,
        string $workType = ''
    ): string {
        $payload = [
            'canvas' => CertificateCanvas::revision($event),
            'texto' => CertificateCanvas::sourceText($event, $tipo),
            'tipo' => $tipo,
            'recipient' => $recipientName,
            'bodyName' => ($bodyName !== null && $bodyName !== '' && $bodyName !== $recipientName) ? $bodyName : null,
            'role' => $recipientRole,
            'eventTitle' => $event->title,
            'organizer' => $event->certificateOrganizerDisplay(),
            'institution' => $event->certificateInstitutionDisplay(),
            'hours' => (string) ($hours ?? ''),
            'workTitle' => (string) ($workTitle ?? ''),
            'workType' => $workType,
            'period' => CertificateDocument::period($event),
            'place' => CertificateDocument::place($event),
            'modality' => CertificateDocument::modality($event),
            'matricula' => $user ? CertificateDocument::matricula($user) : null,
            'presence' => CertificateDocument::presence($tipo),
            'linkedUserId' => $user?->id,
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    private function certificateWorkType(mixed $workId): string
    {
        if ($workId === null || $workId === '') {
            return '';
        }

        $work = Work::query()->find($workId);

        return $work ? $work->certificateWorkTypeLabel() : '';
    }

    private function accountForCoauthor(WorkAuthor $author): ?User
    {
        if ($author->user_id) {
            $linked = User::query()->find($author->user_id);
            if ($linked) {
                return $linked;
            }
        }

        $email = strtolower(trim((string) $author->author_email));
        if ($email === '') {
            return null;
        }

        return User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
    }

    /**
     * Usuário que recebe o certificado de apresentação: apenas o autor principal (quem submeteu / is_main_author).
     */
    private function mainPresenterUserId(Work $work): ?int
    {
        $main = WorkAuthor::query()
            ->where('work_id', $work->id)
            ->where('is_main_author', true)
            ->first();

        if ($main && $main->user_id !== null) {
            return (int) $main->user_id;
        }

        return $work->submitter_user_id ? (int) $work->submitter_user_id : null;
    }

    private function userIsMainPresenter(User $user, Work $work): bool
    {
        $mainId = $this->mainPresenterUserId($work);

        return $mainId !== null && (int) $user->id === $mainId;
    }

    private function markIssuedManually(Certificate $certificate): void
    {
        if ($certificate->emitido_manualmente) {
            return;
        }

        $certificate->emitido_manualmente = true;
        $certificate->save();
    }

    private function notifyCertificateAvailable(User $user, Event $event, string $tipo, ?int $activityId, ?int $workId): void
    {
        $certificate = Certificate::query()
            ->where('user_id', $user->id)
            ->where('tipo', $tipo)
            ->where('event_id', $event->id)
            ->when($activityId !== null, fn ($q) => $q->where('activity_id', $activityId))
            ->when($activityId === null, fn ($q) => $q->whereNull('activity_id'))
            ->when($workId !== null, fn ($q) => $q->where('work_id', $workId))
            ->when($workId === null, fn ($q) => $q->whereNull('work_id'))
            ->latest('id')
            ->first();

        if (! $certificate) {
            return;
        }

        $certificate->setRelation('event', $event);
        EventMailer::notify($user, new CertificateAvailable($certificate));
    }

    private function uniqueValidationCode(): string
    {
        do {
            $code = strtoupper(Str::random(14));
        } while (Certificate::where('codigo_validacao', $code)->exists());

        return $code;
    }

    private function pdfRelativePath(int $eventId, string $code): string
    {
        return 'certificates/'.$eventId.'/'.$code.'.pdf';
    }

    /**
     * @param  array<string, mixed>  $viewData
     */
    private function writePdf(Event $event, string $tipo, array $viewData, string $relativePath): void
    {
        $this->preparePdfRuntime();

        $template = $this->templateDataUri($event);
        if ($template === null) {
            throw new \RuntimeException('O evento não tem modelo de certificado.');
        }

        $viewData['bodyHtml'] = CertificateCanvas::renderText(
            CertificateCanvas::sourceText($event, $tipo),
            CertificateCanvas::varsFrom($viewData)
        );
        $viewData['templateDataUri'] = $template;
        $viewData['layout'] = CertificateCanvas::layout($event);

        $pdf = Pdf::loadView('certificates.pdf.canvas', $viewData);
        $pdf->setPaper('a4', 'landscape');
        $pdf->setOption('enable_font_subsetting', true);

        try {
            $binary = $pdf->output();
        } finally {
            unset($pdf, $viewData);
            DompdfImageCache::clear();
            gc_collect_cycles();
        }

        if ($this->objects->isConfigured()) {
            $bucket = (string) config('services.supabase.bucket_certificates');
            $this->objects->upload($bucket, $relativePath, $binary, 'application/pdf');

            return;
        }

        Storage::disk('public')->makeDirectory(dirname($relativePath));
        Storage::disk('public')->put($relativePath, $binary);
    }

    /**
     * O lote de participação gera um PDF por inscrito no mesmo request.
     * O modelo é uma imagem de página inteira; sem este teto o PHP estoura a memória da instância.
     */
    private function preparePdfRuntime(): void
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);
    }

    private function templateDataUri(Event $event): ?string
    {
        $eventId = (int) $event->id;
        if (! array_key_exists($eventId, $this->templateDataUris)) {
            $this->templateDataUris[$eventId] = $this->templates->dataUri($event);
        }

        return $this->templateDataUris[$eventId];
    }
}
