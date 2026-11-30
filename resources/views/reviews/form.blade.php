@extends('layouts.newMain')

@section('title', 'Avaliar Trabalho')

@section('content')
<div class="dash-page min-h-screen">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-10">
        <div class="mb-6">
            <p class="dash-muted text-sm mb-1">{{ $work->event->title }}</p>
            <h1 class="dash-title font-montserrat font-bold text-2xl sm:text-3xl">{{ $work->listTitleCompact(true) }}</h1>
            @if(!empty($isCorrectionReReview) && $isCorrectionReReview)
                <div class="dash-panel dash-text mt-4 rounded-xl px-4 py-3 text-sm">
                    <p class="font-semibold m-0 mb-1">Reavaliação da versão corrigida</p>
                    <p class="m-0 mb-2">
                        O arquivo disponível para download é a <strong>última correção enviada pelo autor</strong> neste servidor.
                        Na reavaliação você deve apenas <strong>aceitar</strong> ou <strong>rejeitar</strong>; não use "aceitar com correções".
                    </p>
                    <p class="m-0 text-xs opacity-95">
                        @if(!empty($directCoordinatorReview) && $directCoordinatorReview)
                            Se o trabalho for aceito, permanece a versão corrigida enviada pelo autor. O arquivo refinado fica separado e não substitui essa versão.
                        @else
                            O arquivo que você enviar fica só para a coordenação, separado da versão registrada pelo autor, que não é alterada.
                        @endif
                        Mantenha a <strong>mesma extensão</strong> do trabalho atual (ex.: PDF).
                    </p>
                </div>
            @endif
            @if(!empty($directCoordinatorReview) && $directCoordinatorReview)
                <div class="dash-panel dash-text mt-4 rounded-xl px-4 py-3 text-sm">
                    <p class="font-semibold m-0 mb-1">Você é o avaliador deste evento</p>
                    <p class="m-0">O parecer que você enviar já registra a decisão final. Não há encaminhamento para outra pessoa.</p>
                </div>
            @endif
            <div class="mt-3">
                <a href="{{ route('works.download', $work->id) }}"
                   class="dash-btn inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold no-underline">
                    <ion-icon name="download-outline"></ion-icon>
                    Baixar arquivo do trabalho
                </a>
            </div>
        </div>

        <div class="dash-card rounded-2xl p-5 sm:p-6">
            <x-validation-errors class="mb-4" />

            <form action="{{ route('reviews.submit', $work->id) }}" method="POST" enctype="multipart/form-data" class="space-y-5">
                @csrf

                <div>
                    <label class="dash-title block text-sm font-medium mb-2">Recomendação final</label>
                    <select name="recommendation" required
                            class="dash-field w-full px-4 py-3 rounded-xl outline-none">
                        <option value="">Selecione...</option>
                        <option value="accept" @selected(old('recommendation', $review->recommendation ?? '') === 'accept')>Aceitar</option>
                        @if(empty($isCorrectionReReview) || !$isCorrectionReReview)
                            <option value="accept_with_corrections" @selected(old('recommendation', $review->recommendation ?? '') === 'accept_with_corrections')>Aceitar com correções</option>
                        @endif
                        <option value="reject" @selected(old('recommendation', $review->recommendation ?? '') === 'reject')>Rejeitar</option>
                    </select>
                </div>

                <div>
                    @if(empty($isCorrectionReReview) || ! $isCorrectionReReview)
                        <label class="dash-title block text-sm font-medium mb-2" for="review-score">Nota final da avaliação</label>
                        <input type="number"
                               inputmode="decimal"
                               name="score"
                               id="review-score"
                               min="0"
                               max="10"
                               step="0.01"
                               value="{{ old('score', $review->score ?? '') }}"
                               required
                               class="dash-field w-full px-4 py-3 rounded-xl outline-none">
                        <p class="dash-muted text-xs mt-2">
                            Informe um número de 0 a 10.
                        </p>
                    @else
                        @if(($carryOverScore ?? null) !== null)
                            <label class="dash-title block text-sm font-medium mb-2">Nota</label>
                            <div class="dash-panel rounded-xl px-4 py-3 mb-2">
                                <p class="dash-muted text-xs m-0 mb-1">Nesta rodada a nota da sua primeira avaliação é repetida automaticamente (não é editável).</p>
                                <p class="dash-title text-2xl font-bold tabular-nums m-0">{{ number_format((float) $carryOverScore, 2, ',', '.') }}</p>
                            </div>
                            <input type="hidden" name="score" value="{{ old('score', number_format((float) $carryOverScore, 2, '.', '')) }}">
                        @else
                            <label class="dash-title block text-sm font-medium mb-2">Nota final da avaliação</label>
                            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 mb-3 text-sm text-amber-950 space-y-1">
                                <p class="font-medium m-0">Nota não foi recuperada automaticamente</p>
                                <p class="m-0">Informe a <strong>mesma nota</strong> que deu na primeira avaliação. Se isso aparecer sempre, contacte o coordenador para atualizar o sistema.</p>
                            </div>
                            <input type="number"
                                   inputmode="decimal"
                                   name="score"
                                   id="review-score"
                                   min="0"
                                   max="10"
                                   step="0.01"
                                   value="{{ old('score', '') }}"
                                   required
                                   class="dash-field w-full px-4 py-3 rounded-xl outline-none">
                            <p class="dash-muted text-xs mt-2">
                                Informe um número de 0 a 10.
                            </p>
                        @endif
                    @endif
                </div>

                <div>
                    <label class="dash-title block text-sm font-medium mb-2">Comentário técnico (interno) <span class="dash-muted font-normal">(opcional)</span></label>
                    <textarea name="general_comment" rows="4"
                              class="dash-field w-full px-4 py-3 rounded-xl outline-none">{{ old('general_comment', $review->general_comment ?? '') }}</textarea>
                </div>

                <div>
                    <label class="dash-title block text-sm font-medium mb-2">Feedback ao autor <span class="dash-muted font-normal">(opcional)</span></label>
                    <textarea name="comment_to_author" rows="4"
                              class="dash-field w-full px-4 py-3 rounded-xl outline-none">{{ old('comment_to_author', $review->comment_to_author ?? '') }}</textarea>
                </div>

                @php
                    $showCorrectionFields = old('recommendation', $review->recommendation ?? '') === 'accept_with_corrections';
                @endphp

                @if(!empty($directCoordinatorReview) && $directCoordinatorReview)
                    @if(empty($isCorrectionReReview) || ! $isCorrectionReReview)
                        <div class="js-review-correction-field" @unless($showCorrectionFields) hidden @endunless>
                            <label class="dash-title block text-sm font-medium mb-2" for="correction_deadline_at">Prazo para a versão corrigida</label>
                            <p class="dash-muted text-xs mb-2">Obrigatório ao aceitar com correções. Precisa ser uma data futura e anterior ao prazo de avaliação do evento.</p>
                            <input id="correction_deadline_at" type="datetime-local" name="correction_deadline_at"
                                   value="{{ old('correction_deadline_at') }}"
                                   class="dash-field w-full px-4 py-3 rounded-xl outline-none"
                                   @disabled(! $showCorrectionFields)>
                        </div>
                    @endif
                @endif

                <div @if(empty($isCorrectionReReview) || ! $isCorrectionReReview) class="js-review-correction-field" @unless($showCorrectionFields) hidden @endunless @endif>
                    <label class="dash-title block text-sm font-medium mb-2">
                        {{ !empty($directCoordinatorReview) && $directCoordinatorReview ? 'Arquivo de correções para o autor' : 'Arquivo para a coordenação' }}
                    </label>
                    <p class="dash-muted text-xs mb-2">
                        @if(!empty($isCorrectionReReview) && $isCorrectionReReview)
                            <strong>Obrigatório nesta rodada.</strong>
                            Envie a sua versão refinada (pode ser igual à do autor com ajustes pontuais). Ela não substitui a versão do autor.
                            @if(empty($directCoordinatorReview) || ! $directCoordinatorReview)
                                Fica apenas à disposição da coordenação.
                            @endif
                            Use a mesma extensão da submissão atual (ex.: PDF).
                        @elseif(!empty($directCoordinatorReview) && $directCoordinatorReview)
                            Obrigatório se a recomendação for “Aceitar com correções”. Este arquivo é enviado diretamente ao autor. PDF, DOC, DOCX ou ODT, até 10MB.
                        @else
                            Obrigatório se a recomendação for “Aceitar com correções”. Serve de base para o coordenador preparar o retorno ao autor. PDF, DOC, DOCX ou ODT, até 10MB.
                        @endif
                    </p>
                    <input type="file" name="feedback_file"
                           accept=".pdf,.doc,.docx,.odt,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.oasis.opendocument.text"
                           class="dash-field w-full px-4 py-3 rounded-xl outline-none"
                           @if(!empty($isCorrectionReReview) && $isCorrectionReReview) required @elseif(! $showCorrectionFields) disabled @endif>
                </div>

                <div class="flex gap-3 pt-2">
                    <button type="submit"
                            class="dash-btn inline-flex items-center gap-2 px-5 py-3 rounded-xl font-semibold disabled:opacity-60">
                        <ion-icon name="checkmark-done-outline"></ion-icon>
                        {{ !empty($directCoordinatorReview) && $directCoordinatorReview ? 'Enviar parecer e registrar decisão' : 'Enviar avaliação' }}
                    </button>
                    <a href="{{ route('reviews.assigned') }}"
                       class="dash-btn-secondary inline-flex items-center gap-2 px-5 py-3 rounded-xl font-semibold no-underline">
                        Cancelar
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const reviewScoreInput = document.getElementById('review-score');
    const reviewForm = reviewScoreInput ? reviewScoreInput.closest('form') : null;
    if (reviewScoreInput) {
        reviewScoreInput.addEventListener('keydown', (event) => {
            if (['e', 'E', '+', '-'].includes(event.key)) {
                event.preventDefault();
            }
        });

        reviewScoreInput.addEventListener('input', () => {
            let value = reviewScoreInput.value.replace(',', '.');
            value = value.replace(/[^0-9.]/g, '');
            const firstDot = value.indexOf('.');
            if (firstDot !== -1) {
                value = value.slice(0, firstDot + 1) + value.slice(firstDot + 1).replace(/\./g, '');
            }
            if (value !== '' && value !== '.' && Number(value) > 10) {
                value = '10';
            }
            reviewScoreInput.value = value;
        });

        reviewForm?.addEventListener('submit', () => {
            reviewScoreInput.value = reviewScoreInput.value.replace(',', '.');
        });
    }

    const recommendationSelect = document.querySelector('select[name="recommendation"]');
    const correctionBlocks = document.querySelectorAll('.js-review-correction-field');

    function syncCorrectionFields() {
        const show = recommendationSelect?.value === 'accept_with_corrections';
        correctionBlocks.forEach((block) => {
            block.hidden = !show;
            block.querySelectorAll('input, textarea, select').forEach((input) => {
                input.disabled = !show;
            });
        });
    }

    if (recommendationSelect && correctionBlocks.length) {
        syncCorrectionFields();
        recommendationSelect.addEventListener('change', syncCorrectionFields);
    }
</script>
@endpush
