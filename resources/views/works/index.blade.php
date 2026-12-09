@extends('layouts.newMain')

@section('title', 'Trabalhos do Evento')

@section('content')
<div class="dash-page min-h-screen overflow-x-hidden">
    @php
        $workTypeLabels = \App\Models\Work::workTypeLabels();
    @endphp
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-10 min-w-0">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
            <div class="min-w-0 flex-1">
                <p class="dash-muted text-sm mb-1">Evento</p>
                <h1 class="dash-title font-montserrat font-bold text-2xl sm:text-3xl break-words [overflow-wrap:anywhere]">{{ $event->title }}</h1>
            </div>
            <a href="/dashboard"
               class="dash-btn-secondary inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold no-underline transition-colors flex-shrink-0">
                <ion-icon name="arrow-back-outline"></ion-icon>
                Painel
            </a>
        </div>

        <div class="dash-card rounded-2xl p-5 sm:p-6 mb-6">
            <h2 class="dash-title font-semibold text-lg mb-2">Vinculação de avaliadores</h2>
            <p class="dash-text text-sm mb-4">
                @if($coordinatorActsAsReviewer)
                    @if((int) auth()->id() === (int) $event->user_id)
                        Você marcou que vai avaliar os trabalhos. Os que ainda podem ser avaliados ficam com você, e o parecer que enviar já registra a decisão.
                    @else
                        O coordenador deste evento marcou que vai avaliar os trabalhos. Os que ainda podem ser avaliados ficam com ele.
                    @endif
                @else
                    Depois do prazo de submissão e dentro do prazo de avaliação, escolha os avaliadores e distribua.
                    A distribuição vale para todos os trabalhos que ainda podem ser avaliados.
                    Cada trabalho fica com no mínimo <span class="font-semibold">{{ $minReviewers }}</span> e no máximo
                    <span class="font-semibold">{{ $maxReviewers }}</span> avaliadores.
                @endif
                @if($event->review_deadline_at)
                    Prazo de avaliação: <span class="font-semibold">{{ $event->review_deadline_at->format('d/m/Y H:i') }}</span>.
                @endif
            </p>

            @if(!$distributionAllowed)
                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm mb-4">
                    @if(!$event->workSubmissionDeadlinePassed())
                        <p class="font-medium m-0 mb-1">Distribuição ainda bloqueada</p>
                        <p class="m-0">
                            Enquanto o prazo de submissão estiver aberto, os autores podem alterar os arquivos. A distribuição só é liberada depois do encerramento.
                            @if($event->submission_deadline_at)
                                Prazo de submissão: <span class="font-semibold">{{ $event->submission_deadline_at->format('d/m/Y H:i') }}</span>.
                            @endif
                        </p>
                    @else
                        <p class="font-medium m-0 mb-1">Prazo de avaliação encerrado</p>
                        <p class="m-0">
                            Não é mais possível distribuir avaliadores.
                            @if($event->review_deadline_at)
                                O prazo terminou em <span class="font-semibold">{{ $event->review_deadline_at->format('d/m/Y H:i') }}</span>.
                            @else
                                Neste evento a avaliação acompanha o fim do período.
                            @endif
                        </p>
                    @endif
                </div>
            @endif

            @if((int) auth()->id() === (int) $event->user_id)
                <form action="{{ route('events.works.coordinator-reviewer', $event->id) }}" method="POST" class="mb-4">
                    @csrf
                    <input type="hidden" name="enabled" value="0">
                    <label class="flex items-start gap-3 p-3 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="enabled" value="1"
                               class="dash-check mt-0.5 w-4 h-4 rounded"
                               @checked($coordinatorActsAsReviewer)
                               @disabled($coordinatorReviewLocked)
                               onchange="this.form.submit()">
                        <span class="text-sm text-slate-700">
                            <span class="font-medium text-slate-900">Eu mesmo vou avaliar os trabalhos</span>
                            <span class="block text-slate-500 mt-1">Marque para avaliar os trabalhos deste evento. Os que ainda podem ser avaliados passam para você na hora, exceto os que você enviou. Depois, abra minhas avaliações para emitir os pareceres.</span>
                        </span>
                    </label>
                </form>
            @endif

            @if($coordinatorActsAsReviewer)
                @if(auth()->user()->canAccessReviewerArea())
                    <div class="mb-4">
                        <a href="{{ route('reviews.assigned') }}"
                           class="dash-btn-secondary inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold no-underline">
                            <ion-icon name="clipboard-outline"></ion-icon>
                            Abrir minhas avaliações
                        </a>
                        <p class="text-sm text-slate-500 mt-2 m-0">Você avalia os trabalhos deste evento, exceto os que você enviou.</p>
                    </div>
                @elseif(! $distributionAllowed)
                    <p class="text-sm text-slate-600 mb-4 m-0">A opção está marcada. Os trabalhos passam para você quando o prazo de avaliação estiver aberto.</p>
                @elseif($eligibleWorksCount === 0)
                    <p class="text-sm text-slate-500 mb-4 m-0">Não há trabalhos elegíveis para avaliação neste momento.</p>
                @endif
                @if($coordinatorReviewLocked)
                    <p class="text-sm text-slate-500 mt-4 m-0">A opção permanece marcada porque você já enviou um parecer neste evento.</p>
                @endif
            @else
                <form action="{{ route('events.works.reviewers.distribute', $event->id) }}" method="POST" class="space-y-4" id="distribute-reviewers-form" data-distribution-allowed="{{ $distributionAllowed ? '1' : '0' }}" data-eligible-works="{{ $eligibleWorksCount }}" data-search-url="{{ route('events.works.reviewers.search', $event) }}">
                    @csrf

                    <fieldset class="space-y-4 min-w-0 border-0 p-0 m-0" @disabled(!$distributionAllowed)>
                    @if($eligibleWorksCount === 0)
                        <p class="text-sm text-slate-500 m-0">Não há trabalhos elegíveis para distribuição neste momento.</p>
                    @else
                        <p class="text-sm text-slate-600 m-0">
                            Os avaliadores escolhidos serão vinculados a
                            <span class="font-semibold">{{ $eligibleWorksCount }}</span>
                            {{ $eligibleWorksCount === 1 ? 'trabalho que ainda pode ser avaliado' : 'trabalhos que ainda podem ser avaliados' }}.
                        </p>
                    @endif

                    <div>
                        <label for="reviewer-search" class="block text-sm font-medium text-slate-700 mb-2">
                            Selecionar avaliadores
                        </label>
                        <p class="text-xs text-slate-500 mb-2 m-0">Digite o e-mail de uma conta já criada. Participantes e coordenadores podem ser designados.</p>
                        <div class="relative">
                            <input
                                id="reviewer-search"
                                type="search"
                                autocomplete="off"
                                placeholder="Digite o e-mail"
                                class="dash-field w-full px-4 py-3 rounded-xl outline-none text-sm"
                                @disabled(!$distributionAllowed)
                            >
                            <div id="reviewer-search-results" class="hidden absolute z-20 mt-1 w-full rounded-xl border border-slate-200 bg-white shadow-lg overflow-hidden"></div>
                        </div>
                        <div id="reviewer-selected" class="flex flex-wrap gap-2 mt-3"></div>
                        <div id="reviewer-hidden-inputs"></div>
                        <script type="application/json" id="reviewer-selected-initial">@json($selectedReviewers->map(fn ($user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])->values())</script>
                        <p id="reviewer-selection-hint" class="text-xs text-slate-500 mt-1"></p>
                        @error('reviewer_ids')
                            <p class="text-sm text-red-600 mt-2">{{ $message }}</p>
                        @enderror
                        @error('reviewer_ids.*')
                            <p class="text-sm text-red-600 mt-2">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="reviewers_per_work" class="block text-sm font-medium text-slate-700 mb-2">
                            Quantidade de avaliadores por trabalho
                        </label>
                        <input
                            id="reviewers_per_work"
                            type="number"
                            name="reviewers_per_work"
                            min="{{ $minReviewers }}"
                            max="{{ $maxReviewers }}"
                            value="{{ old('reviewers_per_work', $minReviewers) }}"
                            required
                            class="dash-field w-full sm:max-w-xs px-4 py-3 rounded-xl outline-none"
                        >
                        <p class="text-xs text-slate-500 mt-1">
                            Informe um valor entre {{ $minReviewers }} e {{ $maxReviewers }}.
                        </p>
                        @error('reviewers_per_work')
                            <p class="text-sm text-red-600 mt-2">{{ $message }}</p>
                        @enderror
                    </div>

                    <button id="distribute-reviewers-button" type="submit"
                            class="dash-btn inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl font-semibold transition-colors disabled:opacity-60 disabled:cursor-not-allowed">
                        <ion-icon name="git-network-outline"></ion-icon>
                        Distribuir avaliadores
                    </button>
                    </fieldset>
                </form>

                <script>
                    (function () {
                        const form = document.getElementById('distribute-reviewers-form');
                        const searchInput = document.getElementById('reviewer-search');
                        const resultsBox = document.getElementById('reviewer-search-results');
                        const selectedBox = document.getElementById('reviewer-selected');
                        const hiddenBox = document.getElementById('reviewer-hidden-inputs');
                        const quantityInput = document.getElementById('reviewers_per_work');
                        const submitButton = document.getElementById('distribute-reviewers-button');
                        const hint = document.getElementById('reviewer-selection-hint');
                        const initialNode = document.getElementById('reviewer-selected-initial');
                        const distributionAllowed = form?.dataset?.distributionAllowed === '1';
                        const eligibleWorksCount = Number(form?.dataset?.eligibleWorks || 0);
                        const searchUrl = form?.dataset?.searchUrl || '';
                        const selected = new Map();
                        let searchTimer = null;

                        if (!form || !searchInput || !resultsBox || !selectedBox || !hiddenBox || !quantityInput || !submitButton || !hint) {
                            return;
                        }

                        const escapeHtml = (value) => String(value)
                            .replaceAll('&', '&amp;')
                            .replaceAll('<', '&lt;')
                            .replaceAll('>', '&gt;')
                            .replaceAll('"', '&quot;');

                        const renderSelected = () => {
                            selectedBox.innerHTML = '';
                            hiddenBox.innerHTML = '';
                            selected.forEach((person) => {
                                const chip = document.createElement('span');
                                chip.className = 'inline-flex items-center gap-2 rounded-full bg-emerald-50 text-emerald-900 text-sm px-3 py-1';
                                chip.innerHTML = `<span>${escapeHtml(person.name)} (${escapeHtml(person.email)})</span>`;
                                const remove = document.createElement('button');
                                remove.type = 'button';
                                remove.className = 'text-emerald-800 font-semibold';
                                remove.setAttribute('aria-label', 'Remover ' + person.name);
                                remove.textContent = '×';
                                remove.addEventListener('click', () => {
                                    selected.delete(person.id);
                                    renderSelected();
                                    updateDistributionState();
                                });
                                chip.appendChild(remove);
                                selectedBox.appendChild(chip);

                                const input = document.createElement('input');
                                input.type = 'hidden';
                                input.name = 'reviewer_ids[]';
                                input.value = String(person.id);
                                hiddenBox.appendChild(input);
                            });
                        };

                        const updateDistributionState = () => {
                            const selectedCount = selected.size;
                            const requiredCount = Number(quantityInput.value || 0);

                            if (!distributionAllowed) {
                                submitButton.disabled = true;
                                submitButton.classList.add('opacity-60', 'cursor-not-allowed');
                                hint.textContent = 'A distribuição só fica disponível dentro do prazo de avaliação.';
                                hint.className = 'text-xs text-slate-500 mt-1';
                                return;
                            }

                            const reviewersOk = requiredCount > 0 && selectedCount === requiredCount;
                            const worksOk = eligibleWorksCount > 0;
                            const isValid = reviewersOk && worksOk;

                            submitButton.disabled = !isValid;
                            submitButton.classList.toggle('opacity-60', !isValid);
                            submitButton.classList.toggle('cursor-not-allowed', !isValid);

                            if (requiredCount <= 0) {
                                hint.textContent = 'Informe a quantidade de avaliadores por trabalho.';
                                hint.className = 'text-xs text-amber-800 mt-1';
                                return;
                            }

                            if (!worksOk) {
                                hint.textContent = 'Não há trabalhos elegíveis para distribuição neste momento.';
                                hint.className = 'text-xs text-amber-800 mt-1';
                                return;
                            }

                            if (isValid) {
                                const worksLabel = eligibleWorksCount === 1 ? 'trabalho elegível' : 'trabalhos elegíveis';
                                hint.textContent = `${eligibleWorksCount} ${worksLabel}. ${selectedCount} avaliador(es) por trabalho.`;
                                hint.className = 'text-xs text-emerald-700 mt-1';
                                return;
                            }

                            hint.textContent = `Selecione exatamente ${requiredCount} avaliador(es). Atualmente: ${selectedCount}.`;
                            hint.className = 'text-xs text-amber-800 mt-1';
                        };

                        const addPerson = (person) => {
                            selected.set(Number(person.id), {
                                id: Number(person.id),
                                name: person.name,
                                email: person.email,
                            });
                            searchInput.value = '';
                            resultsBox.classList.add('hidden');
                            resultsBox.innerHTML = '';
                            renderSelected();
                            updateDistributionState();
                        };

                        const renderResults = (people) => {
                            const pending = people.filter((person) => !selected.has(Number(person.id)));
                            if (pending.length === 0) {
                                resultsBox.innerHTML = '<p class="px-4 py-3 text-sm text-slate-500 m-0">Nenhuma conta encontrada com esse e-mail.</p>';
                                resultsBox.classList.remove('hidden');
                                return;
                            }

                            resultsBox.innerHTML = pending.map((person) => (
                                `<button type="button" class="reviewer-result block w-full text-left px-4 py-3 hover:bg-slate-50 text-sm" data-id="${person.id}" data-name="${escapeHtml(person.name)}" data-email="${escapeHtml(person.email)}">`
                                + `<span class="font-medium text-slate-900">${escapeHtml(person.name)}</span>`
                                + `<span class="block text-slate-500">${escapeHtml(person.email)}</span>`
                                + '</button>'
                            )).join('');
                            resultsBox.classList.remove('hidden');
                        };

                        resultsBox.addEventListener('click', (event) => {
                            const button = event.target.closest('.reviewer-result');
                            if (!button) {
                                return;
                            }
                            addPerson({
                                id: button.dataset.id,
                                name: button.dataset.name,
                                email: button.dataset.email,
                            });
                        });

                        searchInput.addEventListener('input', () => {
                            window.clearTimeout(searchTimer);
                            const query = searchInput.value.trim().toLowerCase();
                            if (query.length < 3) {
                                resultsBox.classList.add('hidden');
                                resultsBox.innerHTML = '';
                                return;
                            }

                            searchTimer = window.setTimeout(async () => {
                                try {
                                    const response = await fetch(searchUrl + '?email=' + encodeURIComponent(query), {
                                        headers: { 'Accept': 'application/json' },
                                    });
                                    if (!response.ok) {
                                        return;
                                    }
                                    const payload = await response.json();
                                    renderResults(Array.isArray(payload.results) ? payload.results : []);
                                } catch (error) {
                                    resultsBox.classList.add('hidden');
                                }
                            }, 250);
                        });

                        document.addEventListener('click', (event) => {
                            if (!form.contains(event.target)) {
                                resultsBox.classList.add('hidden');
                            }
                        });

                        quantityInput.addEventListener('input', updateDistributionState);

                        try {
                            const initial = JSON.parse(initialNode?.textContent || '[]');
                            initial.forEach((person) => {
                                selected.set(Number(person.id), {
                                    id: Number(person.id),
                                    name: person.name,
                                    email: person.email,
                                });
                            });
                        } catch (error) {
                            selected.clear();
                        }
                        renderSelected();
                        updateDistributionState();
                    })();
                </script>
            @endif
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between mb-3">
            <h2 class="dash-title font-semibold text-lg m-0">Trabalhos</h2>
            @unless($works->isEmpty())
                <a href="{{ route('events.works.export', $event) }}"
                   class="dash-btn-secondary inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold no-underline self-start">
                    <ion-icon name="download-outline" aria-hidden="true"></ion-icon>
                    Exportar Excel
                </a>
            @endunless
        </div>

        @if($works->isEmpty())
            <div class="dash-card rounded-2xl p-8 text-center">
                <h3 class="dash-title font-semibold text-lg mb-2">Nenhuma submissão ainda</h3>
                <p class="dash-muted m-0">As submissões aparecerão aqui quando os estudantes enviarem trabalhos.</p>
            </div>
        @else
            <div class="dash-card dash-table works-datatable rounded-2xl">
                <table id="worksTable" class="w-full text-sm text-left">
                    <thead class="font-semibold border-b">
                        <tr>
                            <th scope="col" class="works-col-id px-3 py-3">ID</th>
                            <th scope="col" class="works-col-title px-3 py-3">Trabalho</th>
                            <th scope="col" class="works-col-author px-3 py-3">Autor principal</th>
                            <th scope="col" class="works-col-type px-3 py-3">Tipo</th>
                            <th scope="col" class="works-col-status px-3 py-3">Status</th>
                            <th scope="col" class="works-col-reviewers px-3 py-3 text-center">Avaliadores</th>
                            <th scope="col" class="works-col-decision px-3 py-3 text-center">Decisão final</th>
                            <th scope="col" class="works-col-actions px-3 py-3 text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @php $workSequence = 0; @endphp
                        @foreach($works as $work)
                            @php
                                $workSequence++;
                                $coauthorPayload = $work->authors
                                    ->filter(fn ($author) => ! $author->is_main_author)
                                    ->sortBy('author_order')
                                    ->map(fn ($author) => [
                                        'author_name' => $author->author_name,
                                        'author_email' => $author->author_email ?? '',
                                        'institution' => $author->institution ?? '',
                                    ])
                                    ->values()
                                    ->all();
                                $mainAuthorLabel = $work->submitter->name ?? 'não informado';
                                if ($work->submitter?->email) {
                                    $mainAuthorLabel .= ' ('.$work->submitter->email.')';
                                }
                            @endphp
                            <tr class="hover:bg-slate-50/80 align-middle">
                                <td data-label="ID" class="px-3 py-3 text-slate-500 font-mono whitespace-nowrap" data-order="{{ $workSequence }}">#{{ $workSequence }}</td>
                                <td data-label="Trabalho" class="px-3 py-3 font-medium text-slate-900">
                                    {{ $work->listTitleCompact(true) }}
                                </td>
                                <td data-label="Autor principal" class="px-3 py-3 text-slate-700">
                                    {{ $work->submitter->name ?? 'não informado' }}
                                </td>
                                <td data-label="Tipo" class="px-3 py-3 text-slate-700">
                                    {{ $workTypeLabels[$work->work_type] ?? $work->work_type }}
                                </td>
                                <td data-label="Status" class="px-3 py-3 text-slate-700">
                                    {{ $work->statusLabel() }}
                                </td>
                                <td data-label="Avaliadores" class="px-3 py-3 text-center text-slate-700">
                                    {{ $work->reviewer_assignments_count }}
                                </td>
                                @php
                                    $nReviewers = (int) $work->reviewer_assignments_count;
                                    $nCompleted = (int) ($work->reviewer_assignments_completed_count ?? 0);
                                    $allReviewersResponded = $nReviewers > 0 && $nCompleted === $nReviewers;
                                    $decisionTooltip = $work->decision_at
                                        ? 'Decisão registrada em '.$work->decision_at->format('d/m/Y H:i').'. '.$work->statusLabel().($work->decisionByUser ? ' · '.$work->decisionByUser->name : '')
                                        : null;
                                @endphp
                                <td data-label="Decisão final" class="px-3 py-3 text-center align-middle">
                                    @if(!$distributionAllowed)
                                        <span class="text-xs text-slate-400 cursor-default" title="Após encerrar o prazo de submissão você verá quando todos os pareceres foram enviados.">-</span>
                                    @elseif($work->coordinatorDecisionIsTerminal())
                                        @php
                                            $regTitle = $decisionTooltip ?? ('Situação fechada para novas decisões da coordenação. '.$work->statusLabel());
                                        @endphp
                                        <span class="inline-flex items-center justify-center gap-1 rounded-full bg-slate-200/90 text-slate-900 px-2.5 py-1 text-xs font-semibold ring-1 ring-slate-300/80 whitespace-nowrap" title="{{ $regTitle }}">
                                            <ion-icon name="shield-checkmark-outline" aria-hidden="true" class="text-base shrink-0"></ion-icon>
                                            Registrada
                                        </span>
                                        @if($work->decision_at)
                                            <span class="block text-[10px] text-slate-500 mt-1 font-normal leading-tight">{{ $work->decision_at->format('d/m/Y') }}</span>
                                        @endif
                                    @elseif($work->isAwaitingAuthorCorrection())
                                        @php $encaminhamentoTitle = $decisionTooltip ?? 'Aceito com correções. O autor ainda deve enviar a versão corrigida.'; @endphp
                                        <span class="inline-flex flex-col items-center gap-0.5 max-w-[11rem] mx-auto">
                                            <span class="dash-badge inline-flex items-center gap-1 rounded-full px-2 py-1 text-[11px] font-semibold" title="{{ $encaminhamentoTitle }}">
                                                <ion-icon name="time-outline" aria-hidden="true" class="text-base shrink-0"></ion-icon>
                                                Aguardando autor
                                            </span>
                                            <span class="text-[10px] leading-tight text-slate-500 text-center normal-case font-normal px-1">Versão corrigida</span>
                                        </span>
                                    @elseif($nReviewers === 0)
                                        <span class="text-xs text-slate-400" title="Nenhum avaliador vinculado a este trabalho.">-</span>
                                    @elseif($allReviewersResponded)
                                        <span class="dash-badge-positive inline-flex items-center justify-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap" title="Todos os avaliadores já enviaram o parecer. Na página Detalhes você pode registrar a decisão final da coordenação.">
                                            <ion-icon name="checkmark-done-outline" aria-hidden="true" class="text-base shrink-0"></ion-icon>
                                            Liberada
                                        </span>
                                    @else
                                        <span class="inline-flex flex-col items-center gap-0.5">
                                            <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 text-amber-900 px-2 py-1 text-[11px] font-medium ring-1 ring-amber-200/80 whitespace-nowrap" title="Aguardando envio do parecer de um ou mais avaliadores designados ({{ $nCompleted }}/{{ $nReviewers }} concluído(s)).">
                                                Aguardando pareceres
                                            </span>
                                            <span class="text-[10px] leading-tight text-slate-500 font-mono">{{ $nCompleted }}/{{ $nReviewers }}</span>
                                        </span>
                                    @endif
                                </td>
                                <td data-label="Ações" class="px-3 py-3 text-right">
                                    <div class="works-row-actions">
                                        <a href="{{ route('works.show', $work->id) }}"
                                           class="dash-btn inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold no-underline transition-colors">
                                            <ion-icon name="eye-outline" class="text-base"></ion-icon>
                                            Detalhes
                                        </a>
                                        <button type="button"
                                                class="dash-btn-secondary inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold"
                                                data-work-type-edit
                                                data-work-id="{{ $work->id }}"
                                                data-work-title="{{ $work->listTitleCompact(true) }}"
                                                data-work-name="{{ $work->coordinatorTitle() }}"
                                                data-work-type="{{ $work->work_type }}"
                                                data-main-author="{{ $mainAuthorLabel }}"
                                                data-coauthors="@json($coauthorPayload)"
                                                data-update-url="{{ route('works.type.update', $work) }}">
                                            <ion-icon name="create-outline" class="text-base"></ion-icon>
                                            Editar trabalho
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @php
                $workTypeOptions = $workTypeLabels;
                foreach ($event->acceptedWorkTypes() as $acceptedType) {
                    $workTypeOptions[$acceptedType] = $workTypeOptions[$acceptedType] ?? $acceptedType;
                }
                foreach ($works as $listedWork) {
                    $workTypeOptions[$listedWork->work_type] = $workTypeOptions[$listedWork->work_type] ?? $listedWork->work_type;
                }
                $reopenWork = null;
                $workEditRestore = null;
                $reopenId = (int) old('editing_work_id');
                if ($reopenId > 0) {
                    $reopenWork = $works->firstWhere('id', $reopenId);
                }
                if ($reopenWork) {
                    $workEditRestore = [
                        'id' => $reopenWork->id,
                        'update_url' => route('works.type.update', $reopenWork),
                        'title' => old('title', $reopenWork->coordinatorTitle()),
                        'work_type' => old('work_type', $reopenWork->work_type),
                        'label' => $reopenWork->listTitleCompact(true),
                        'main_author' => trim(($reopenWork->submitter->name ?? 'não informado').($reopenWork->submitter?->email ? ' ('.$reopenWork->submitter->email.')' : '')),
                        'coauthors' => old('coauthors_manual', []),
                    ];
                }
            @endphp
            @include('partials.event-form-remove-button-styles')
            <dialog id="work-type-modal" aria-labelledby="work-type-modal-title">
                <form method="POST" id="work-type-form" class="dash-card rounded-2xl p-4 sm:p-6 m-0" autocomplete="off">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="editing_work_id" id="editing-work-id" value="">
                    <h3 id="work-type-modal-title" class="dash-title font-semibold text-lg sm:text-xl m-0">Editar trabalho</h3>
                    <p id="work-type-modal-work" class="text-sm text-slate-600 mt-2 mb-4 break-words"></p>
                    @if($reopenWork && $errors->any())
                        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">
                            <ul class="m-0 pl-4 space-y-1">
                                @foreach($errors->all() as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div>
                            <label for="work-title-input" class="block text-sm font-medium text-slate-700 mb-2">Título do trabalho</label>
                            <input id="work-title-input" name="title" type="text" maxlength="1200" required class="dash-field w-full px-4 py-3 rounded-xl outline-none" placeholder="Título que aparece na lista e no certificado">
                        </div>
                        <div>
                            <label for="work-type-select" class="block text-sm font-medium text-slate-700 mb-2">Tipo do trabalho</label>
                            <select id="work-type-select" name="work_type" class="dash-field w-full px-4 py-3 rounded-xl outline-none" required>
                                @foreach($workTypeOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-500 m-0">Autor principal</p>
                        <p id="work-main-author" class="text-sm font-medium text-slate-900 mt-1 mb-0 break-words"></p>
                        <p class="text-xs text-slate-500 mt-1 mb-0">O autor principal permanece o mesmo. Aqui dá para alterar título, tipo e coautores.</p>
                    </div>
                    <div class="mt-5">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-sm font-medium text-slate-800 m-0">Coautores</p>
                                <p class="text-xs text-slate-500 mt-1 mb-0">Informe o e-mail de um participante cadastrado. Você pode incluir ou remover coautores, até 15.</p>
                            </div>
                            <button type="button" id="add-work-coauthor"
                                    class="dash-btn-secondary inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg text-sm font-semibold self-start">
                                <ion-icon name="person-add-outline" aria-hidden="true"></ion-icon>
                                Adicionar coautor
                            </button>
                        </div>
                        <div id="work-coauthors-list" class="space-y-3 mt-3"></div>
                        <p id="work-coauthors-empty" class="text-sm text-slate-500 mt-3 mb-0">Nenhum coautor informado.</p>
                    </div>
                    <div class="work-edit-actions flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 mt-5">
                        <button type="button" data-work-type-cancel class="dash-btn-secondary w-full sm:w-auto px-4 py-2.5 rounded-lg text-sm font-semibold">Cancelar</button>
                        <button type="submit" class="dash-btn w-full sm:w-auto px-4 py-2.5 rounded-lg text-sm font-semibold">Salvar</button>
                    </div>
                </form>
            </dialog>
            @if($workEditRestore)
                <script type="application/json" id="work-edit-restore">@json($workEditRestore)</script>
            @endif
            <style>
                .works-row-actions {
                    display: flex;
                    flex-wrap: wrap;
                    justify-content: flex-end;
                    gap: 0.4rem;
                }
                #work-type-modal {
                    border: 0;
                    padding: 0;
                    width: calc(100vw - 1rem);
                    max-width: calc(100vw - 1rem);
                    max-height: calc(100dvh - 1rem);
                    margin: auto;
                    background: transparent;
                    overflow: hidden;
                }
                #work-type-modal::backdrop {
                    background: rgba(15, 23, 42, 0.45);
                }
                #work-type-form {
                    max-height: calc(100dvh - 1rem);
                    overflow-y: auto;
                    -webkit-overflow-scrolling: touch;
                }
                #work-type-form .work-edit-actions {
                    position: sticky;
                    bottom: 0;
                    z-index: 1;
                    padding-top: 0.75rem;
                    background-color: inherit;
                }
                @media (min-width: 768px) {
                    #work-type-modal {
                        width: min(64rem, calc(100vw - 3rem));
                        max-width: calc(100vw - 3rem);
                        max-height: calc(100dvh - 3rem);
                    }
                    #work-type-form {
                        max-height: calc(100dvh - 3rem);
                    }
                }
            </style>
            <script>
                (function () {
                    const modal = document.getElementById('work-type-modal');
                    const form = document.getElementById('work-type-form');
                    const select = document.getElementById('work-type-select');
                    const titleInput = document.getElementById('work-title-input');
                    const workLabel = document.getElementById('work-type-modal-work');
                    const mainAuthor = document.getElementById('work-main-author');
                    const workIdInput = document.getElementById('editing-work-id');
                    const list = document.getElementById('work-coauthors-list');
                    const emptyState = document.getElementById('work-coauthors-empty');
                    const addButton = document.getElementById('add-work-coauthor');
                    const maxCoauthors = 15;
                    if (!modal || !form || !select || !titleInput || !workLabel || !mainAuthor || !workIdInput || !list || !addButton) {
                        return;
                    }

                    const fieldClass = 'dash-field w-full px-3 py-2 rounded-lg text-sm outline-none';

                    function ensureOption(current) {
                        if (current && !select.querySelector('option[value="' + CSS.escape(current) + '"]')) {
                            const option = document.createElement('option');
                            option.value = current;
                            option.textContent = current;
                            select.appendChild(option);
                        }
                        select.value = current;
                    }

                    function refreshCoauthorState() {
                        const count = list.querySelectorAll('.coauthor-row').length;
                        list.querySelectorAll('.coauthor-row').forEach(function (row, idx) {
                            row.querySelectorAll('[name]').forEach(function (input) {
                                input.name = input.name.replace(/coauthors_manual\[\d+\]/, 'coauthors_manual[' + idx + ']');
                            });
                        });
                        if (emptyState) {
                            emptyState.hidden = count > 0;
                        }
                        const full = count >= maxCoauthors;
                        addButton.disabled = full;
                        addButton.classList.toggle('opacity-50', full);
                        addButton.classList.toggle('cursor-not-allowed', full);
                    }

                    function buildCoauthorRow(data) {
                        const row = data || {};
                        const idx = list.querySelectorAll('.coauthor-row').length;
                        const wrap = document.createElement('div');
                        wrap.className = 'coauthor-row account-lookup dash-panel p-3 rounded-xl space-y-2';

                        const top = document.createElement('div');
                        top.className = 'flex justify-end';
                        const remove = document.createElement('button');
                        remove.type = 'button';
                        remove.className = 'btn-form-remove btn-remove-coauthor';
                        remove.innerHTML = '<ion-icon name="trash-outline" aria-hidden="true"></ion-icon> Remover';
                        top.appendChild(remove);

                        const grid = document.createElement('div');
                        grid.className = 'grid grid-cols-1 sm:grid-cols-3 gap-2 items-start';

                        const emailWrap = document.createElement('div');
                        const email = document.createElement('input');
                        email.type = 'email';
                        email.name = 'coauthors_manual[' + idx + '][author_email]';
                        email.placeholder = 'E-mail do participante';
                        email.setAttribute('data-lookup-role', 'participant');
                        email.autocomplete = 'off';
                        email.className = 'account-lookup-email ' + fieldClass;
                        email.value = row.author_email || '';
                        const status = document.createElement('p');
                        status.className = 'account-lookup-status dash-muted text-xs mt-1 m-0';
                        emailWrap.append(email, status);

                        const name = document.createElement('input');
                        name.type = 'text';
                        name.name = 'coauthors_manual[' + idx + '][author_name]';
                        name.placeholder = 'Nome';
                        name.readOnly = true;
                        name.className = 'account-lookup-name ' + fieldClass + ' bg-slate-50 cursor-not-allowed';
                        name.value = row.author_name || '';

                        const institution = document.createElement('input');
                        institution.type = 'text';
                        institution.name = 'coauthors_manual[' + idx + '][institution]';
                        institution.placeholder = 'Instituição / curso';
                        institution.readOnly = true;
                        institution.className = 'account-lookup-extra ' + fieldClass + ' bg-slate-50 cursor-not-allowed';
                        institution.value = row.institution || '';

                        grid.append(emailWrap, name, institution);
                        wrap.append(top, grid);
                        return wrap;
                    }

                    function renderCoauthors(rows) {
                        list.replaceChildren();
                        const items = Array.isArray(rows) ? rows : [];
                        items.slice(0, maxCoauthors).forEach(function (row) {
                            if (!row || typeof row !== 'object') {
                                return;
                            }
                            const email = String(row.author_email || '').trim();
                            const name = String(row.author_name || '').trim();
                            const institution = String(row.institution || '').trim();
                            if (email === '' && name === '' && institution === '') {
                                return;
                            }
                            list.appendChild(buildCoauthorRow(row));
                        });
                        refreshCoauthorState();
                    }

                    function openFromButton(button) {
                        const current = button.getAttribute('data-work-type') || '';
                        form.action = button.getAttribute('data-update-url') || '';
                        workIdInput.value = button.getAttribute('data-work-id') || '';
                        ensureOption(current);
                        titleInput.value = button.getAttribute('data-work-name') || '';
                        workLabel.textContent = button.getAttribute('data-work-title') || '';
                        mainAuthor.textContent = button.getAttribute('data-main-author') || 'não informado';
                        let coauthors = [];
                        try {
                            coauthors = JSON.parse(button.getAttribute('data-coauthors') || '[]');
                        } catch (error) {
                            coauthors = [];
                        }
                        renderCoauthors(coauthors);
                        if (!modal.open) {
                            modal.showModal();
                        }
                    }

                    document.addEventListener('click', (event) => {
                        const button = event.target.closest('[data-work-type-edit]');
                        if (!button) {
                            return;
                        }
                        openFromButton(button);
                    });

                    addButton.addEventListener('click', function () {
                        if (list.querySelectorAll('.coauthor-row').length >= maxCoauthors) {
                            return;
                        }
                        const wrap = buildCoauthorRow();
                        list.appendChild(wrap);
                        refreshCoauthorState();
                        if (typeof window.scrollAddedIntoView === 'function') {
                            window.scrollAddedIntoView(wrap);
                        } else {
                            wrap.querySelector('input')?.focus();
                        }
                    });

                    list.addEventListener('click', function (event) {
                        const button = event.target.closest('.btn-remove-coauthor');
                        if (!button || !list.contains(button)) {
                            return;
                        }
                        button.closest('.coauthor-row')?.remove();
                        refreshCoauthorState();
                    });

                    modal.querySelector('[data-work-type-cancel]')?.addEventListener('click', () => modal.close());
                    modal.addEventListener('click', (event) => {
                        if (event.target === modal) {
                            modal.close();
                        }
                    });

                    const saved = document.getElementById('work-edit-restore');
                    if (saved) {
                        let payload = {};
                        try {
                            payload = JSON.parse(saved.textContent || '{}');
                        } catch (error) {
                            payload = {};
                        }
                        form.action = payload.update_url || '';
                        workIdInput.value = payload.id || '';
                        ensureOption(payload.work_type || '');
                        titleInput.value = payload.title || '';
                        workLabel.textContent = payload.label || '';
                        mainAuthor.textContent = payload.main_author || 'não informado';
                        renderCoauthors(payload.coauthors || []);
                        modal.showModal();
                    }
                })();
            </script>
            @include('partials.account-lookup')
        @endif
    </div>
</div>
@endsection
