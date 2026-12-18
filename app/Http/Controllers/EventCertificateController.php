<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityPresence;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\EventGuest;
use App\Models\EventPresence;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkAuthor;
use App\Models\WorkPresentation;
use App\Services\CertificateCanvas;
use App\Services\CertificateDocument;
use App\Services\CertificateIssuer;
use App\Services\CertificateTemplateStore;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventCertificateController extends Controller
{
    public function __construct(
        private CertificateIssuer $certificateIssuer
    ) {}

    public function index(Event $event)
    {
        $this->authorizeCoordinator($event);

        $this->ensureEventPresenceRows($event);

        $participantIds = $event->participantUsers()->pluck('users.id');
        $presences = EventPresence::query()
            ->where('event_id', $event->id)
            ->whereIn('user_id', $participantIds)
            ->get()
            ->keyBy('user_id');

        $certParticipation = Certificate::query()
            ->where('event_id', $event->id)
            ->where('tipo', Certificate::TYPE_PARTICIPATION)
            ->count();
        $certActivity = Certificate::query()
            ->where('event_id', $event->id)
            ->where('tipo', Certificate::TYPE_ACTIVITY)
            ->count();
        $certPresentation = Certificate::query()
            ->where('event_id', $event->id)
            ->where('tipo', Certificate::TYPE_PRESENTATION)
            ->count();

        $activities = $event->activities()->whereNull('parent_activity_id')->orderBy('start_at')->get();

        $presentationWorks = $this->presentationWorksForCertificates($event);

        $participantUsers = $event->participantUsers()->get();
        $texts = CertificateCanvas::texts($event);
        $defaults = [];
        foreach (array_keys(CertificateCanvas::types()) as $tipo) {
            $defaults[$tipo] = CertificateCanvas::defaultPlain($tipo);
            if ($texts[$tipo] === '') {
                $texts[$tipo] = $defaults[$tipo];
            }
        }

        return view('events.certificates.index', [
            'event' => $event,
            'participantUsers' => $participantUsers,
            'presences' => $presences,
            'activities' => $activities,
            'certCounts' => [
                'participation' => $certParticipation,
                'activity' => $certActivity,
                'presentation' => $certPresentation,
            ],
            'presentationWorks' => $presentationWorks,
            'certificateTypes' => CertificateCanvas::types(),
            'certificateTags' => CertificateCanvas::tags(),
            'certificateTexts' => $texts,
            'certificateDefaults' => $defaults,
            'certificateLayout' => CertificateCanvas::layout($event),
            'certificateSample' => [
                'nome' => 'Maria Silva',
                'evento' => (string) $event->title,
                'carga_horaria' => $event->certificate_total_hours !== null ? (string) $event->certificate_total_hours : '20',
                'trabalho' => 'Título do trabalho',
                'tipo_trabalho' => 'Resumo Simples',
                'atividade' => 'Oficina de exemplo',
                'tipo_atividade' => 'oficina',
                'funcao' => 'Avaliador',
                'organizacao' => $event->certificateOrganizerDisplay(),
                'instituicao' => $event->certificateInstitutionDisplay(),
                'periodo' => CertificateDocument::period($event),
                'periodo_atividade' => '06/05/2026, 10:00 às 12:00',
                'local' => CertificateDocument::place($event),
                'modalidade' => CertificateDocument::modality($event),
                'presenca' => 'Presença no evento registrada',
                'matricula' => '2024001234',
                'data' => now()->format('d/m/Y'),
                'codigo' => 'EXEMPLO123456',
            ],
            'certificateSampleQr' => CertificateDocument::qrDataUri(CertificateDocument::validationUrl('EXEMPLO123456')),
            'globalCertificatesBlockMessage' => $this->globalCertificateBlockedMessage($event),
            'participationBatchBlock' => $this->participationBatchReadyMessage($event),
            'presentationsBatchBlock' => $event->acceptsSubmissions()
                ? $this->presentationsBatchReadyMessage($event)
                : null,
            'activitiesBatchBlock' => $this->activitiesBatchReadyMessage($event),
            'activityAttendanceCompleteById' => $this->activityAttendanceCompleteMap($participantIds, $activities),
            'optionalCertificateBlock' => $this->optionalCertificateReadyMessage($event),
            'manualCertificateBlock' => $this->manualCertificateBlockedMessage($event),
            'manualCertificateTestMode' => ! $event->isFinalized() && Event::flowUnlocked(),
            'manualSectionNumber' => $event->acceptsSubmissions() ? 6 : 5,
            'manualCertificateTypes' => $this->manualCertificateTypes(),
            'manualGuestRoles' => collect(EventGuest::GUEST_CERTIFICATE_ROLES)
                ->mapWithKeys(fn (string $role) => [$role => EventGuest::roleTypeLabels()[$role]])
                ->all(),
            'optionalEligible' => [
                'reviewers' => $this->certificateIssuer->eligibleReviewers($event)->count(),
                'guests' => $this->certificateIssuer->eligibleGuests($event)->count(),
                'organization' => $event->organizers()->count(),
                'coauthors' => $this->certificateIssuer->eligibleCoauthors($event)->count(),
            ],
            'optionalIssued' => [
                'reviewers' => Certificate::query()->where('event_id', $event->id)->where('tipo', Certificate::TYPE_REVIEWER)->count(),
                'guests' => Certificate::query()->where('event_id', $event->id)->where('tipo', Certificate::TYPE_GUEST)->count(),
                'organization' => Certificate::query()->where('event_id', $event->id)->where('tipo', Certificate::TYPE_ORGANIZATION)->count(),
                'coauthors' => Certificate::query()->where('event_id', $event->id)->where('tipo', Certificate::TYPE_COAUTHOR)->count(),
            ],
        ]);
    }

    /**
     * Presença na apresentação (por trabalho), em lote nesta tela.
     */
    public function updatePresentationCertificateRows(Request $request, Event $event)
    {
        $this->authorizeCoordinator($event);

        if (! $event->acceptsSubmissions()) {
            abort(404);
        }

        $data = $request->validate([
            'rows' => ['required', 'array'],
            'rows.*.work_id' => ['required', 'integer', Rule::exists('works', 'id')->where('event_id', $event->id)],
            'rows.*.attendance_status' => ['required', Rule::in([
                WorkPresentation::ATTENDANCE_APRESENTADO,
                WorkPresentation::ATTENDANCE_AUSENTE,
            ])],
        ]);

        $worksById = Work::query()
            ->where('event_id', $event->id)
            ->whereIn('id', collect($data['rows'])->pluck('work_id'))
            ->get()
            ->keyBy('id');

        foreach ($data['rows'] as $idx => $row) {
            if (($row['attendance_status'] ?? '') !== WorkPresentation::ATTENDANCE_APRESENTADO) {
                continue;
            }

            $listed = $worksById->get($row['work_id']);
            if ($listed && $listed->coordinatorTitle() === '') {
                throw ValidationException::withMessages([
                    "rows.$idx.attendance_status" => 'Defina o título deste trabalho na lista de trabalhos, em Editar trabalho, antes de marcar como Apresentado.',
                ]);
            }
        }

        $updated = 0;

        foreach ($data['rows'] as $row) {
            $work = Work::query()
                ->where('event_id', $event->id)
                ->whereKey($row['work_id'])
                ->with('presentation')
                ->first();

            if (! $work || ! $work->presentation) {
                continue;
            }

            if (! in_array($work->status, [
                Work::STATUS_SCHEDULED,
                Work::STATUS_PRESENTED,
                Work::STATUS_ABSENT,
                Work::STATUS_PUBLISHED_ANNALS,
            ], true)) {
                continue;
            }

            $work->presentation->attendance_status = $row['attendance_status'];
            $work->presentation->save();

            if ($row['attendance_status'] === WorkPresentation::ATTENDANCE_APRESENTADO) {
                $work->status = Work::STATUS_PRESENTED;
            } else {
                $work->status = Work::STATUS_ABSENT;
            }

            $work->save();

            $updated++;
        }

        return back()->with([
            'msg' => $updated > 0
                ? "Gravado com sucesso. {$updated} trabalho(s) atualizado(s): presença."
                : 'Nenhum cartão foi atualizado. Confira se o status da submissão permite edição ou se os dados já estavam iguais.',
            'saved_ok' => $updated > 0,
        ]);
    }

    public function updateEventPresence(Request $request, Event $event)
    {
        $this->authorizeCoordinator($event);

        $participantIds = $event->participantUsers()->pluck('users.id')->all();
        $isHybrid = $event->modality === 'Híbrido';
        $isOnline = $event->modality === 'Online';
        $presentIds = collect($request->input('presente', []))->map(fn ($id) => (int) $id)->all();
        $inPersonIds = collect($request->input('presente_presencial', []))->map(fn ($id) => (int) $id)->all();
        $onlineIds = collect($request->input('presente_online', []))->map(fn ($id) => (int) $id)->all();

        foreach ($participantIds as $uid) {
            $uid = (int) $uid;
            if ($isHybrid) {
                $inPerson = in_array($uid, $inPersonIds, true);
                $online = in_array($uid, $onlineIds, true);
            } elseif ($isOnline) {
                $inPerson = false;
                $online = in_array($uid, $presentIds, true);
            } else {
                $inPerson = in_array($uid, $presentIds, true);
                $online = false;
            }

            EventPresence::updateOrCreate(
                ['event_id' => $event->id, 'user_id' => $uid],
                [
                    'presente' => $inPerson || $online,
                    'presente_presencial' => $inPerson,
                    'presente_online' => $online,
                    'marcado_por' => auth()->id(),
                    'data_marcacao' => now(),
                ]
            );
        }

        return back()->with([
            'msg' => 'Gravado com sucesso. Lista de presença geral do evento.',
            'saved_ok' => true,
        ]);
    }

    public function activityAttendance(Event $event, Activity $activity)
    {
        $this->authorizeCoordinator($event);
        if ((int) $activity->event_id !== (int) $event->id) {
            abort(404);
        }

        $participantUsers = $event->participantUsers()->get(['users.id', 'users.name', 'users.email']);
        $presences = ActivityPresence::query()
            ->where('activity_id', $activity->id)
            ->whereIn('user_id', $participantUsers->pluck('id'))
            ->get()
            ->keyBy('user_id');

        return view('events.certificates.activity-presence', [
            'event' => $event,
            'activity' => $activity,
            'participantUsers' => $participantUsers,
            'presences' => $presences,
        ]);
    }

    public function updateActivityPresence(Request $request, Event $event, Activity $activity)
    {
        $this->authorizeCoordinator($event);
        if ((int) $activity->event_id !== (int) $event->id) {
            abort(404);
        }

        $participantIds = $event->participantUsers()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $allowed = array_fill_keys($participantIds, true);
        $splitIds = preg_split('/\s*,\s*/', (string) $request->input('presentes'), -1, PREG_SPLIT_NO_EMPTY);
        $rawIds = $request->exists('presentes')
            ? (is_array($splitIds) ? $splitIds : [])
            : $request->input('presente', []);
        $presentSet = [];
        foreach ($rawIds as $id) {
            $id = (int) $id;
            if (isset($allowed[$id])) {
                $presentSet[$id] = true;
            }
        }

        if ($participantIds !== []) {
            $now = now();
            $actor = auth()->id();
            $rows = [];
            foreach ($participantIds as $uid) {
                $rows[] = [
                    'user_id' => $uid,
                    'activity_id' => $activity->id,
                    'presente' => isset($presentSet[$uid]),
                    'marcado_por' => $actor,
                    'data_marcacao' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                ActivityPresence::query()->upsert(
                    $chunk,
                    ['user_id', 'activity_id'],
                    ['presente', 'marcado_por', 'data_marcacao', 'updated_at']
                );
            }
        }

        return back()->with([
            'presence_msg' => 'Presença salva.',
            'saved_ok' => true,
        ]);
    }

    public function storeTemplate(Request $request, Event $event)
    {
        $this->authorizeCoordinator($event);

        $request->validate([
            'template' => ['required', 'file', 'max:40960'],
        ], [
            'template.required' => 'Escolha o arquivo do modelo.',
            'template.max' => 'O modelo pode ter no máximo 40 MB.',
        ]);

        $upload = $request->file('template');
        $extension = strtolower((string) $upload?->getClientOriginalExtension());
        if (! in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            throw ValidationException::withMessages([
                'template' => 'Envie o modelo em PDF, JPG ou PNG.',
            ]);
        }

        try {
            app(CertificateTemplateStore::class)->store($event, $request->file('template'));
        } catch (\Throwable $exception) {
            $message = trim($exception->getMessage());
            throw ValidationException::withMessages([
                'template' => $message !== ''
                    ? $message
                    : 'Não foi possível gravar o modelo. Tente de novo com um PDF de uma página, ou com JPG ou PNG.',
            ]);
        }

        $event->refresh();
        $width = (int) $event->certificate_template_width;
        $height = (int) $event->certificate_template_height;

        return back()->with([
            'msg' => 'Modelo gravado em '.$width.' × '.$height.' pixels. O recomendado para impressão nítida é 1754 × 1240, em paisagem.',
            'saved_ok' => true,
        ]);
    }

    public function showTemplate(Event $event)
    {
        $this->authorizeCoordinator($event);

        $file = app(CertificateTemplateStore::class)->read($event);
        if ($file === null) {
            abort(404);
        }

        return response($file['binary'], 200, [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, max-age=60',
        ]);
    }

    public function updateCanvas(Request $request, Event $event)
    {
        $this->authorizeCoordinator($event);

        $data = $request->validate([
            'texts' => ['required', 'string'],
            'layout' => ['required', 'string'],
        ]);

        $texts = json_decode($data['texts'], true);
        $layout = json_decode($data['layout'], true);
        if (! is_array($texts) || ! is_array($layout)) {
            throw ValidationException::withMessages([
                'texts' => 'Não foi possível ler os textos do certificado.',
            ]);
        }

        $clean = [];
        foreach (array_keys(CertificateCanvas::types()) as $tipo) {
            $value = trim((string) ($texts[$tipo] ?? ''));
            if (mb_strlen($value) > 4000) {
                throw ValidationException::withMessages([
                    'texts' => 'O texto de um dos certificados passou de 4000 caracteres.',
                ]);
            }
            $clean[$tipo] = $value;
        }

        $event->certificate_texts = $clean;
        $event->certificate_layout = CertificateCanvas::normalizeLayout($layout);
        $event->save();

        return back()->with([
            'msg' => 'Textos, aparência e posições do certificado gravados.',
            'saved_ok' => true,
        ]);
    }

    public function generateParticipation(Event $event)
    {
        $this->authorizeCoordinator($event);

        if ($msg = $this->participationBatchReadyMessage($event)) {
            return $this->redirectWhenBatchBlocked($event, $msg);
        }

        return $this->finishCertificateBatch(
            fn () => $this->certificateIssuer->batchParticipation($event),
            'Geração em lote (participação): %d certificado(s) emitido(s) ou atualizado(s). O e-mail sai só na primeira emissão.',
            'Geração em lote (participação): nenhum PDF novo. O certificado já existente só é regravado quando o texto muda.'
        );
    }

    public function generateActivity(Event $event, Activity $activity)
    {
        $this->authorizeCoordinator($event);
        if ((int) $activity->event_id !== (int) $event->id) {
            abort(404);
        }

        return back()->with('msg', 'Os certificados de atividade só podem ser emitidos em lote. Use o botão «Gerar certificados de atividades» na mesma página.');
    }

    public function generateActivitiesAll(Event $event)
    {
        $this->authorizeCoordinator($event);

        if ($msg = $this->activitiesBatchReadyMessage($event)) {
            return $this->redirectWhenBatchBlocked($event, $msg);
        }

        return $this->finishCertificateBatch(
            fn () => $this->certificateIssuer->batchActivitiesForEvent($event),
            'Geração em lote (atividades): %d certificado(s) emitido(s) ou atualizado(s). O e-mail sai só na primeira emissão.',
            'Geração em lote (atividades): nenhum PDF novo. O certificado já existente só é regravado quando o texto muda, e só sai para quem teve a presença marcada.'
        );
    }

    public function generatePresentations(Event $event)
    {
        $this->authorizeCoordinator($event);

        if (! $event->acceptsSubmissions()) {
            return back()->with('msg', 'Este evento não aceita submissão de trabalhos.');
        }

        if ($msg = $this->presentationsBatchReadyMessage($event)) {
            return $this->redirectWhenBatchBlocked($event, $msg);
        }

        return $this->finishCertificateBatch(
            fn () => $this->certificateIssuer->batchPresentations($event)
                + $this->certificateIssuer->batchCoauthors($event),
            'Geração em lote (apresentação): %d certificado(s) emitido(s) ou PDF atualizado(s), incluindo os coautores com o mesmo texto.',
            'Geração em lote (apresentação): nada a emitir ou atualizar. Verifique trabalhos «Apresentado», dados salvos na lista ou se o conteúdo já coincide com o certificado emitido.'
        );
    }

    public function generateBatchPlan(Request $request, Event $event)
    {
        $this->authorizeCoordinator($event);

        $batch = (string) $request->validate([
            'batch' => ['required', Rule::in($this->certificateBatchNames())],
        ])['batch'];

        if ($message = $this->batchBlockedMessage($event, $batch)) {
            return response()->json(['ok' => false, 'message' => $message], 422);
        }

        $targets = $this->certificateIssuer->batchTargets($event, $batch);

        return response()->json([
            'ok' => true,
            'total' => count($targets),
            'targets' => $targets,
        ]);
    }

    public function generateBatchItem(Request $request, Event $event)
    {
        $this->authorizeCoordinator($event);

        $data = $request->validate([
            'batch' => ['required', Rule::in($this->certificateBatchNames())],
            'kind' => ['required', 'string', 'max:40'],
            'id' => ['required', 'integer', 'min:1'],
            'activity_id' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($message = $this->batchBlockedMessage($event, $data['batch'])) {
            return response()->json(['ok' => false, 'message' => $message], 422);
        }

        if (! $this->batchAllowsKind($data['batch'], $data['kind'])) {
            return response()->json(['ok' => false, 'message' => 'Este item não pertence ao lote escolhido.'], 422);
        }

        try {
            $updated = $this->certificateIssuer->issueBatchTarget($event, $data);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'ok' => false,
                'message' => $this->certificateBatchError($exception),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'updated' => $updated,
        ]);
    }

    public function generateBatchNotice(Request $request, Event $event)
    {
        $this->authorizeCoordinator($event);

        $data = $request->validate([
            'batch' => ['required', Rule::in($this->certificateBatchNames())],
            'updated' => ['required', 'integer', 'min:0'],
            'stopped' => ['sometimes', 'boolean'],
            'message' => ['nullable', 'string', 'max:400'],
        ]);

        $stopped = (bool) ($data['stopped'] ?? false);
        $message = $stopped
            ? trim((string) ($data['message'] ?? ''))
            : $this->batchResultMessage($data['batch'], (int) $data['updated']);

        if ($message === '') {
            $message = 'A geração parou antes do fim. Os certificados já gravados continuam na lista. Clique em gerar de novo para continuar.';
        }

        session()->flash('msg', $message);

        return response()->json(['ok' => true]);
    }

    public function updateOptionalCertificates(Request $request, Event $event)
    {
        $this->authorizeCoordinator($event);

        $data = $request->validate([
            'certificate_reviewer_hours' => ['required', 'numeric', 'min:0.5', 'max:99999'],
            'certificate_guest_hours' => ['required', 'numeric', 'min:0.5', 'max:99999'],
            'certificate_organization_hours' => ['required', 'numeric', 'min:0.5', 'max:99999'],
        ], [
            'certificate_reviewer_hours.required' => 'Informe a carga horária do certificado de avaliador.',
            'certificate_guest_hours.required' => 'Informe a carga horária do certificado de convidado.',
            'certificate_organization_hours.required' => 'Informe a carga horária do certificado de organização.',
            'certificate_reviewer_hours.min' => 'A carga horária do certificado de avaliador precisa ser de pelo menos 0,5.',
            'certificate_guest_hours.min' => 'A carga horária do certificado de convidado precisa ser de pelo menos 0,5.',
            'certificate_organization_hours.min' => 'A carga horária do certificado de organização precisa ser de pelo menos 0,5.',
        ]);

        $event->fill($data);
        $event->save();

        return back()->with([
            'msg' => 'Gravado com sucesso. Cargas horárias de avaliador, convidado e organização.',
            'saved_ok' => true,
        ]);
    }

    public function generateReviewers(Event $event)
    {
        if ($event->certificate_reviewer_hours === null) {
            return back()->with('msg', 'Informe a carga horária do certificado de avaliador na edição do evento.');
        }

        return $this->generateOptional(
            $event,
            'avaliador',
            fn () => $this->certificateIssuer->batchReviewers($event)
        );
    }

    public function generateGuests(Event $event)
    {
        if ($event->certificate_guest_hours === null) {
            return back()->with('msg', 'Informe a carga horária do certificado de convidado na edição do evento.');
        }

        return $this->generateOptional(
            $event,
            'convidado',
            fn () => $this->certificateIssuer->batchGuests($event)
        );
    }

    public function generateOrganization(Event $event)
    {
        if ($event->certificate_organization_hours === null) {
            return back()->with('msg', 'Informe a carga horária do certificado de organização na edição do evento.');
        }

        return $this->generateOptional(
            $event,
            'organização',
            fn () => $this->certificateIssuer->batchOrganization($event)
        );
    }

    public function generateCoauthors(Event $event)
    {
        return $this->generateOptional(
            $event,
            'coautor',
            fn () => $this->certificateIssuer->batchCoauthors($event)
        );
    }

    public function generateManual(Request $request, Event $event)
    {
        $this->authorizeCoordinator($event);

        if ($msg = $this->manualCertificateBlockedMessage($event)) {
            return $this->redirectWhenBatchBlocked($event, $msg);
        }

        $request->merge([
            'emails' => collect($request->input('emails', []))
                ->map(fn ($email) => trim((string) $email))
                ->filter(fn (string $email) => $email !== '')
                ->values()
                ->all(),
        ]);

        $data = $request->validate([
            'tipo' => ['required', Rule::in(array_keys($this->manualCertificateTypes()))],
            'activity_id' => ['nullable', 'integer'],
            'guest_role' => ['nullable', 'string', Rule::in(EventGuest::GUEST_CERTIFICATE_ROLES)],
            'emails' => ['required', 'array', 'min:1'],
            'emails.*' => ['required', 'email'],
        ], [
            'tipo.required' => 'Escolha o tipo de certificado.',
            'tipo.in' => 'Escolha participação, atividade, avaliador, convidado ou organização.',
            'emails.required' => 'Informe o e-mail de ao menos uma conta.',
            'emails.min' => 'Informe o e-mail de ao menos uma conta.',
            'emails.*.email' => 'Informe um e-mail válido.',
        ]);

        $emails = collect($data['emails'])
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->unique()
            ->values();

        $users = User::query()
            ->where(function ($query) use ($emails) {
                foreach ($emails as $email) {
                    $query->orWhereRaw('LOWER(email) = ?', [$email]);
                }
            })
            ->get()
            ->keyBy(fn (User $user) => strtolower((string) $user->email));

        $missing = $emails->reject(fn (string $email) => $users->has($email))->values();
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'emails' => 'Não existe conta com este e-mail: '.$missing->implode(', ').'. A pessoa precisa criar a conta antes.',
            ]);
        }

        $tipo = (string) $data['tipo'];
        $activity = null;

        if ($tipo === Certificate::TYPE_ACTIVITY) {
            $activity = Activity::query()
                ->where('event_id', $event->id)
                ->whereNull('parent_activity_id')
                ->find((int) ($data['activity_id'] ?? 0));

            if (! $activity) {
                throw ValidationException::withMessages([
                    'activity_id' => 'Escolha uma atividade deste evento.',
                ]);
            }

            if ($activity->workload_hours === null) {
                return back()->with('msg', 'Informe a carga horária do certificado desta atividade antes de gerar.');
            }
        } elseif ($msg = $this->manualCertificateHoursMessage($event, $tipo)) {
            return back()->with('msg', $msg);
        }

        if ($tipo === Certificate::TYPE_GUEST && ! filled($data['guest_role'] ?? null)) {
            throw ValidationException::withMessages([
                'guest_role' => 'Escolha a função que entra no certificado de convidado.',
            ]);
        }

        $label = $this->manualCertificateTypes()[$tipo];

        return $this->finishCertificateBatch(
            function () use ($users, $tipo, $event, $activity, $data) {
                $count = 0;
                foreach ($users as $user) {
                    $issued = match ($tipo) {
                        Certificate::TYPE_PARTICIPATION => $this->certificateIssuer->issueParticipation($user, $event, true),
                        Certificate::TYPE_ACTIVITY => $this->certificateIssuer->issueActivity($user, $activity, $event, true),
                        Certificate::TYPE_REVIEWER => $this->certificateIssuer->issueReviewer($user, $event, true),
                        Certificate::TYPE_GUEST => $this->certificateIssuer->issueManualGuest($user, $event, (string) $data['guest_role']),
                        Certificate::TYPE_ORGANIZATION => $this->certificateIssuer->issueOrganizer($user, $event, true),
                        default => false,
                    };

                    if ($issued) {
                        $count++;
                    }
                }

                return $count;
            },
            "Geração manual ({$label}): %d certificado(s). O e-mail foi enviado para as contas informadas.",
            "Geração manual ({$label}): nenhum certificado foi emitido."
        );
    }

    public function issuedList(Event $event)
    {
        $this->authorizeCoordinator($event);

        $certificates = Certificate::query()
            ->where('event_id', $event->id)
            ->with(['user', 'eventGuest', 'workAuthor', 'work'])
            ->orderByDesc('data_emissao')
            ->get();

        return view('events.certificates.issued', compact('event', 'certificates'));
    }

    public function updateCertificateMeta(Request $request, Event $event)
    {
        $this->authorizeCoordinator($event);

        $rules = [];

        if ($request->has('certificate_total_hours')) {
            $rules['certificate_total_hours'] = ['nullable', 'numeric', 'min:0', 'max:99999'];
        }
        if ($request->has('certificate_organizer')) {
            $rules['certificate_organizer'] = ['nullable', 'string', 'max:255'];
        }
        if ($request->has('certificate_institution')) {
            $rules['certificate_institution'] = ['nullable', 'string', 'max:500'];
        }

        if ($rules === []) {
            return back()->with([
                'msg' => 'Nenhum campo enviado para atualização. Marque pelo menos uma alteração antes de Salvar.',
                'saved_ok' => false,
            ]);
        }

        /** @var array<string, mixed> $data */
        $data = $request->validate($rules);

        if (array_key_exists('certificate_total_hours', $data)) {
            $event->certificate_total_hours = $data['certificate_total_hours'] ?? null;
        }
        if (array_key_exists('certificate_organizer', $data)) {
            $event->certificate_organizer = $data['certificate_organizer'] ?? null;
        }
        if (array_key_exists('certificate_institution', $data)) {
            $event->certificate_institution = $data['certificate_institution'] ?? null;
        }

        $event->save();

        return back()->with([
            'msg' => 'Gravado com sucesso. '.$this->certificateMetaSavedMessage($request),
            'saved_ok' => true,
        ]);
    }

    private function certificateMetaSavedMessage(Request $request): string
    {
        $hours = $request->has('certificate_total_hours');
        $texts = $request->has('certificate_organizer') || $request->has('certificate_institution');

        if ($hours && $texts) {
            return 'Textos de organização, instituição e carga horária de participação.';
        }

        if ($hours) {
            return 'Carga horária da participação geral.';
        }

        return 'Organização e instituição nos PDFs.';
    }

    public function updateActivityWorkload(Request $request, Event $event, Activity $activity)
    {
        $this->authorizeCoordinator($event);
        if ((int) $activity->event_id !== (int) $event->id) {
            abort(404);
        }

        $data = $request->validate([
            'workload_hours' => ['nullable', 'numeric', 'min:0', 'max:99999'],
        ]);

        $activity->workload_hours = $data['workload_hours'] ?? null;
        $activity->save();

        return back()->with([
            'msg' => 'Gravado com sucesso. Carga horária do certificado desta atividade.',
            'saved_ok' => true,
        ]);
    }

    private function optionalCertificateReadyMessage(Event $event): ?string
    {
        if ($m = $this->globalCertificateBlockedMessage($event)) {
            return $m;
        }

        if (! $event->isFinalized()) {
            return 'Conclua a finalização do evento antes de emitir avaliador, convidado, organização ou coautor.';
        }

        return null;
    }

    private function generateOptional(Event $event, string $label, callable $batch)
    {
        $this->authorizeCoordinator($event);

        if ($msg = $this->optionalCertificateReadyMessage($event)) {
            return $this->redirectWhenBatchBlocked($event, $msg);
        }

        return $this->finishCertificateBatch(
            $batch,
            "Geração ({$label}): %d certificado(s) emitido(s) ou PDF atualizado(s).",
            "Geração ({$label}): nenhum certificado novo. Quem já tem o PDF atual fica como está; confira a lista de elegíveis."
        );
    }

    /**
     * @return list<string>
     */
    private function certificateBatchNames(): array
    {
        return ['participation', 'presentations', 'activities', 'reviewers', 'guests', 'organization'];
    }

    private function batchBlockedMessage(Event $event, string $batch): ?string
    {
        return match ($batch) {
            'participation' => $this->participationBatchReadyMessage($event),
            'presentations' => $event->acceptsSubmissions()
                ? $this->presentationsBatchReadyMessage($event)
                : 'Este evento não aceita submissão de trabalhos.',
            'activities' => $this->activitiesBatchReadyMessage($event),
            'reviewers' => $event->certificate_reviewer_hours === null
                ? 'Informe a carga horária do certificado de avaliador na edição do evento.'
                : $this->optionalCertificateReadyMessage($event),
            'guests' => $event->certificate_guest_hours === null
                ? 'Informe a carga horária do certificado de convidado na edição do evento.'
                : $this->optionalCertificateReadyMessage($event),
            'organization' => $event->certificate_organization_hours === null
                ? 'Informe a carga horária do certificado de organização na edição do evento.'
                : $this->optionalCertificateReadyMessage($event),
            default => 'Lote de certificados desconhecido.',
        };
    }

    private function batchAllowsKind(string $batch, string $kind): bool
    {
        $allowed = match ($batch) {
            'participation' => ['participation'],
            'presentations' => ['presentation', 'coauthor'],
            'activities' => ['activity'],
            'reviewers' => ['reviewer'],
            'guests' => ['guest'],
            'organization' => ['organization'],
            default => [],
        };

        return in_array($kind, $allowed, true);
    }

    private function batchResultMessage(string $batch, int $count): string
    {
        [$success, $empty] = match ($batch) {
            'participation' => [
                'Geração em lote (participação): %d certificado(s) emitido(s) ou atualizado(s). O e-mail sai só na primeira emissão.',
                'Geração em lote (participação): nenhum PDF novo. O certificado já existente só é regravado quando o texto muda.',
            ],
            'presentations' => [
                'Geração em lote (apresentação): %d certificado(s) emitido(s) ou PDF atualizado(s), incluindo os coautores com o mesmo texto.',
                'Geração em lote (apresentação): nada a emitir ou atualizar. Verifique trabalhos «Apresentado», dados salvos na lista ou se o conteúdo já coincide com o certificado emitido.',
            ],
            'activities' => [
                'Geração em lote (atividades): %d certificado(s) emitido(s) ou atualizado(s). O e-mail sai só na primeira emissão.',
                'Geração em lote (atividades): nenhum PDF novo. O certificado já existente só é regravado quando o texto muda, e só sai para quem teve a presença marcada.',
            ],
            'reviewers' => [
                'Geração (avaliador): %d certificado(s) emitido(s) ou PDF atualizado(s).',
                'Geração (avaliador): nenhum certificado novo. Quem já tem o PDF atual fica como está; confira a lista de elegíveis.',
            ],
            'guests' => [
                'Geração (convidado): %d certificado(s) emitido(s) ou PDF atualizado(s).',
                'Geração (convidado): nenhum certificado novo. Quem já tem o PDF atual fica como está; confira a lista de elegíveis.',
            ],
            'organization' => [
                'Geração (organização): %d certificado(s) emitido(s) ou PDF atualizado(s).',
                'Geração (organização): nenhum certificado novo. Quem já tem o PDF atual fica como está; confira a lista de elegíveis.',
            ],
            default => ['%d certificado(s).', 'Nenhum certificado foi emitido.'],
        };

        return $count > 0 ? sprintf($success, $count) : $empty;
    }

    /**
     * @param  callable(): int  $batch
     */
    private function finishCertificateBatch(callable $batch, string $success, string $empty)
    {
        try {
            $count = (int) $batch();
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('msg', $this->certificateBatchError($exception));
        }

        return back()->with('msg', $count > 0 ? sprintf($success, $count) : $empty);
    }

    private function certificateBatchError(\Throwable $exception): string
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'não tem modelo de certificado')) {
            return 'O modelo do certificado não foi encontrado no armazenamento. Envie o arquivo de novo na seção do modelo.';
        }

        if (str_contains($message, 'Falha ao enviar objeto ao Supabase')) {
            return 'O PDF foi montado, mas não foi possível gravá-lo no armazenamento. Confira o bucket certificates e tente de novo.';
        }

        return 'Não foi possível gerar os certificados. Tente de novo.';
    }

    private function participationBatchReadyMessage(Event $event): ?string
    {
        if ($m = $this->globalCertificateBlockedMessage($event)) {
            return $m;
        }

        if (! $event->isFinalized()) {
            return 'Para manter conformidade institucional, conclua a etapa de finalização do evento antes de emitir os certificados de participação geral.';
        }

        if ($event->certificate_total_hours === null) {
            return 'Informe a carga horária do certificado de participação na criação ou na edição do evento.';
        }

        if (! $this->eventPresenceSavedForAllParticipants($event)) {
            return 'Clique em «Salvar presença geral» na lista da participação (mesma seção da carga horária) para registrar todas as marcações antes de emitir.';
        }

        $hasPresentParticipant = EventPresence::query()
            ->where('event_id', $event->id)
            ->where('presente', true)
            ->whereHas('user', fn ($q) => $q->where('role', User::ROLE_PARTICIPANT))
            ->exists();

        if (! $hasPresentParticipant) {
            return 'Para prosseguir com a emissão, é obrigatório registrar como presente pelo menos um participante devidamente inscrito neste evento.';
        }

        return null;
    }

    private function presentationsBatchReadyMessage(Event $event): ?string
    {
        if ($m = $this->globalCertificateBlockedMessage($event)) {
            return $m;
        }

        if (! $event->isFinalized()) {
            return 'A emissão em lote de certificados de apresentação de trabalhos fica disponível somente após a finalização formal do evento pelo coordenador.';
        }

        return $this->presentationCertificatesDataIncompleteMessage($event);
    }

    private function activitiesBatchReadyMessage(Event $event): ?string
    {
        if ($m = $this->globalCertificateBlockedMessage($event)) {
            return $m;
        }

        if (! $event->isFinalized()) {
            return 'Os certificados por atividade somente podem ser emitidos depois da finalização do evento pelo coordenador.';
        }

        if ($this->rootActivitiesCount($event) > 0 && ! $this->allRootActivitiesHaveWorkloadForCertificate($event)) {
            return 'Informe a carga horária do certificado em cada atividade, na criação ou na edição do evento, antes de gerar.';
        }

        if (! $this->activityPresencesSavedForAllRootActivities($event)) {
            return 'Para liberar a emissão por atividade, confirme que a presença de todos os participantes foi registrada e salva em cada atividade do cronograma.';
        }

        return null;
    }

    private function redirectWhenBatchBlocked(Event $event, string $message)
    {
        if ($this->globalCertificateBlockedMessage($event) !== null) {
            return back();
        }

        return back()->with('msg', $message);
    }

    /**
     * @return array<string, string>
     */
    private function manualCertificateTypes(): array
    {
        return [
            Certificate::TYPE_PARTICIPATION => 'Participação',
            Certificate::TYPE_ACTIVITY => 'Atividade',
            Certificate::TYPE_REVIEWER => 'Avaliador',
            Certificate::TYPE_GUEST => 'Convidado',
            Certificate::TYPE_ORGANIZATION => 'Organização',
        ];
    }

    private function manualCertificateBlockedMessage(Event $event): ?string
    {
        if ($message = $this->globalCertificateBlockedMessage($event)) {
            return $message;
        }

        if (! $event->isFinalized() && ! Event::flowUnlocked()) {
            return 'Finalize o evento para gerar certificados manuais.';
        }

        return null;
    }

    private function manualCertificateHoursMessage(Event $event, string $tipo): ?string
    {
        return match ($tipo) {
            Certificate::TYPE_PARTICIPATION => $event->certificate_total_hours === null
                ? 'Informe a carga horária do certificado de participação na criação ou na edição do evento.'
                : null,
            Certificate::TYPE_REVIEWER => $event->certificate_reviewer_hours === null
                ? 'Informe a carga horária do certificado de avaliador na edição do evento.'
                : null,
            Certificate::TYPE_GUEST => $event->certificate_guest_hours === null
                ? 'Informe a carga horária do certificado de convidado na edição do evento.'
                : null,
            Certificate::TYPE_ORGANIZATION => $event->certificate_organization_hours === null
                ? 'Informe a carga horária do certificado de organização na edição do evento.'
                : null,
            default => null,
        };
    }

    /** Requisito comum antes de gerar qualquer tipo de certificado deste evento. */
    private function globalCertificateBlockedMessage(Event $event): ?string
    {
        if (! filled($event->certificate_template_path)) {
            return 'Envie o modelo visual do certificado (PDF, JPG ou PNG, já com assinaturas, logos e imagens) antes de gerar qualquer certificado.';
        }

        return null;
    }

    private function eventPresenceSavedForAllParticipants(Event $event): bool
    {
        $participantIds = $event->participantUsers()->pluck('users.id');

        if ($participantIds->isEmpty()) {
            return true;
        }

        foreach ($participantIds as $userId) {
            $row = EventPresence::query()
                ->where('event_id', $event->id)
                ->where('user_id', $userId)
                ->first();

            if (! $row || $row->data_marcacao === null) {
                return false;
            }
        }

        return true;
    }

    private function presentationCertificatesDataIncompleteMessage(Event $event): ?string
    {
        foreach ($this->presentationWorksForCertificates($event) as $work) {
            $pres = $work->presentation;
            if (! $pres) {
                continue;
            }

            $status = $pres->attendance_status;

            if ($status === WorkPresentation::ATTENDANCE_APRESENTADO) {
                if ($work->coordinatorTitle() === '') {
                    return 'Para cada trabalho como «Apresentado», defina o título na lista de trabalhos, em Editar trabalho, antes de gerar.';
                }

                $presenterId = $this->presentationMainPresenterUserId($work);

                if ($presenterId === null) {
                    return 'Revise os trabalhos «Apresentado»: há registro sem autor principal vinculado a usuário no sistema.';
                }

                $user = User::find($presenterId);

                if (! $user || ! $user->isParticipant()) {
                    return 'Um ou mais trabalhos «Apresentado» indicam autor principal que não está inscrito como participante.';
                }
            }
        }

        return null;
    }

    private function rootActivitiesCount(Event $event): int
    {
        return $event->activities()->whereNull('parent_activity_id')->count();
    }

    private function allRootActivitiesHaveWorkloadForCertificate(Event $event): bool
    {
        foreach ($event->activities()->whereNull('parent_activity_id')->cursor() as $activity) {
            if ($activity->workload_hours === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Trabalhos com apresentação agendada e status compatível com certificado (lista da tela e do emissor).
     *
     * @return Collection<int, Work>
     */
    private function presentationWorksForCertificates(Event $event): Collection
    {
        if (! $event->acceptsSubmissions()) {
            return collect();
        }

        return Work::query()
            ->where('event_id', $event->id)
            ->whereIn('status', [
                Work::STATUS_SCHEDULED,
                Work::STATUS_PRESENTED,
                Work::STATUS_ABSENT,
                Work::STATUS_PUBLISHED_ANNALS,
            ])
            ->whereHas('presentation')
            ->with(['presentation', 'submitter'])
            ->orderByRaw("CASE WHEN title IS NOT NULL AND title <> '' THEN 0 ELSE 1 END")
            ->orderBy('title')
            ->get();
    }

    private function presentationMainPresenterUserId(Work $work): ?int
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

    private function activityPresencesSavedForAllRootActivities(Event $event): bool
    {
        $participantIds = $event->participantUsers()->pluck('users.id');

        if ($participantIds->isEmpty()) {
            return true;
        }

        $rootIds = $event->activities()->whereNull('parent_activity_id')->pluck('id');

        if ($rootIds->isEmpty()) {
            return true;
        }

        foreach ($rootIds as $activityId) {
            if (! $this->participantActivityPresenceRowsMarked($participantIds, (int) $activityId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  Collection<int, int|string>  $participantIds
     * @param  Collection<int, Activity>  $activities
     * @return array<int, bool>
     */
    private function activityAttendanceCompleteMap(Collection $participantIds, Collection $activities): array
    {
        $map = [];

        foreach ($activities as $activity) {
            $activityId = (int) $activity->id;

            if ($participantIds->isEmpty()) {
                $map[$activityId] = true;

                continue;
            }

            $map[$activityId] = $this->participantActivityPresenceRowsMarked($participantIds, $activityId);
        }

        return $map;
    }

    /**
     * @param  Collection<int, int|string>  $participantIds
     */
    private function participantActivityPresenceRowsMarked(Collection $participantIds, int $activityId): bool
    {
        foreach ($participantIds as $userId) {
            $row = ActivityPresence::query()
                ->where('activity_id', $activityId)
                ->where('user_id', $userId)
                ->first();

            if (! $row || $row->data_marcacao === null) {
                return false;
            }
        }

        return true;
    }

    private function authorizeCoordinator(Event $event): void
    {
        if (! auth()->user()?->managesEvent($event)) {
            abort(403);
        }
    }

    private function ensureEventPresenceRows(Event $event): void
    {
        foreach ($event->participantUsers()->pluck('users.id') as $uid) {
            EventPresence::firstOrCreate(
                ['event_id' => $event->id, 'user_id' => $uid],
                ['presente' => false]
            );
        }
    }
}
