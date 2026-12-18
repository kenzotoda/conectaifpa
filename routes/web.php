<?php

use App\Http\Controllers\AccountLookupController;
use App\Http\Controllers\Auth\ActivateEmailController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CertificateDownloadController;
use App\Http\Controllers\CertificateVerificationController;
use App\Http\Controllers\EventCertificateController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventPresentationScheduleController;
use App\Http\Controllers\EventSatisfactionController;
use App\Http\Controllers\ManagedAccountController;
use App\Http\Controllers\MyCertificatesController;
use App\Http\Controllers\PostEvaluationController;
use App\Http\Controllers\PresentationController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\WorkController;
use Illuminate\Support\Facades\Route;

Route::get('/', [EventController::class, 'index']);
Route::get('/events/load-more', [EventController::class, 'loadMore'])
    ->name('events.loadMore');
Route::get('/events/{eventId}/documentos/{documentId}/download', [EventController::class, 'downloadDocument'])
    ->name('events.documents.download');
// ->middleware('auth') retorna por padrão para /login se não reconhecer usuário autenticado.
Route::get('/events/create', [EventController::class, 'create'])->middleware(['auth', 'isCoordinator']);
Route::get('/events/{id}/anais', [EventController::class, 'annalsPublic'])->name('events.annals');
Route::get('/events/{id}/anais/download', [EventController::class, 'downloadAnnals'])->name('events.annals.download');
Route::get('/events/{id}', [EventController::class, 'show'])->name('events.show');
Route::post('/events', [EventController::class, 'store'])->middleware(['auth', 'isCoordinator']);
Route::get('/dashboard', [EventController::class, 'dashboard'])->middleware('auth')->name('dashboard');
Route::get('/email/verification-status', [ActivateEmailController::class, 'status'])
    ->middleware('auth')
    ->name('verification.status');
Route::middleware('auth')->group(function () {
    Route::get('/events/{event}/pesquisa', [EventSatisfactionController::class, 'form'])->name('events.satisfaction.form');
    Route::post('/events/{event}/pesquisa', [EventSatisfactionController::class, 'store'])->name('events.satisfaction.store');
});
Route::delete('/events/{id}', [EventController::class, 'destroy'])->middleware(['auth', 'managesEvent']);
Route::get('/events/edit/{id}', [EventController::class, 'edit'])->middleware(['auth', 'managesEvent']);
Route::put('/events/update/{id}', [EventController::class, 'update'])->middleware(['auth', 'managesEvent']);
Route::post('/events/{id}/finalize', [EventController::class, 'finalizeEvent'])->middleware(['auth', 'managesEvent']);
Route::post('/events/{id}/anais', [EventController::class, 'storeAnnals'])->middleware(['auth', 'managesEvent'])->name('events.annals.store');
Route::delete('/events/{id}/anais', [EventController::class, 'destroyAnnals'])->middleware(['auth', 'managesEvent'])->name('events.annals.destroy');
Route::post('/events/join/{id}', [EventController::class, 'joinEvent'])->middleware('auth');
Route::delete('/events/leave/{id}', [EventController::class, 'leaveEvent'])->middleware('auth');

Route::middleware(['auth', 'isCoordinator'])->group(function () {
    Route::get('/register/coordinator', [RegisteredUserController::class, 'create'])
        ->name('register.coordinator');
    Route::get('/equipe', [ManagedAccountController::class, 'index'])
        ->name('accounts.managed');

    Route::post('/register/coordinator', [RegisteredUserController::class, 'storeCoordinator']);
});

Route::get('/events/registered/{id}', [EventController::class, 'registered'])->middleware(['auth', 'managesEvent']);

Route::get('/events/{event}/registered/export', [EventController::class, 'exportRegistered'])
    ->middleware(['auth', 'managesEvent'])
    ->name('events.registered.export');

Route::delete('/events/{eventId}/remove/{userId}', [EventController::class, 'removeParticipant'])->middleware(['auth', 'managesEvent']);

Route::get('/events/{id}/novidades', [EventController::class, 'novidades'])->middleware(['auth', 'managesEvent']);
Route::post('/events/{id}/novidades', [EventController::class, 'storeNovidade'])->middleware(['auth', 'managesEvent']);
Route::delete('/events/{eventId}/novidades/{novidadeId}', [EventController::class, 'destroyNovidade'])->middleware(['auth', 'managesEvent']);
Route::get('/events/{id}/patrocinadores', [EventController::class, 'patrocinadores'])->middleware(['auth', 'managesEvent']);
Route::post('/events/{id}/patrocinadores', [EventController::class, 'storePatrocinador'])->middleware(['auth', 'managesEvent']);
Route::delete('/events/{eventId}/patrocinadores/{sponsorId}', [EventController::class, 'destroyPatrocinador'])->middleware(['auth', 'managesEvent']);
Route::post('/events/{eventId}/documentos', [EventController::class, 'storeDocument'])->middleware(['auth', 'managesEvent'])->name('events.documents.store');
Route::delete('/events/{eventId}/documentos/{documentId}', [EventController::class, 'destroyDocument'])->middleware(['auth', 'managesEvent'])->name('events.documents.destroy');
Route::post('/events/{eventId}/atividades', [EventController::class, 'storeActivity'])->middleware(['auth', 'managesEvent'])->name('events.activities.store');
Route::delete('/events/{eventId}/atividades/{activityId}', [EventController::class, 'destroyActivity'])->middleware(['auth', 'managesEvent'])->name('events.activities.destroy');
// Route::get('/event/{id}', [EventController::class, 'newShow']);

Route::post('/events/validate-step', [EventController::class, 'validateStep'])
    ->name('events.validate-step');

Route::middleware(['auth'])->group(function () {
    Route::get('/contas/consulta', AccountLookupController::class)->name('accounts.lookup');
    Route::get('/works/my-presentation', [PostEvaluationController::class, 'myPresentationSchedule'])
        ->name('works.my-presentation');
    Route::post('/works/{work}/post-eval/attendance', [PostEvaluationController::class, 'setAttendance'])
        ->middleware('managesEvent')
        ->name('works.presentation.attendance');

    Route::get('/events/{event}/apresentacoes', [EventPresentationScheduleController::class, 'manage'])
        ->middleware('managesEvent')
        ->name('events.presentations.manage');
    Route::get('/works/my', [WorkController::class, 'myWorks'])->name('works.my');
    Route::get('/works/{work}', [WorkController::class, 'show'])->name('works.show');
    Route::get('/works/{work}/download', [WorkController::class, 'download'])->name('works.download');
    Route::get('/works/{work}/reviews/{review}/refined-correction/download', [ReviewController::class, 'downloadReviewerRefinedCorrection'])
        ->name('reviews.refined-correction.download');
    Route::get('/works/{work}/coordinator-feedback/download', [WorkController::class, 'downloadCoordinatorFeedback'])
        ->name('works.coordinator-feedback.download');
    Route::get('/works/{work}/edit', [WorkController::class, 'edit'])->name('works.edit');
    Route::patch('/works/{work}/type', [WorkController::class, 'updateType'])
        ->middleware('managesEvent')
        ->name('works.type.update');
    Route::put('/works/{work}', [WorkController::class, 'update'])->name('works.update');
    Route::post('/works/{work}/submit-correction', [WorkController::class, 'submitCorrection'])->name('works.submit-correction');
    Route::delete('/works/{work}', [WorkController::class, 'destroy'])
        ->middleware('managesEvent')
        ->name('works.destroy');

    Route::get('/events/{event}/works/export', [WorkController::class, 'exportByEvent'])
        ->middleware('managesEvent')
        ->name('events.works.export');
    Route::get('/events/{event}/works', [WorkController::class, 'indexByEvent'])
        ->middleware('managesEvent')
        ->name('events.works.index');
    Route::get('/events/{event}/works/reviewers/search', [WorkController::class, 'searchReviewers'])
        ->middleware('managesEvent')
        ->name('events.works.reviewers.search');
    Route::post('/events/{event}/works/reviewers/distribute', [ReviewController::class, 'distributeReviewersForEvent'])
        ->middleware('managesEvent')
        ->name('events.works.reviewers.distribute');
    Route::post('/events/{event}/works/coordinator-reviewer', [ReviewController::class, 'setCoordinatorAsReviewer'])
        ->middleware('managesEvent')
        ->name('events.works.coordinator-reviewer');

    Route::get('/events/{event}/works/create', [WorkController::class, 'create'])
        ->name('events.works.create');
    Route::post('/events/{event}/works', [WorkController::class, 'store'])
        ->name('events.works.store');

    Route::post('/works/{work}/reviewers', [ReviewController::class, 'assignReviewer'])
        ->middleware('managesEvent')
        ->name('works.reviewers.assign');
    Route::delete('/works/{work}/reviewers/{reviewer}', [ReviewController::class, 'removeReviewer'])
        ->middleware('managesEvent')
        ->name('works.reviewers.remove');
    Route::post('/works/{work}/decision', [ReviewController::class, 'decide'])
        ->middleware('managesEvent')
        ->name('works.decision');
    Route::get('/works/{work}/reviews/{review}/feedback/download', [ReviewController::class, 'downloadEvaluatorFeedback'])
        ->middleware('managesEvent')
        ->name('reviews.feedback.download');
    Route::post('/works/{work}/presentation', [PresentationController::class, 'upsert'])
        ->middleware('managesEvent')
        ->name('works.presentation.upsert');
    Route::delete('/works/{work}/presentation', [PresentationController::class, 'destroy'])
        ->middleware('managesEvent')
        ->name('works.presentation.destroy');
    Route::get('/events/{event}/reviews/export-csv', [ReviewController::class, 'exportEventReportCsv'])
        ->middleware('managesEvent')
        ->name('events.reviews.export');
});

Route::middleware(['auth', 'isReviewer'])->group(function () {
    Route::get('/reviews/assigned', [ReviewController::class, 'assigned'])->name('reviews.assigned');
    Route::get('/works/{work}/review', [ReviewController::class, 'form'])->name('reviews.form');
    Route::post('/works/{work}/review', [ReviewController::class, 'submit'])->name('reviews.submit');
    Route::get('/works/{work}/review/my-feedback/download', [ReviewController::class, 'downloadMyEvaluatorFeedback'])
        ->name('reviews.my-feedback.download');
});

Route::get('/validar-certificado', [CertificateVerificationController::class, 'lookupForm'])
    ->name('certificates.lookup');
Route::post('/validar-certificado', [CertificateVerificationController::class, 'lookupSubmit'])
    ->name('certificates.lookup.submit');

Route::get('/certificado/{codigo}', [CertificateVerificationController::class, 'show'])
    ->name('certificates.verify');

Route::middleware('auth')->group(function () {
    Route::get('/meus-certificados', [MyCertificatesController::class, 'index'])->name('certificates.my');
    Route::get('/certificates/{certificate}/download', [CertificateDownloadController::class, 'download'])
        ->name('certificates.download');
});

Route::middleware(['auth', 'managesEvent'])->group(function () {
    Route::get('/events/{event}/pesquisa/resultado', [EventSatisfactionController::class, 'results'])->name('events.satisfaction.results');
    Route::post('/events/{event}/pesquisa/convite', [EventSatisfactionController::class, 'invite'])->name('events.satisfaction.invite');
    Route::get('/events/{event}/certificates', [EventCertificateController::class, 'index'])->name('events.certificates.index');
    Route::post('/events/{event}/certificates/meta', [EventCertificateController::class, 'updateCertificateMeta'])->name('events.certificates.meta');
    Route::post('/events/{event}/certificates/presence', [EventCertificateController::class, 'updateEventPresence'])->name('events.certificates.presence');
    Route::post('/events/{event}/certificates/presentation-rows', [EventCertificateController::class, 'updatePresentationCertificateRows'])->name('events.certificates.presentation-rows');
    Route::post('/events/{event}/certificates/template', [EventCertificateController::class, 'storeTemplate'])->name('events.certificates.template.store');
    Route::get('/events/{event}/certificates/template', [EventCertificateController::class, 'showTemplate'])->name('events.certificates.template.show');
    Route::post('/events/{event}/certificates/canvas', [EventCertificateController::class, 'updateCanvas'])->name('events.certificates.canvas');
    Route::post('/events/{event}/certificates/generate/participation', [EventCertificateController::class, 'generateParticipation'])->name('events.certificates.generate.participation');
    Route::post('/events/{event}/certificates/generate/presentations', [EventCertificateController::class, 'generatePresentations'])->name('events.certificates.generate.presentations');
    Route::post('/events/{event}/certificates/generate/plan', [EventCertificateController::class, 'generateBatchPlan'])->name('events.certificates.generate.plan');
    Route::post('/events/{event}/certificates/generate/item', [EventCertificateController::class, 'generateBatchItem'])->name('events.certificates.generate.item');
    Route::post('/events/{event}/certificates/generate/notice', [EventCertificateController::class, 'generateBatchNotice'])->name('events.certificates.generate.notice');
    Route::post('/events/{event}/certificates/optional', [EventCertificateController::class, 'updateOptionalCertificates'])->name('events.certificates.optional');
    Route::post('/events/{event}/certificates/generate/reviewers', [EventCertificateController::class, 'generateReviewers'])->name('events.certificates.generate.reviewers');
    Route::post('/events/{event}/certificates/generate/guests', [EventCertificateController::class, 'generateGuests'])->name('events.certificates.generate.guests');
    Route::post('/events/{event}/certificates/generate/organization', [EventCertificateController::class, 'generateOrganization'])->name('events.certificates.generate.organization');
    Route::post('/events/{event}/certificates/generate/coauthors', [EventCertificateController::class, 'generateCoauthors'])->name('events.certificates.generate.coauthors');
    Route::post('/events/{event}/certificates/generate/manual', [EventCertificateController::class, 'generateManual'])->name('events.certificates.generate.manual');
    Route::post('/events/{event}/certificates/generate/activities-all', [EventCertificateController::class, 'generateActivitiesAll'])->name('events.certificates.generate.activities-all');
    Route::get('/events/{event}/certificates/issued', [EventCertificateController::class, 'issuedList'])->name('events.certificates.issued');

    Route::get('/events/{event}/certificates/activities/{activity}/presence', [EventCertificateController::class, 'activityAttendance'])->name('events.certificates.activity.presence');
    Route::post('/events/{event}/certificates/activities/{activity}/presence', [EventCertificateController::class, 'updateActivityPresence'])->name('events.certificates.activity.presence.update');
    Route::post('/events/{event}/certificates/activities/{activity}/workload', [EventCertificateController::class, 'updateActivityWorkload'])->name('events.certificates.activity.workload');
    Route::post('/events/{event}/certificates/activities/{activity}/generate', [EventCertificateController::class, 'generateActivity'])->name('events.certificates.activity.generate');
});
