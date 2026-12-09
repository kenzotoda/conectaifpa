<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Review;
use App\Models\ReviewScore;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkAuthor;
use App\Models\WorkReviewer;
use App\Models\WorkVersion;
use App\Notifications\WorkSubmitted;
use App\Services\EventMailer;
use App\Services\WorkScoreService;
use App\Support\XlsxWorkbook;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkController extends Controller
{
    private const ACCEPTED_FILE_MIMES = 'pdf,doc,docx,odt';

    private const ACCEPTED_FILE_MAX_KB = 10240;

    private const WORK_LIST_PER_PAGE = 25;

    public function myWorks()
    {
        $user = auth()->user();

        $works = Work::with(['event', 'authors'])
            ->where('submitter_user_id', $user->id)
            ->orderByDesc('created_at')
            ->paginate(self::WORK_LIST_PER_PAGE)
            ->withQueryString();

        $coauthoredWorks = Work::with(['event', 'authors', 'submitter'])
            ->whereUserIsCoauthor($user)
            ->orderByDesc('created_at')
            ->paginate(self::WORK_LIST_PER_PAGE, ['*'], 'coautor')
            ->withQueryString();

        return view('works.my', compact('works', 'coauthoredWorks'));
    }

    public function indexByEvent($eventId)
    {
        $event = Event::findOrFail($eventId);

        if (! auth()->user()?->managesEvent($event)) {
            abort(403, 'Acesso negado.');
        }

        $works = Work::with(['submitter', 'authors', 'decisionByUser'])
            ->withCount([
                'reviewerAssignments',
                'reviewerAssignments as reviewer_assignments_completed_count' => static function ($q) {
                    $q->where('status', WorkReviewer::STATUS_COMPLETED);
                },
            ])
            ->where('event_id', $event->id)
            ->orderBy('id')
            ->get();

        $distributionAllowed = $event->reviewersEvaluationWindowOpen();

        $eligibleForDistributionStatuses = [
            Work::STATUS_SUBMITTED,
            Work::STATUS_UNDER_REVIEW,
            Work::STATUS_CONFLICT,
            Work::STATUS_ACCEPTED_WITH_CORRECTIONS,
        ];

        $eligibleWorksCount = Work::query()
            ->where('event_id', $event->id)
            ->whereIn('status', $eligibleForDistributionStatuses)
            ->count();

        $selectedReviewerIds = collect(old('reviewer_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
        $selectedReviewers = $selectedReviewerIds->isEmpty()
            ? collect()
            : User::query()
                ->whereIn('id', $selectedReviewerIds)
                ->get(['id', 'name', 'email']);

        $minReviewers = $event->minReviewersPerWork();
        $maxReviewers = $event->maxReviewersPerWork();
        $coordinatorActsAsReviewer = $event->coordinatorActsAsReviewer();
        $coordinatorReviewLocked = $coordinatorActsAsReviewer && WorkReviewer::query()
            ->where('reviewer_user_id', $event->user_id)
            ->where('status', WorkReviewer::STATUS_COMPLETED)
            ->whereHas('work', fn ($query) => $query->where('event_id', $event->id))
            ->exists();

        if (
            $coordinatorActsAsReviewer
            && $distributionAllowed
            && $event->acceptsSubmissions()
            && $event->workSubmissionDeadlinePassed()
        ) {
            $pendingCoordinatorLinks = Work::query()
                ->where('event_id', $event->id)
                ->whereIn('status', $eligibleForDistributionStatuses)
                ->where('submitter_user_id', '!=', $event->user_id)
                ->whereDoesntHave('reviewerAssignments', function ($query) use ($event) {
                    $query->where('reviewer_user_id', $event->user_id);
                })
                ->exists();

            if ($pendingCoordinatorLinks) {
                session()->now(
                    'msg',
                    app(ReviewController::class)->assignCoordinatorAsReviewer($event)
                );
            }
        }

        return view('works.index', compact(
            'event',
            'works',
            'selectedReviewers',
            'minReviewers',
            'maxReviewers',
            'distributionAllowed',
            'eligibleWorksCount',
            'coordinatorActsAsReviewer',
            'coordinatorReviewLocked'
        ));
    }

    public function searchReviewers(Request $request, Event $event)
    {
        if (! auth()->user()?->managesEvent($event)) {
            abort(403, 'Acesso negado.');
        }

        $email = strtolower(trim((string) $request->query('email', '')));
        $email = str_replace(['%', '_'], '', $email);

        if (mb_strlen($email) < 3) {
            return response()->json(['results' => []]);
        }

        $users = User::query()
            ->whereRaw('LOWER(email) LIKE ?', ['%'.$email.'%'])
            ->orderBy('email')
            ->limit(8)
            ->get(['id', 'name', 'email']);

        return response()->json([
            'results' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ])->values(),
        ]);
    }

    public function exportByEvent($eventId)
    {
        $event = Event::findOrFail($eventId);

        if (! auth()->user()?->managesEvent($event)) {
            abort(403, 'Acesso negado.');
        }

        $works = Work::with('submitter')
            ->where('event_id', $event->id)
            ->orderBy('id')
            ->get();

        $labels = Work::workTypeLabels();
        $rows = [['ID', 'TRABALHO', 'AUTOR PRINCIPAL', 'TIPO']];
        $sequence = 0;

        foreach ($works as $work) {
            $sequence++;
            $rows[] = [
                $sequence,
                $work->listTitleCompact(true),
                $work->submitter->name ?? 'não informado',
                $labels[$work->work_type] ?? (string) $work->work_type,
            ];
        }

        $slug = Str::slug((string) $event->title);
        $sheet = XlsxWorkbook::make('Trabalhos', $rows);
        $filename = 'trabalhos-'.($slug !== '' ? $slug : 'evento-'.$event->id).'.'.$sheet['extension'];

        return response($sheet['body'], 200, [
            'Content-Type' => $sheet['mime'],
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function create($eventId)
    {
        $event = Event::findOrFail($eventId);
        $this->ensureCanSubmitToEvent($event);

        return view('works.create', [
            'event' => $event,
            'workTypes' => $this->availableWorkTypesForEvent($event),
        ]);
    }

    public function store(Request $request, $eventId)
    {
        $event = Event::findOrFail($eventId);
        $this->ensureCanSubmitToEvent($event);

        $data = $request->validate(array_merge($this->studentSubmitRules(), [
            'title' => ['required', 'string', 'max:1200'],
        ]), array_merge($this->messages(), [
            'title.required' => 'Informe o título do trabalho.',
            'title.max' => 'O título do trabalho pode ter no máximo 1200 caracteres.',
        ]));
        $this->ensureAcceptedWorkType($event, $data['work_type']);

        $title = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\r\n\t]+/', ' ', $data['title'])) ?? '');
        if ($title === '') {
            return back()->withErrors(['title' => 'Informe o título do trabalho.'])->withInput();
        }

        if (! $request->hasFile('file') || ! $request->file('file')->isValid()) {
            return back()->withErrors(['file' => 'Envie um arquivo válido (PDF, DOC, DOCX ou ODT).'])->withInput();
        }

        $submitter = auth()->user();
        $manualCoauthors = $this->normalizedManualCoauthors($request, $submitter);
        $filePath = $this->uploadWorkFile($request->file('file'));

        try {
            $work = DB::transaction(function () use ($data, $event, $filePath, $submitter, $manualCoauthors, $title) {
                $work = Work::create([
                    'event_id' => $event->id,
                    'submitter_user_id' => $submitter->id,
                    'title' => mb_strlen($title) <= 255 ? $title : mb_substr($title, 0, 255),
                    'certificate_presentation_title' => $title,
                    'abstract' => null,
                    'work_type' => $data['work_type'],
                    'file_path' => $filePath,
                    'status' => Work::STATUS_SUBMITTED,
                ]);

                $this->syncAuthorsFromSubmission($work, $submitter, $manualCoauthors);

                $this->createVersionSnapshot(
                    work: $work,
                    filePath: $filePath,
                    changeLog: 'Versão inicial submetida pelo autor.',
                    uploadedByUserId: auth()->id()
                );

                return $work;
            });
        } catch (\Throwable $e) {
            $this->deleteFileFromStorage($filePath);
            throw $e;
        }

        EventMailer::notify($submitter, new WorkSubmitted($work));

        return redirect()->route('works.my')->with('msg', 'Trabalho submetido com sucesso!');
    }

    public function show($workId, WorkScoreService $scoreService)
    {
        $work = Work::with([
            'event',
            'submitter',
            'authors',
            'presentation',
            'reviews.reviewer',
            'reviewerAssignments.reviewer',
            'decisionByUser',
        ])
            ->findOrFail($workId);

        [, $isCoordinator, $isAssignedReviewer, $isCoauthor] = $this->resolveWorkAccess($work);

        $reviewRecommendations = $work->reviews
            ->whereNotNull('submitted_at')
            ->pluck('recommendation')
            ->filter()
            ->unique()
            ->values();

        $hasReviewConflict = $reviewRecommendations->count() > 1;

        $assignmentReviewerIds = $work->reviewerAssignments->pluck('reviewer_user_id')->all();
        $submittedReviewerIds = $work->reviews
            ->whereNotNull('submitted_at')
            ->pluck('reviewer_user_id')
            ->unique()
            ->all();
        $allReviewersCompleted = count($assignmentReviewerIds) > 0
            && count(array_diff($assignmentReviewerIds, $submittedReviewerIds)) === 0;

        $computedFinalScoreAverage = $scoreService->calculateFinalScore($work);

        $showCoordinatorDecisionForm = $this->shouldShowCoordinatorDecisionForm(
            $work,
            $allReviewersCompleted
        );

        return view('works.show', compact(
            'work',
            'isCoordinator',
            'isAssignedReviewer',
            'isCoauthor',
            'hasReviewConflict',
            'allReviewersCompleted',
            'computedFinalScoreAverage',
            'showCoordinatorDecisionForm'
        ));
    }

    public function download($workId)
    {
        $work = Work::with('event')->findOrFail($workId);
        [$isOwner, $isCoordinator, $isAssignedReviewer, $isCoauthor] = $this->resolveWorkAccess($work);

        if (! $isOwner && ! $isCoordinator && ! $isAssignedReviewer && ! $isCoauthor) {
            abort(403, 'Acesso negado.');
        }

        if ($isAssignedReviewer && ! $work->event->workSubmissionDeadlinePassed()) {
            abort(403, 'O download do trabalho para avaliação só é liberado após o encerramento do prazo de submissão.');
        }

        if ($isAssignedReviewer && ! $work->event->reviewersEvaluationWindowOpen()) {
            $completed = Review::query()
                ->where('work_id', $work->id)
                ->where('reviewer_user_id', auth()->id())
                ->whereNotNull('submitted_at')
                ->exists();
            if (! $completed) {
                abort(403, $work->event->hasReviewDeadline()
                    ? 'O prazo de avaliação encerrou. Não é mais possível baixar o trabalho para nova avaliação.'
                    : 'O período do evento encerrou. Não é mais possível baixar o trabalho para nova avaliação.');
            }
        }

        if (empty($work->file_path) && empty($work->final_version_file_path)) {
            abort(404, 'Arquivo não encontrado.');
        }

        if (filled($work->final_version_file_path) && $work->final_version_validated_at !== null) {
            $officialBucket = (string) config('services.supabase.bucket_official_works');
            if ($officialBucket !== '') {
                $response = $this->fetchFileFromBuckets((string) $work->final_version_file_path, [$officialBucket]);
                if ($response !== null) {
                    $officialName = (string) $work->final_version_file_path;
                    $extension = $this->extensionFromFilename($officialName);
                    $downloadName = 'trabalho_'.$work->id.'_oficial.'.$extension;

                    return response($response->body(), 200, [
                        'Content-Type' => $this->mimeFromExtension($extension),
                        'Content-Disposition' => 'attachment; filename="'.$downloadName.'"',
                    ]);
                }
            }
        }

        if (empty($work->file_path)) {
            abort(404, 'Arquivo não encontrado.');
        }

        $buckets = collect([
            config('services.supabase.bucket_corrected_works'),
            config('services.supabase.bucket_works'),
            config('services.supabase.bucket'),
            config('services.supabase.bucket_events'),
        ])->filter()->unique()->values()->all();

        $response = $this->fetchFileFromBuckets($work->file_path, $buckets);
        if ($response === null) {
            abort(404, 'Não foi possível baixar o arquivo do trabalho.');
        }

        $extension = $this->extensionFromFilename($work->file_path);
        $downloadName = 'trabalho_'.$work->id.'.'.$extension;

        return response($response->body(), 200, [
            'Content-Type' => $this->mimeFromExtension($extension),
            'Content-Disposition' => 'attachment; filename="'.$downloadName.'"',
        ]);
    }

    public function downloadCoordinatorFeedback($workId)
    {
        $work = Work::with('event')->findOrFail($workId);

        $isOwner = $work->submitter_user_id === auth()->id();
        $isCoordinator = auth()->user()?->managesEvent($work->event) ?? false;

        if (! $isOwner && ! $isCoordinator) {
            abort(403, 'Acesso negado.');
        }

        if (empty($work->coordinator_feedback_file_path)) {
            abort(404, 'Arquivo de feedback não encontrado.');
        }

        $bucket = (string) config('services.supabase.bucket_coordinator_to_participant');
        $response = $this->fetchFileFromBuckets($work->coordinator_feedback_file_path, [$bucket]);
        if ($response === null) {
            abort(404, 'Não foi possível baixar o arquivo de feedback.');
        }

        $extension = $this->extensionFromFilename($work->coordinator_feedback_file_path);
        $downloadName = 'feedback_coordenacao_trabalho_'.$work->id.'.'.$extension;

        return response($response->body(), 200, [
            'Content-Type' => $this->mimeFromExtension($extension),
            'Content-Disposition' => 'attachment; filename="'.$downloadName.'"',
        ]);
    }

    public function updateType(Request $request, $workId)
    {
        $work = Work::with(['event', 'submitter', 'authors'])->findOrFail($workId);

        if (! auth()->user()?->managesEvent($work->event)) {
            abort(403, 'Acesso negado.');
        }

        if (! $work->submitter) {
            abort(422, 'Este trabalho não tem autor principal.');
        }

        $allowed = array_keys(Work::workTypeLabels());
        foreach ($work->event->acceptedWorkTypes() as $type) {
            $allowed[] = (string) $type;
        }
        if (filled($work->work_type)) {
            $allowed[] = (string) $work->work_type;
        }
        $allowed = array_values(array_unique($allowed));

        $data = $request->validate([
            'title' => ['required', 'string', 'max:1200'],
            'work_type' => ['required', 'string', 'max:255', Rule::in($allowed)],
            'coauthors_manual' => ['nullable', 'array', 'max:15'],
            'coauthors_manual.*.author_name' => ['nullable', 'string', 'max:255'],
            'coauthors_manual.*.author_email' => ['nullable', 'email', 'max:255'],
            'coauthors_manual.*.institution' => ['nullable', 'string', 'max:255'],
        ], [
            'title.required' => 'Informe o título do trabalho.',
            'title.max' => 'O título do trabalho pode ter no máximo 1200 caracteres.',
            'work_type.required' => 'Selecione o tipo de trabalho.',
            'work_type.in' => 'Tipo de trabalho inválido.',
            'coauthors_manual.max' => 'Informe no máximo 15 coautores.',
        ]);

        $title = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\r\n\t]+/', ' ', $data['title'])) ?? '');
        if ($title === '') {
            return back()->withErrors(['title' => 'Informe o título do trabalho.'])->withInput();
        }

        $mainAuthor = $work->authors->firstWhere('is_main_author', true);
        $shouldSyncCoauthors = $request->exists('coauthors_manual') || $request->filled('editing_work_id');
        $manualCoauthors = $shouldSyncCoauthors
            ? $this->normalizedManualCoauthors($request, $work->submitter, $mainAuthor)
            : null;

        DB::transaction(function () use ($work, $title, $data, $manualCoauthors) {
            $work->certificate_presentation_title = $title;
            $work->title = mb_strlen($title) <= 255 ? $title : mb_substr($title, 0, 255);
            $work->work_type = $data['work_type'];
            $work->save();

            if ($manualCoauthors !== null) {
                $this->syncCoauthorsPreservingMainAuthor($work, $manualCoauthors);
            }
        });

        return back()->with('msg', 'Trabalho atualizado.');
    }

    public function edit($workId)
    {
        $work = Work::with(['event', 'authors', 'submitter'])->findOrFail($workId);
        $this->ensureCanEdit($work);

        $manualCoauthorRows = $work->authors
            ->filter(fn (WorkAuthor $a) => ! $a->is_main_author)
            ->map(fn (WorkAuthor $a) => [
                'author_name' => $a->author_name,
                'author_email' => $a->author_email ?? '',
                'institution' => $a->institution ?? '',
            ])
            ->values()
            ->all();

        return view('works.edit', [
            'work' => $work,
            'event' => $work->event,
            'workTypes' => $this->availableWorkTypesForEvent($work->event, $work->work_type),
            'manualCoauthorRows' => $manualCoauthorRows,
        ]);
    }

    public function update(Request $request, $workId)
    {
        $work = Work::with('authors', 'event', 'submitter')->findOrFail($workId);
        $this->ensureCanEdit($work);

        $data = $request->validate($this->studentSubmitRules($work->id), $this->messages());
        $this->ensureAcceptedWorkType($work->event, $data['work_type']);

        $manualCoauthors = $this->normalizedManualCoauthors($request, $work->submitter);

        $newPath = null;
        if ($request->hasFile('file') && $request->file('file')->isValid()) {
            $newPath = $this->uploadWorkFile($request->file('file'));
        }

        $previousFilePath = $newPath ? $work->file_path : null;

        try {
            DB::transaction(function () use ($work, $data, $newPath, $manualCoauthors) {
                if ($newPath) {
                    $work->file_path = $newPath;
                }

                $work->work_type = $data['work_type'];
                $work->save();

                $this->syncAuthorsFromSubmission($work, $work->submitter, $manualCoauthors);

                if ($newPath) {
                    $this->createVersionSnapshot(
                        work: $work,
                        filePath: $newPath,
                        changeLog: 'Arquivo atualizado pelo autor durante a janela de submissão.',
                        uploadedByUserId: auth()->id()
                    );
                }
            });
        } catch (\Throwable $e) {
            if ($newPath) {
                $this->deleteFileFromStorage($newPath);
            }
            throw $e;
        }

        if ($previousFilePath !== null && $previousFilePath !== '') {
            $this->deleteFileFromStorage($previousFilePath);
        }

        return redirect()->route('works.show', $work->id)->with('msg', 'Trabalho atualizado com sucesso!');
    }

    public function submitCorrection(Request $request, $workId)
    {
        $work = Work::with(['event', 'reviewerAssignments'])->findOrFail($workId);
        $this->ensureCanSubmitCorrection($work);

        $data = $request->validate([
            'file' => 'required|file|mimes:'.self::ACCEPTED_FILE_MIMES.'|max:'.self::ACCEPTED_FILE_MAX_KB,
            'correction_change_log' => 'nullable|string|max:3000',
        ], [
            'file.required' => 'Envie a versão corrigida do trabalho.',
            'file.mimes' => 'O arquivo de correção deve estar em PDF, DOC, DOCX ou ODT.',
            'file.max' => 'O arquivo de correção deve ter no máximo 10MB.',
        ]);

        $newPath = $this->uploadCorrectedWorkFile($request->file('file'));
        $previousFilePath = $work->file_path;

        $reviewsByReviewer = Review::query()
            ->where('work_id', $work->id)
            ->get()
            ->keyBy(fn (Review $r) => (int) $r->reviewer_user_id);

        $storageCleanupPaths = [];
        $assignmentStates = [];

        foreach ($work->reviewerAssignments as $assignment) {
            $rid = (int) $assignment->reviewer_user_id;
            $review = $reviewsByReviewer->get($rid);
            $mustReevaluate = $review !== null
                && $review->submitted_at !== null
                && $review->recommendation === Review::RECOMMENDATION_ACCEPT_WITH_CORRECTIONS;

            $newStatus = WorkReviewer::STATUS_COMPLETED;
            if ($mustReevaluate) {
                if (filled($review->feedback_file_path)) {
                    $storageCleanupPaths[] = (string) $review->feedback_file_path;
                }
                if (filled($review->refined_correction_file_path)) {
                    $storageCleanupPaths[] = (string) $review->refined_correction_file_path;
                }
                $newStatus = WorkReviewer::STATUS_ASSIGNED;
                $priorSnapshot = $this->resolvePriorEvaluationScoreFromReview($review);
                $assignment->prior_evaluation_score = $priorSnapshot;
            } else {
                $assignment->prior_evaluation_score = null;
            }
            $assignmentStates[] = [$assignment, $mustReevaluate === true ? $review : null, $newStatus];
        }

        DB::transaction(function () use ($work, $newPath, $data, $assignmentStates) {
            foreach ($assignmentStates as [$assignment, $reviewToDrop, $newStatus]) {
                if ($reviewToDrop !== null) {
                    $reviewToDrop->scores()->delete();
                    $reviewToDrop->delete();
                }
                $assignment->status = $newStatus;
                $assignment->save();
            }

            $work->file_path = $newPath;
            $work->status = Work::STATUS_UNDER_REVIEW;
            $work->correction_submitted_at = now();
            $work->correction_status = 'submitted';
            $work->correction_change_log = $data['correction_change_log'] ?? null;
            // Mantém decision_at/decision_by para exibir o encaminhamento anterior (aceito com correções) durante a reavaliação.
            $work->author_feedback = null;
            $work->coordinator_feedback_file_path = null;
            $work->save();

            $this->createVersionSnapshot(
                work: $work,
                filePath: $newPath,
                changeLog: $data['correction_change_log'] ?? 'Versão corrigida enviada pelo autor.',
                uploadedByUserId: auth()->id()
            );
        });

        foreach (array_unique($storageCleanupPaths) as $path) {
            if ($path !== '') {
                $this->deleteFileFromStorage($path);
            }
        }

        if ($previousFilePath !== null && $previousFilePath !== '' && $previousFilePath !== $newPath) {
            $this->deleteFileFromStorage($previousFilePath);
        }

        return back()->with('msg', 'Versão corrigida enviada com sucesso. O trabalho voltou para reavaliação.');
    }

    /**
     * Nota global da primeira avaliação antes de remover o parecer na reavaliação de correções.
     * Cobre valores crus em SQLite e fallback à média de critérios, se existir.
     */
    private function resolvePriorEvaluationScoreFromReview(Review $review): ?float
    {
        $review->loadMissing('scores');

        $raw = $review->getRawOriginal('score');
        if ($raw !== null && $raw !== '' && is_numeric($raw)) {
            return round((float) $raw, 2);
        }

        $attr = $review->score;
        if ($attr !== null && $attr !== '' && is_numeric((string) $attr)) {
            return round((float) $attr, 2);
        }

        if ($review->scores->isNotEmpty()) {
            $avg = (float) $review->scores->avg(fn (ReviewScore $s) => (float) $s->score);

            return round($avg, 2);
        }

        return null;
    }

    public function destroy($workId)
    {
        $work = Work::with(['event', 'reviews', 'versions'])->findOrFail($workId);
        $event = $work->event;

        if (! auth()->user()?->managesEvent($event)) {
            abort(403, 'Acesso negado.');
        }

        DB::transaction(function () use ($work) {
            foreach ($work->reviews as $rev) {
                if ($rev->feedback_file_path) {
                    $this->deleteFileFromStorage((string) $rev->feedback_file_path);
                }
                if ($rev->refined_correction_file_path) {
                    $this->deleteFileFromStorage((string) $rev->refined_correction_file_path);
                }
            }
            foreach ($work->versions as $version) {
                if ($version->file_path) {
                    $this->deleteFileFromStorage($version->file_path);
                }
            }
            $this->deleteFileFromStorage($work->file_path);
            $this->deleteFileFromStorage($work->coordinator_feedback_file_path);
            $this->deleteFileFromStorage($work->final_version_file_path);

            $work->reviewerAssignments()->delete();
            $work->deleted_by_coordinator_id = auth()->id();
            $work->save();
            $work->delete();
        });

        return redirect()->route('events.works.index', $event->id)
            ->with('msg', 'Trabalho excluído com sucesso.');
    }

    private function studentSubmitRules(?int $workId = null): array
    {
        $fileRule = $workId
            ? 'nullable|file|mimes:'.self::ACCEPTED_FILE_MIMES.'|max:'.self::ACCEPTED_FILE_MAX_KB
            : 'required|file|mimes:'.self::ACCEPTED_FILE_MIMES.'|max:'.self::ACCEPTED_FILE_MAX_KB;

        return [
            'work_type' => 'required|string|max:255',
            'file' => $fileRule,
            'coauthors_manual' => 'nullable|array|max:15',
            'coauthors_manual.*.author_name' => 'nullable|string|max:255',
            'coauthors_manual.*.author_email' => 'nullable|email|max:255',
            'coauthors_manual.*.institution' => 'nullable|string|max:255',
        ];
    }

    private function messages(): array
    {
        return [
            'work_type.required' => 'Selecione o tipo de trabalho.',
            'work_type.in' => 'Tipo de trabalho inválido.',
            'file.required' => 'O arquivo do trabalho é obrigatório.',
            'file.mimes' => 'O arquivo deve estar em PDF, DOC, DOCX ou ODT.',
            'file.max' => 'O arquivo deve ter no máximo 10MB.',
        ];
    }

    /**
     * @return list<array{user_id: int, author_name: string, author_email: string, institution: ?string}>
     */
    private function normalizedManualCoauthors(Request $request, User $submitter, ?WorkAuthor $protectedMainAuthor = null): array
    {
        $manual = [];
        $errors = [];
        $seen = [];

        foreach ($request->input('coauthors_manual', []) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $email = strtolower(trim((string) ($row['author_email'] ?? '')));
            $name = trim((string) ($row['author_name'] ?? ''));
            $institution = trim((string) ($row['institution'] ?? ''));
            if ($email === '' && $name === '' && $institution === '') {
                continue;
            }
            if ($email === '') {
                $errors["coauthors_manual.$index.author_email"] = 'Informe o e-mail de um participante cadastrado.';

                continue;
            }
            if (strcasecmp($email, $submitter->email) === 0) {
                $errors["coauthors_manual.$index.author_email"] = 'O autor principal não pode ser incluído como coautor.';

                continue;
            }
            if (in_array($email, $seen, true)) {
                $errors["coauthors_manual.$index.author_email"] = 'Este coautor já foi informado.';

                continue;
            }
            $account = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->where('role', User::ROLE_PARTICIPANT)
                ->first();
            if (! $account) {
                $errors["coauthors_manual.$index.author_email"] = 'Não existe conta de participante com este e-mail. A pessoa precisa criar a conta antes.';

                continue;
            }
            if ($protectedMainAuthor) {
                $sameUser = $protectedMainAuthor->user_id && (int) $account->id === (int) $protectedMainAuthor->user_id;
                $sameEmail = filled($protectedMainAuthor->author_email)
                    && strcasecmp($account->email, (string) $protectedMainAuthor->author_email) === 0;
                if ($sameUser || $sameEmail) {
                    $errors["coauthors_manual.$index.author_email"] = 'O autor principal não pode ser incluído como coautor.';

                    continue;
                }
            }
            $seen[] = $email;
            $manual[] = [
                'user_id' => $account->id,
                'author_name' => $account->name,
                'author_email' => $account->email,
                'institution' => $account->participantAffiliationForWorks(),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $manual;
    }

    /**
     * @param  list<array{user_id: int, author_name: string, author_email: string, institution: ?string}>  $manualCoauthors
     */
    private function syncCoauthorsPreservingMainAuthor(Work $work, array $manualCoauthors): void
    {
        $main = WorkAuthor::query()
            ->where('work_id', $work->id)
            ->where('is_main_author', true)
            ->orderBy('author_order')
            ->first();

        $existing = WorkAuthor::query()
            ->where('work_id', $work->id)
            ->where('is_main_author', false)
            ->get();

        $keptIds = [];
        $usedIds = [];
        $order = $main ? 2 : 1;

        foreach ($manualCoauthors as $row) {
            $email = strtolower((string) $row['author_email']);
            $match = $existing->first(function (WorkAuthor $author) use ($email, $row, $usedIds) {
                if (in_array($author->id, $usedIds, true)) {
                    return false;
                }

                return strtolower((string) $author->author_email) === $email
                    || ($author->user_id && (int) $author->user_id === (int) $row['user_id']);
            });

            if ($match) {
                $match->fill([
                    'user_id' => $row['user_id'],
                    'author_name' => $row['author_name'],
                    'author_email' => $row['author_email'],
                    'institution' => $row['institution'] ?? null,
                    'is_main_author' => false,
                    'author_order' => $order++,
                ]);
                $match->save();
                $keptIds[] = $match->id;
                $usedIds[] = $match->id;

                continue;
            }

            $created = WorkAuthor::create([
                'work_id' => $work->id,
                'user_id' => $row['user_id'],
                'author_name' => $row['author_name'],
                'author_email' => $row['author_email'],
                'institution' => $row['institution'] ?? null,
                'is_main_author' => false,
                'author_order' => $order++,
            ]);
            $keptIds[] = $created->id;
            $usedIds[] = $created->id;
        }

        WorkAuthor::query()
            ->where('work_id', $work->id)
            ->where('is_main_author', false)
            ->when($keptIds !== [], fn ($query) => $query->whereNotIn('id', $keptIds))
            ->delete();

        if ($main && (int) $main->author_order !== 1) {
            $main->author_order = 1;
            $main->save();
        }
    }

    private function syncAuthorsFromSubmission(
        Work $work,
        User $submitter,
        array $manualCoauthors
    ): void {
        $work->authors()->delete();

        $order = 1;
        WorkAuthor::create([
            'work_id' => $work->id,
            'user_id' => $submitter->id,
            'author_name' => $submitter->name,
            'author_email' => $submitter->email,
            'institution' => $submitter->participantAffiliationForWorks(),
            'is_main_author' => true,
            'author_order' => $order++,
        ]);

        $seenEmails = collect([strtolower($submitter->email)]);

        foreach ($manualCoauthors as $row) {
            $em = $row['author_email'] ?? null;
            if ($em !== null && $seenEmails->contains(strtolower($em))) {
                continue;
            }
            WorkAuthor::create([
                'work_id' => $work->id,
                'user_id' => $row['user_id'],
                'author_name' => $row['author_name'],
                'author_email' => $em,
                'institution' => $row['institution'] ?? null,
                'is_main_author' => false,
                'author_order' => $order++,
            ]);
            if ($em !== null) {
                $seenEmails->push(strtolower($em));
            }
        }
    }

    private function ensureCanSubmitToEvent(Event $event): void
    {
        $user = auth()->user();

        if (! $user->isParticipant()) {
            abort(403, 'Somente estudantes podem submeter trabalhos.');
        }

        if (! $event->users()->where('users.id', $user->id)->exists()) {
            abort(403, 'É necessário estar inscrito no evento para submeter trabalhos.');
        }

        if (! $event->acceptsSubmissions()) {
            abort(403, 'Este evento não está configurado para receber submissões.');
        }

        if ($event->isFinalized() || ($event->calendarEnded() && ! Event::flowUnlocked())) {
            abort(403, 'Este evento não aceita novas submissões.');
        }

        if (! $event->workSubmissionWindowOpen()) {
            if ($event->submission_deadline_at === null) {
                abort(403, 'Este evento não possui prazo de submissão de trabalhos configurado.');
            }
            abort(403, 'O prazo de submissão deste evento já foi encerrado.');
        }
    }

    private function ensureCanEdit(Work $work): void
    {
        if ($work->submitter_user_id !== auth()->id()) {
            abort(403, 'Acesso negado.');
        }

        if ($work->status !== Work::STATUS_SUBMITTED) {
            abort(403, 'Somente trabalhos em status submetido podem ser editados.');
        }

        if (! $work->event->workSubmissionWindowOpen()) {
            abort(403, 'O prazo de submissão foi encerrado. Não é possível editar/substituir o arquivo.');
        }
    }

    private function ensureCanSubmitCorrection(Work $work): void
    {
        if ($work->submitter_user_id !== auth()->id()) {
            abort(403, 'Acesso negado.');
        }

        if ($work->status !== Work::STATUS_ACCEPTED_WITH_CORRECTIONS) {
            abort(403, 'Este trabalho não está com correção pendente.');
        }

        if ($work->correction_deadline_at === null) {
            abort(403, 'A coordenação ainda não definiu o prazo para envio da versão corrigida.');
        }

        if (! Event::flowUnlocked() && Carbon::now()->greaterThanOrEqualTo(Carbon::parse($work->correction_deadline_at))) {
            abort(403, 'O prazo para envio da versão corrigida foi encerrado.');
        }
    }

    private function ensureAcceptedWorkType(Event $event, string $workType): void
    {
        $acceptedTypes = $event->acceptedWorkTypes();

        if ($acceptedTypes->isNotEmpty() && ! $acceptedTypes->contains($workType)) {
            abort(403, 'Este tipo de trabalho não está habilitado para o evento.');
        }
    }

    /**
     * Exibe o formulário "Decisão final" só quando o fluxo permite nova decisão e os pareceres necessários já existem.
     */
    private function shouldShowCoordinatorDecisionForm(Work $work, bool $allReviewersCompleted): bool
    {
        if (! $work->coordinatorCanRegisterNewDecision()) {
            return false;
        }

        if ($work->event->coordinatorActsAsReviewer()) {
            return false;
        }

        if ($work->reviewerAssignments->isEmpty()) {
            return false;
        }

        if (! $work->event->workSubmissionDeadlinePassed()) {
            return false;
        }

        if (! $allReviewersCompleted) {
            return false;
        }

        if ($work->isAwaitingAuthorCorrection()) {
            return false;
        }

        return true;
    }

    private function resolveWorkAccess(Work $work): array
    {
        $user = auth()->user();
        $isOwner = $work->submitter_user_id === $user->id;
        $isCoordinator = $user->managesEvent($work->event);
        // Usa a tabela de designações diretamente para evitar inconsistências de pivot.
        $isAssignedReviewer = $work->reviewerAssignments()
            ->where('reviewer_user_id', $user->id)
            ->exists();
        $isCoauthor = Work::query()
            ->whereKey($work->id)
            ->whereUserIsCoauthor($user)
            ->exists();

        if (! $isOwner && ! $isCoordinator && ! $isAssignedReviewer && ! $isCoauthor) {
            abort(403, 'Acesso negado.');
        }

        return [$isOwner, $isCoordinator, $isAssignedReviewer, $isCoauthor];
    }

    private function availableWorkTypesForEvent(Event $event, ?string $currentType = null): array
    {
        if (! $event->acceptsSubmissions()) {
            return [];
        }

        $acceptedTypes = $event->acceptedWorkTypes()->values()->all();

        // Compatibilidade: enquanto não houver configuração, mantém lista padrão.
        if (empty($acceptedTypes)) {
            return Work::workTypeOptions();
        }

        if ($currentType && ! in_array($currentType, $acceptedTypes, true)) {
            $acceptedTypes[] = $currentType;
        }

        return $acceptedTypes;
    }

    private function createVersionSnapshot(Work $work, string $filePath, ?string $changeLog, int $uploadedByUserId): void
    {
        $nextVersion = ((int) $work->versions()->max('version_number')) + 1;

        WorkVersion::create([
            'work_id' => $work->id,
            'version_number' => $nextVersion,
            'file_path' => $filePath,
            'change_log' => $changeLog,
            'uploaded_by_user_id' => $uploadedByUserId,
            'submitted_at' => now(),
        ]);
    }

    private function uploadWorkFile($file): string
    {
        return $this->uploadFileToBucket(
            file: $file,
            bucket: (string) config('services.supabase.bucket_works')
        );
    }

    private function uploadCorrectedWorkFile($file): string
    {
        return $this->uploadFileToBucket(
            file: $file,
            bucket: (string) config('services.supabase.bucket_corrected_works')
        );
    }

    private function uploadFileToBucket($file, string $bucket): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $fileName = (string) Str::uuid().'.'.$extension;
        $path = "works/{$fileName}";

        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.config('services.supabase.service_role'),
            'apikey' => config('services.supabase.service_role'),
            'Content-Type' => $file->getMimeType(),
        ])->withBody(
            file_get_contents($file->getRealPath()),
            $file->getMimeType()
        )->post(
            config('services.supabase.url')."/storage/v1/object/{$bucket}/{$path}"
        );

        if (! $response->successful()) {
            abort(500, 'Erro ao enviar arquivo para o Supabase.');
        }

        return $fileName;
    }

    private function deleteFileFromStorage(?string $fileName): void
    {
        if (! $fileName) {
            return;
        }

        $paths = [
            "works/{$fileName}",
            $fileName,
        ];

        $buckets = collect([
            config('services.supabase.bucket_works'),
            config('services.supabase.bucket_corrected_works'),
            config('services.supabase.bucket_evaluator_to_coordinator'),
            config('services.supabase.bucket_coordinator_to_participant'),
            config('services.supabase.bucket_official_works'),
            config('services.supabase.bucket'),
            config('services.supabase.bucket_events'),
        ])->filter()->unique()->values();

        foreach ($buckets as $bucket) {
            foreach ($paths as $path) {
                Http::withHeaders([
                    'Authorization' => 'Bearer '.config('services.supabase.service_role'),
                    'apikey' => config('services.supabase.service_role'),
                ])->delete(
                    config('services.supabase.url')."/storage/v1/object/{$bucket}/{$path}"
                );
            }
        }
    }

    private function fetchFileFromBuckets(string $fileName, array $buckets): ?Response
    {
        $serviceRole = config('services.supabase.service_role');
        $baseUrl = rtrim((string) config('services.supabase.url'), '/');
        $paths = [
            "works/{$fileName}",
            $fileName,
        ];

        foreach ($buckets as $bucket) {
            if (empty($bucket)) {
                continue;
            }

            foreach ($paths as $path) {
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer '.$serviceRole,
                    'apikey' => $serviceRole,
                ])->get("{$baseUrl}/storage/v1/object/{$bucket}/{$path}");

                if ($response->successful()) {
                    return $response;
                }
            }
        }

        return null;
    }

    private function extensionFromFilename(string $fileName): string
    {
        $extension = pathinfo($fileName, PATHINFO_EXTENSION);

        return strtolower($extension ?: 'pdf');
    }

    private function mimeFromExtension(string $extension): string
    {
        return match (strtolower($extension)) {
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'odt' => 'application/vnd.oasis.opendocument.text',
            default => 'application/octet-stream',
        };
    }
}
