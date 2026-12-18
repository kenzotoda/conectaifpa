@extends('layouts.newMain')

@php
    use App\Models\WorkPresentation;
@endphp

@section('title', 'Certificados: '.$event->title)

@section('content')
<div class="dash-page min-h-screen">
<div class="max-w-5xl mx-auto px-4 py-10 pb-14 space-y-8 sm:space-y-10">
    <div class="dash-card flex flex-col lg:flex-row lg:items-start lg:justify-between gap-6 rounded-2xl p-6 sm:p-7">
        <div>
            <p class="text-sm mb-2 m-0">
                <a href="{{ route('events.show', $event->id) }}" class="dash-link inline-flex font-semibold no-underline">← Voltar ao evento</a>
            </p>
            <h1 class="dash-title text-2xl sm:text-[1.65rem] font-bold tracking-tight m-0">Certificados e presença</h1>
            <p class="dash-text mt-3 m-0 max-w-2xl text-sm leading-relaxed">
                Há três marcações separadas: <strong>participação geral</strong>, <strong>apresentações</strong> (eventos com submissão) e <strong>atividades</strong>. O visual de cada PDF vem do modelo enviado nesta tela. O texto muda conforme o tipo, com as tags dos dados do certificado.
            </p>
            <p class="dash-muted text-xs m-0 mt-4 max-w-2xl leading-relaxed">Ao usar qualquer botão <strong>Salvar</strong> abaixo, a página recarrega e mostra <strong>no topo</strong> se as alterações foram gravadas (mensagem em verde).</p>
        </div>
        <div class="flex flex-wrap gap-2.5 shrink-0 lg:justify-end lg:items-start">
            <a href="{{ route('events.certificates.issued', $event) }}" class="dash-btn inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold no-underline transition-colors">
                Emitidos (lista)
            </a>
        </div>
    </div>

    <nav class="dash-card rounded-2xl p-5" aria-label="Seções desta página">
        <p class="dash-muted text-[11px] font-bold uppercase tracking-wider m-0 mb-3">Índice</p>
        <ul class="flex flex-wrap gap-x-5 gap-y-2.5 text-sm m-0 list-none p-0 leading-snug">
            <li><a href="#cert-modelo" class="dash-link font-medium no-underline rounded-lg px-2 py-1 -mx-2">1. Modelo e textos</a></li>
            <li><a href="#cert-presenca-geral" class="dash-link font-medium no-underline rounded-lg px-2 py-1 -mx-2">2. Presença geral</a></li>
            @if($event->acceptsSubmissions())
                <li><a href="#cert-apresentacao" class="dash-link font-medium no-underline rounded-lg px-2 py-1 -mx-2">3. Apresentação de trabalhos</a></li>
            @endif
            <li><a href="#cert-atividades" class="dash-link font-medium no-underline rounded-lg px-2 py-1 -mx-2">@if($event->acceptsSubmissions())4.@else 3. @endif Atividades</a></li>
            <li><a href="#cert-funcoes" class="dash-link font-medium no-underline rounded-lg px-2 py-1 -mx-2">@if($event->acceptsSubmissions())5.@else 4. @endif Avaliador, convidado e organização</a></li>
            <li><a href="#cert-manual" class="dash-link font-medium no-underline rounded-lg px-2 py-1 -mx-2">{{ $manualSectionNumber }}. Gerar manualmente</a></li>
        </ul>
    </nav>

    @if($globalCertificatesBlockMessage)
        <div class="rounded-xl border border-amber-200/95 bg-amber-50/95 text-amber-950 px-4 py-3.5 text-sm shadow-sm ring-1 ring-amber-100/90" role="status">
            <p class="font-semibold m-0 mb-1">Para emitir qualquer certificado neste evento</p>
            <p class="m-0 leading-relaxed">{{ $globalCertificatesBlockMessage }}</p>
        </div>
    @endif

    @if (session('msg'))
        @php
            $isSavedFeedback = session()->has('saved_ok') && session('saved_ok');
            $isPartialSave = session()->has('saved_ok') && session('saved_ok') === false;
            $isGenericFlash = ! session()->has('saved_ok');
        @endphp
        <div
            @class([
                'flex gap-3 items-start rounded-xl border px-4 py-3.5 text-sm shadow-sm ring-1',
                'border-emerald-300 bg-emerald-50 text-emerald-950 ring-emerald-100' => $isSavedFeedback,
                'border-amber-200 bg-amber-50 text-amber-950 ring-amber-100' => $isPartialSave,
                'border-slate-200 bg-slate-50 text-slate-800 ring-slate-100' => $isGenericFlash,
            ])
            @if($isSavedFeedback) role="status" aria-live="polite" @endif
        >
            @if($isSavedFeedback)
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white text-xs font-bold" title="Gravado">OK</span>
            @endif
            <span class="min-w-0 leading-relaxed">{{ session('msg') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-red-200/90 bg-red-50/95 text-red-900 px-4 py-3.5 text-sm space-y-1 shadow-sm shadow-red-900/5 ring-1 ring-red-100/80">
            @foreach ($errors->all() as $err)
                <p class="m-0">{{ $err }}</p>
            @endforeach
        </div>
    @endif

    @include('events.certificates.partials.modelo')

    {{-- 2 --}}
    <section id="cert-presenca-geral" class="dash-card scroll-mt-6 overflow-hidden rounded-2xl">
        <div class="dash-accent" aria-hidden="true"></div>
        <div class="p-6 sm:p-7 space-y-5">
            <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
                <div class="flex flex-wrap items-start gap-4 min-w-0">
                    <span class="dash-avatar inline-flex h-11 min-w-[2.75rem] shrink-0 items-center justify-center rounded-xl text-sm font-bold">2</span>
                    <div class="min-w-0">
                        <h2 class="dash-title text-lg font-bold tracking-tight m-0">Participação geral no evento</h2>
                        <p class="text-sm text-slate-600 m-0 mt-2 leading-relaxed">Presença <strong>independente</strong> de trabalho ou atividade. Apenas perfil <strong>participante</strong> inscrito. A carga horária do certificado de participação é definida na criação ou na edição do evento. Depois das presenças, é possível emitir os certificados de participação em lote.</p>
                    </div>
                </div>
                <p class="dash-badge m-0 shrink-0 rounded-full px-3.5 py-2 text-xs font-semibold uppercase tracking-wide">Emitidos<br><span class="dash-title text-xl font-black normal-case tracking-normal">{{ $certCounts['participation'] }}</span></p>
            </div>
            <p class="text-sm text-slate-600 m-0">Carga horária do certificado: <strong>{{ $event->certificate_total_hours !== null ? rtrim(rtrim((string) $event->certificate_total_hours, '0'), '.').' h' : 'não informada' }}</strong>. Altere na edição do evento.</p>
            <div class="rounded-xl border border-slate-200/70 bg-white p-4 sm:p-5 shadow-sm">
                <form id="event-presence-form" action="{{ route('events.certificates.presence', $event) }}" method="POST" class="space-y-4">
                    @csrf
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs font-medium text-slate-600 m-0">Lista de participantes (rolável em eventos com muitas inscrições)</p>
                        @if($participantUsers->isNotEmpty())
                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="dash-btn-secondary px-3 py-1.5 rounded-lg text-xs font-semibold" data-presence-toggle="all">Marcar todos</button>
                                <button type="button" class="dash-btn-secondary px-3 py-1.5 rounded-lg text-xs font-semibold" data-presence-toggle="none">Desmarcar todos</button>
                            </div>
                        @endif
                    </div>
                    <div class="max-h-[min(32rem,58svh)] overflow-y-auto overscroll-y-contain rounded-xl border border-slate-100 bg-gradient-to-b from-slate-50/50 to-white divide-y divide-slate-100/80 shadow-inner ring-1 ring-slate-100/60">
                        @if($participantUsers->isEmpty())
                            <p class="text-sm text-slate-500 m-0 px-3 py-6 text-center">Nenhum participante inscrito.</p>
                        @elseif($event->modality === 'Híbrido')
                            @foreach($participantUsers as $u)
                                @php $p = $presences->get($u->id); @endphp
                                <div class="px-3 py-2.5 text-sm text-slate-800">
                                    <p class="m-0 font-medium">{{ $u->name }} <span class="text-slate-500 text-xs font-normal">({{ $u->email }})</span></p>
                                    <div class="mt-2 flex flex-wrap gap-4">
                                        <label class="inline-flex items-center gap-2">
                                            <input type="checkbox" name="presente_presencial[]" value="{{ $u->id }}" @checked($p && $p->presente_presencial) class="rounded border-slate-300 text-emerald-600">
                                            Presencial
                                        </label>
                                        <label class="inline-flex items-center gap-2">
                                            <input type="checkbox" name="presente_online[]" value="{{ $u->id }}" @checked($p && $p->presente_online) class="rounded border-slate-300 text-emerald-600">
                                            Online
                                        </label>
                                    </div>
                                </div>
                            @endforeach
                        @else
                            @foreach($participantUsers as $u)
                                @php $p = $presences->get($u->id); @endphp
                                <label class="flex items-center gap-3 px-3 py-2.5 text-sm text-slate-800 cursor-pointer hover:bg-emerald-50/40 transition-colors">
                                    <input type="checkbox" name="presente[]" value="{{ $u->id }}" @checked($event->modality === 'Online' ? ($p && $p->presente_online) : ($p && ($p->presente_presencial || ($p->presente && ! $p->presente_online)))) class="rounded border-slate-300 text-emerald-600 shadow-sm focus:ring-emerald-500 focus:ring-offset-0">
                                    <span>{{ $u->name }} <span class="text-slate-500 text-xs font-normal">({{ $u->email }})</span></span>
                                </label>
                            @endforeach
                        @endif
                    </div>
                    <button type="submit" class="dash-btn inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-semibold">Salvar presença geral</button>
                </form>
            </div>
            <div class="rounded-xl border border-slate-100 bg-slate-50/50 px-4 py-4 sm:px-5">
                @unless($participationBatchBlock)
                    <form action="{{ route('events.certificates.generate.participation', $event) }}" method="POST" class="inline-block cert-batch-swal-confirm" data-cert-batch="participation" data-swal-title="Gerar em lote: participação" data-swal-text="Confirma a geração em lote dos certificados de participação? O PDF já existente é regravado só quando o texto muda, e o e-mail sai apenas na primeira emissão.">
                        @csrf
                        <button type="submit" class="dash-btn inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-semibold">Gerar certificados de participação</button>
                    </form>
                @else
                    <span class="text-sm text-amber-950 bg-amber-50 border border-amber-200/90 rounded-xl px-4 py-3 inline-block max-w-xl shadow-sm">{{ $participationBatchBlock }}</span>
                @endunless
            </div>
        </div>
    </section>

    @if($event->acceptsSubmissions())
        {{-- 3 --}}
        <section id="cert-apresentacao" class="dash-card scroll-mt-6 overflow-hidden rounded-2xl">
            <div class="dash-accent" aria-hidden="true"></div>
            <div class="p-6 sm:p-7 space-y-5">
                <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
                    <div class="flex flex-wrap items-start gap-4 min-w-0">
                        <span class="dash-avatar inline-flex h-11 min-w-[2.75rem] shrink-0 items-center justify-center rounded-xl text-sm font-bold">3</span>
                        <div class="min-w-0">
                            <h2 class="dash-title text-lg font-bold tracking-tight m-0">Apresentação de trabalho (submissão)</h2>
                            <ul class="dash-text text-sm m-0 mt-3 pl-4 list-[square] space-y-1.5 leading-relaxed">
                                <li><strong>Presença:</strong> <strong>Apresentado</strong> ou <strong>Ausente</strong>. Só as apresentações confirmadas entram na emissão em lote. O título usado no certificado é o que está salvo na lista de trabalhos.</li>
                                <li>O certificado de apresentação fica sem carga horária.</li>
                                <li><strong>Ausente</strong> apenas registra motivo, sem certificado.</li>
                            </ul>
                            <p class="text-sm m-0 mt-3">
                                <a href="{{ route('events.presentations.manage', $event) }}" class="dash-badge-positive inline-flex items-center gap-1 rounded-lg px-2 py-1 font-semibold no-underline">Cronograma de apresentações</a>
                                <span class="text-slate-500 text-sm ml-2">horário e local continuam sendo ajustados nesta página.</span>
                            </p>
                        </div>
                    </div>
                    <p class="dash-badge m-0 shrink-0 rounded-full px-3.5 py-2 text-xs font-semibold uppercase tracking-wide">Emitidos<br><span class="dash-title text-xl font-black normal-case tracking-normal">{{ $certCounts['presentation'] }}</span></p>
                </div>

                @if($presentationWorks->isEmpty())
                    <div class="dash-panel rounded-xl px-4 py-8 text-center text-sm dash-text">
                        Nenhum trabalho agendado neste momento (com apresentação salva e status compatível). Quando houver, os cartões aparecem aqui.
                    </div>
                @else
                    <form action="{{ route('events.certificates.presentation-rows', $event) }}" method="POST" class="space-y-4">
                        @csrf
                        <div class="space-y-4 max-h-[min(40rem,62svh)] overflow-y-auto overscroll-y-contain rounded-2xl border border-slate-200/60 bg-gradient-to-b from-slate-50/70 to-white p-3 sm:p-4 shadow-inner">
                            @foreach($presentationWorks as $w)
                                @php $idx = $loop->index; @endphp
                                <input type="hidden" name="rows[{{ $idx }}][work_id]" value="{{ $w->id }}">
                                @php
                                    $__storedAtt = old('rows.'.$idx.'.attendance_status', $w->presentation->attendance_status ?? WorkPresentation::ATTENDANCE_AUSENTE);
                                    $__att = $__storedAtt === WorkPresentation::ATTENDANCE_PENDENTE ? WorkPresentation::ATTENDANCE_AUSENTE : $__storedAtt;
                                @endphp
                                <article class="dash-card group overflow-hidden rounded-2xl">
                                    <div class="dash-panel px-4 py-3.5 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 gap-x-4">
                                        <div class="min-w-0 flex-1">
                                            <p class="dash-muted text-[11px] font-bold uppercase tracking-wider m-0">Submissão / referência</p>
                                            <p class="font-semibold text-slate-900 m-0 mt-1 [overflow-wrap:anywhere] leading-snug">{{ $w->listTitleCompact(true) }}</p>
                                            <p class="text-sm text-slate-600 m-0 mt-1.5">
                                                <span class="text-slate-500 font-medium">Autor principal:</span> {{ $w->submitter?->name ?? '-' }}
                                            </p>
                                        </div>
                                        <div class="shrink-0 sm:pt-0">
                                            <a href="{{ route('works.show', $w) }}" class="dash-btn-secondary inline-flex items-center justify-center px-3.5 py-2 rounded-xl text-xs font-semibold no-underline">Ver trabalho</a>
                                        </div>
                                    </div>
                                    <div class="p-4 sm:p-5 space-y-4 bg-white">
                                        <div class="space-y-1.5 min-w-0">
                                            <label for="cert-pres-{{ $w->id }}" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Presença na apresentação</label>
                                            <select id="cert-pres-{{ $w->id }}" name="rows[{{ $idx }}][attendance_status]" class="dash-field block w-full min-h-[2.75rem] rounded-xl px-3 py-2.5 text-sm">
                                                <option value="{{ WorkPresentation::ATTENDANCE_APRESENTADO }}" @selected($__att === WorkPresentation::ATTENDANCE_APRESENTADO)>Apresentado</option>
                                                <option value="{{ WorkPresentation::ATTENDANCE_AUSENTE }}" @selected($__att === WorkPresentation::ATTENDANCE_AUSENTE)>Ausente</option>
                                            </select>
                                        </div>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                        <button type="submit" class="dash-btn inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-semibold">Salvar presença dos trabalhos</button>
                    </form>
                @endif

                <div class="rounded-xl border border-slate-100 bg-slate-50/60 px-4 py-4 sm:px-5 space-y-2">
                    @if(blank($presentationsBatchBlock))
                        <form action="{{ route('events.certificates.generate.presentations', $event) }}" method="POST" class="inline-block cert-batch-swal-confirm" data-cert-batch="presentations" data-swal-title="Gerar em lote: apresentação de trabalhos" data-swal-text="Confirma a geração em lote dos certificados de apresentação? Inclui trabalhos marcados como Apresentado e também os coautores, com o mesmo texto e todos os autores. Emite certificados novos ou atualiza o PDF quando os dados salvos tiverem mudado. A tela permanece aberta, com o carregamento, até o último PDF.">
                            @csrf
                            <button type="submit" class="dash-btn inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-semibold">Gerar certificados de apresentação</button>
                        </form>
                        <p class="text-xs text-slate-600 m-0 leading-relaxed max-w-xl">Somente após <strong>finalizar o evento</strong>, com presença e dados completos para cada trabalho <strong>Apresentado</strong>.</p>
                    @else
                        <span class="text-sm text-amber-950 bg-amber-50 border border-amber-200/90 rounded-xl px-4 py-3 inline-block max-w-xl shadow-sm">{{ $presentationsBatchBlock }}</span>
                    @endif
                </div>
            </div>
        </section>
    @else
        <section class="overflow-hidden rounded-2xl border border-dashed border-slate-300/90 bg-gradient-to-br from-slate-50 to-white p-6 sm:p-7 shadow-inner">
            <h2 class="text-base font-bold text-slate-900 tracking-tight m-0">Apresentação de trabalhos</h2>
            <p class="text-sm text-slate-600 m-0 mt-2 leading-relaxed">Este evento <strong>não aceita submissão de trabalhos</strong>. Os certificados de apresentação e a marcação por trabalho não se aplicam. Use <strong>participação geral</strong> e <strong>atividades</strong>.</p>
        </section>
    @endif

    {{-- Atividades --}}
    <section id="cert-atividades" class="dash-card scroll-mt-6 overflow-hidden rounded-2xl">
        <div class="dash-accent" aria-hidden="true"></div>
        <div class="p-6 sm:p-7 space-y-5">
            <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
                <div class="flex flex-wrap items-start gap-4 min-w-0">
                    <span class="dash-avatar inline-flex h-11 min-w-[2.75rem] shrink-0 items-center justify-center rounded-xl text-sm font-bold">{{ $event->acceptsSubmissions() ? '4' : '3' }}</span>
                    <div class="min-w-0">
                        <h2 class="dash-title text-lg font-bold tracking-tight m-0">Atividades do evento</h2>
                        <p class="text-sm text-slate-600 m-0 mt-2 leading-relaxed">A <strong>carga horária</strong> de cada atividade é definida na criação ou na edição do evento. Nesta tela, marque a <strong>presença</strong> de cada participante. A emissão dos certificados de atividade é <strong>somente em lote</strong>, após <strong>finalizar o evento</strong>.</p>
                        <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500 m-0 mt-2">Tabela com cabeçalho fixo e rolagem</p>
                    </div>
                </div>
                <p class="dash-badge m-0 shrink-0 rounded-full px-3.5 py-2 text-xs font-semibold uppercase tracking-wide">Emitidos<br><span class="dash-title text-xl font-black normal-case tracking-normal">{{ $certCounts['activity'] }}</span></p>
            </div>
            @if(blank($activitiesBatchBlock))
                <div class="dash-panel rounded-xl px-4 py-4 sm:px-5">
                    <form action="{{ route('events.certificates.generate.activities-all', $event) }}" method="POST" class="inline-block cert-batch-swal-confirm" data-cert-batch="activities" data-swal-title="Gerar em lote: certificados de atividades" data-swal-text="Confirma a geração em lote dos certificados de todas as atividades? Emite ou atualiza o PDF de quem teve presença marcada. A tela permanece aberta, com o carregamento, até o último PDF.">
                        @csrf
                        <button type="submit" class="dash-btn inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-semibold">Gerar certificados de atividades</button>
                    </form>
                    <p class="text-xs text-slate-700 m-0 mt-2 leading-relaxed">Só com <strong>evento finalizado</strong> e <strong>presença salva</strong> em cada atividade.</p>
                </div>
            @else
                <span class="text-sm text-amber-950 bg-amber-50 border border-amber-200/90 rounded-xl px-4 py-3 inline-block max-w-xl shadow-sm">{{ $activitiesBatchBlock }}</span>
            @endif

            <div class="dash-card dash-table rounded-2xl max-h-[min(30rem,55svh)] overflow-auto overscroll-contain">
                <table class="min-w-full text-sm">
                    <thead class="sticky top-0 z-10 text-left shadow-[0_1px_0_0_rgb(241_245_249)]">
                        <tr class="border-b border-slate-100 bg-gradient-to-r from-slate-50 via-slate-100/80 to-slate-50">
                            <th class="px-4 py-3 font-bold text-[11px] uppercase tracking-wide text-slate-600 bg-transparent">Atividade</th>
                            <th class="px-4 py-3 font-bold text-[11px] uppercase tracking-wide text-slate-600 bg-transparent">Quando</th>
                            <th class="px-4 py-3 font-bold text-[11px] uppercase tracking-wide text-slate-600 bg-transparent whitespace-nowrap">CH (h)</th>
                            <th class="px-4 py-3 font-bold text-[11px] uppercase tracking-wide text-slate-600 bg-transparent whitespace-nowrap">Presença</th>
                            <th class="px-4 py-3 font-bold text-[11px] uppercase tracking-wide text-slate-600 bg-transparent text-right">Lista</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100/90">
                        @forelse($activities as $act)
                            @php $_attDone = ($activityAttendanceCompleteById[(int) $act->id] ?? false); @endphp
                            <tr class="transition-colors hover:bg-amber-50/25">
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $act->title }}</td>
                                <td class="px-4 py-3 text-slate-600 whitespace-nowrap tabular-nums">{{ $act->start_at?->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3 text-slate-700 tabular-nums">{{ $act->workload_hours ?? '-' }}</td>
                                <td class="px-4 py-3 text-slate-700">
                                    @if($participantUsers->isEmpty())
                                        <span class="text-xs text-slate-400 font-medium">-</span>
                                    @elseif($_attDone)
                                        <span class="dash-badge-positive inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-semibold tracking-wide">Registrada</span>
                                    @else
                                        <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-950 shadow-sm shadow-amber-900/5">Pendente</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('events.certificates.activity.presence', [$event, $act]) }}" class="dash-link inline-flex items-center justify-center font-semibold text-xs no-underline rounded-lg px-2.5 py-1.5">Abrir lista de presença</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">Nenhuma atividade cadastrada.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section id="cert-funcoes" class="dash-card scroll-mt-6 overflow-hidden rounded-2xl">
        <div class="dash-accent" aria-hidden="true"></div>
        <div class="p-6 sm:p-7 space-y-5">
            <div class="flex flex-wrap items-start gap-4">
                <span class="dash-avatar inline-flex h-11 min-w-[2.75rem] shrink-0 items-center justify-center rounded-xl text-sm font-bold">{{ $event->acceptsSubmissions() ? '5' : '4' }}</span>
                <div class="min-w-0 flex-1">
                    <h2 class="dash-title text-lg font-bold tracking-tight m-0">Avaliador, convidado e organização</h2>
                    <p class="text-sm text-slate-600 m-0 mt-2 leading-relaxed">Quem enviou parecer, cada convidado da lista e cada organizador recebe certificado. A carga horária de cada um fica na <a href="/events/edit/{{ $event->id }}" class="dash-link font-semibold no-underline">edição do evento</a>, junto com a carga de participação. Depois de salvar lá, use <strong>Gerar</strong>.</p>
                </div>
            </div>
            @if($optionalCertificateBlock)
                <span class="text-sm text-amber-950 bg-amber-50 border border-amber-200/90 rounded-xl px-4 py-3 inline-block max-w-xl shadow-sm">{{ $optionalCertificateBlock }}</span>
            @endif
            <div class="grid md:grid-cols-3 gap-4">
                @foreach ([
                    'reviewers' => ['Avaliador', 'Quem enviou parecer recebe o certificado, inclusive o coordenador que avaliou os trabalhos.', $optionalEligible['reviewers'], $optionalIssued['reviewers'], $event->certificate_reviewer_hours, 'events.certificates.generate.reviewers', 'Gerar certificados de avaliador', 'Gerar o certificado de avaliador deste evento.', 'Informe a carga horária do certificado de avaliador na edição do evento.'],
                    'guests' => ['Convidado', 'Cada convidado da lista recebe certificado, em qualquer função.', $optionalEligible['guests'], $optionalIssued['guests'], $event->certificate_guest_hours, 'events.certificates.generate.guests', 'Gerar certificados de convidado', 'Gerar o certificado de convidado deste evento.', 'Informe a carga horária do certificado de convidado na edição do evento.'],
                    'organization' => ['Organização', 'Cada organizador deste evento recebe certificado.', $optionalEligible['organization'], $optionalIssued['organization'], $event->certificate_organization_hours, 'events.certificates.generate.organization', 'Gerar certificados de organização', 'Gerar o certificado de organização deste evento.', 'Informe a carga horária do certificado de organização na edição do evento.'],
                ] as $key => [$label, $help, $eligible, $issued, $hours, $generateRoute, $buttonLabel, $swalText, $missingHours])
                    @php
                        $hoursLabel = ($hours !== null && $hours !== '' && is_numeric($hours))
                            ? rtrim(rtrim(number_format((float) $hours, 2, '.', ''), '0'), '.').' h'
                            : null;
                    @endphp
                    <article class="flex h-full flex-col gap-4 rounded-xl border border-slate-200 bg-slate-50/50 p-4">
                        <div class="min-w-0">
                            <span class="block font-semibold text-slate-900">{{ $label }}</span>
                            <span class="block text-sm text-slate-600 mt-1 leading-relaxed">{{ $help }}</span>
                        </div>
                        <p class="m-0 flex flex-wrap gap-2">
                            <span class="inline-flex items-center rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700">Elegíveis: {{ $eligible }}</span>
                            <span class="inline-flex items-center rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700">Emitidos: {{ $issued }}</span>
                        </p>
                        <p class="m-0 text-sm text-slate-600">Carga horária: <strong>{{ $hoursLabel ?? 'não informada' }}</strong></p>
                        @if($hoursLabel && ! $optionalCertificateBlock)
                            <form action="{{ route($generateRoute, $event) }}" method="POST" class="mt-auto cert-batch-swal-confirm" data-cert-batch="{{ $key }}" data-swal-title="{{ $buttonLabel }}" data-swal-text="{{ $swalText }}">
                                @csrf
                                <button type="submit" class="dash-btn inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-sm font-semibold">{{ $buttonLabel }}</button>
                            </form>
                        @elseif(! $hoursLabel)
                            <span class="mt-auto text-sm text-amber-950 bg-amber-50 border border-amber-200/90 rounded-xl px-4 py-3 inline-block">{{ $missingHours }}</span>
                        @endif
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section id="cert-manual" class="dash-card scroll-mt-6 overflow-hidden rounded-2xl">
        <div class="dash-accent" aria-hidden="true"></div>
        <div class="p-6 sm:p-7 space-y-5">
            <div class="flex flex-wrap items-start gap-4">
                <span class="dash-avatar inline-flex h-11 min-w-[2.75rem] shrink-0 items-center justify-center rounded-xl text-sm font-bold">{{ $manualSectionNumber }}</span>
                <div class="min-w-0 flex-1">
                    <h2 class="dash-title text-lg font-bold tracking-tight m-0">Gerar certificado manual</h2>
                    <p class="text-sm text-slate-600 m-0 mt-2 leading-relaxed">Emite participação, atividade, avaliador, convidado ou organização para quem já tem conta. O PDF usa o modelo e o texto desse tipo no tópico 1. Nome, carga horária e demais dados vêm da conta, do evento e, na atividade, da atividade escolhida. Cada geração envia o e-mail para as contas informadas, e a pessoa vê o PDF em Meus certificados.</p>
                    <p class="text-sm text-slate-600 m-0 mt-2 leading-relaxed">Esta geração fica só no certificado. Ela não inscreve a pessoa, não marca presença e não altera avaliadores, convidados ou organização.</p>
                </div>
            </div>

            @if($manualCertificateBlock)
                <span class="text-sm text-amber-950 bg-amber-50 border border-amber-200/90 rounded-xl px-4 py-3 inline-block max-w-xl shadow-sm">{{ $manualCertificateBlock }}</span>
            @else
                @if($manualCertificateTestMode)
                    <p class="text-sm text-amber-900 m-0 max-w-2xl rounded-xl border border-amber-200 bg-amber-50 px-4 py-3">Liberação de fluxo ativa neste ambiente. A geração manual está disponível para teste antes da finalização.</p>
                @endif
                @include('partials.account-lookup')
                <form action="{{ route('events.certificates.generate.manual', $event) }}" method="POST" class="space-y-4 cert-batch-swal-confirm" data-swal-title="Gerar certificados manuais" data-swal-text="Os PDFs serão emitidos para as contas informadas e o e-mail será enviado, mesmo que o certificado já exista. Ninguém será inscrito no evento.">
                    @csrf
                    <div class="grid sm:grid-cols-2 gap-4">
                        <label class="block text-sm">
                            <span class="block font-medium text-slate-800 mb-1.5">Tipo</span>
                            <select id="manual-cert-tipo" name="tipo" required class="dash-field w-full px-4 py-3 rounded-xl text-sm" data-activity-tipo="{{ \App\Models\Certificate::TYPE_ACTIVITY }}" data-guest-tipo="{{ \App\Models\Certificate::TYPE_GUEST }}">
                                <option value="">Escolha</option>
                                @foreach($manualCertificateTypes as $tipo => $label)
                                    <option value="{{ $tipo }}" @selected(old('tipo') === $tipo)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div id="manual-activity-field" class="text-sm" @if(old('tipo') !== \App\Models\Certificate::TYPE_ACTIVITY) hidden @endif>
                            <label class="block font-medium text-slate-800 mb-1.5" for="manual-cert-activity">Atividade</label>
                            <select id="manual-cert-activity" name="activity_id" class="dash-field w-full px-4 py-3 rounded-xl text-sm">
                                <option value="">Escolha</option>
                                @foreach($activities as $activity)
                                    <option value="{{ $activity->id }}" @selected((string) old('activity_id') === (string) $activity->id)>{{ $activity->title }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div id="manual-guest-field" class="text-sm" @if(old('tipo') !== \App\Models\Certificate::TYPE_GUEST) hidden @endif>
                            <label class="block font-medium text-slate-800 mb-1.5" for="manual-cert-role">Função no certificado de convidado</label>
                            <select id="manual-cert-role" name="guest_role" class="dash-field w-full px-4 py-3 rounded-xl text-sm">
                                <option value="">Escolha</option>
                                @foreach($manualGuestRoles as $role => $label)
                                    <option value="{{ $role }}" @selected(old('guest_role') === $role)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-medium text-slate-800 m-0">Contas</p>
                            <button type="button" id="manual-add-account" class="dash-btn-secondary px-3 py-1.5 rounded-lg text-xs font-semibold">Adicionar outra conta</button>
                        </div>
                        <div id="manual-account-list" class="space-y-3">
                            @php
                                $oldEmails = old('emails', ['']);
                                if (! is_array($oldEmails) || $oldEmails === []) {
                                    $oldEmails = [''];
                                }
                            @endphp
                            @foreach($oldEmails as $oldEmail)
                                <div class="manual-account-row account-lookup grid sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] gap-3 items-start">
                                    <div>
                                        <input type="email" name="emails[]" value="{{ $oldEmail }}" class="account-lookup-email dash-field w-full px-4 py-3 rounded-xl text-sm" data-lookup-role="conta" placeholder="E-mail de uma conta já criada" autocomplete="off">
                                        <p class="account-lookup-status text-xs text-slate-500 m-0 mt-1"></p>
                                    </div>
                                    <p class="account-lookup-name m-0 px-4 py-3 rounded-xl text-sm bg-slate-50 text-slate-400" data-placeholder="Nome da conta" style="user-select: none; -webkit-user-select: none;">Nome da conta</p>
                                    <button type="button" class="manual-remove-account dash-btn-secondary px-3 py-3 rounded-xl text-xs font-semibold">Remover</button>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <button type="submit" class="dash-btn inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-semibold">Gerar certificados manuais</button>
                </form>
            @endif
        </div>
    </section>
</div>
</div>

<div id="cert-batch-loading" class="cert-batch-loading hidden" role="alertdialog" aria-modal="true" aria-labelledby="cert-batch-loading-title" aria-live="polite" data-plan-url="{{ route('events.certificates.generate.plan', $event) }}" data-item-url="{{ route('events.certificates.generate.item', $event) }}" data-notice-url="{{ route('events.certificates.generate.notice', $event) }}">
    <div class="w-full max-w-md rounded-2xl bg-white px-6 py-7 text-center shadow-xl">
        <img src="{{ asset('images/cert-loading.svg') }}" alt="" width="72" height="72" class="mx-auto">
        <h2 id="cert-batch-loading-title" class="dash-title text-lg font-bold m-0 mt-4">Gerando certificados</h2>
        <p id="cert-batch-loading-count" class="text-sm text-slate-700 m-0 mt-2">Preparando a lista…</p>
        <p id="cert-batch-loading-label" class="text-sm font-medium text-slate-900 m-0 mt-2 min-h-[1.25rem]"></p>
        <p class="text-xs text-slate-500 m-0 mt-4 leading-relaxed">Não feche esta página. Cada PDF é gerado em seguida, até o último.</p>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.certificate-title-upper-input').forEach(function (el) {
        function applyUpper() {
            var upper = el.value.toLocaleUpperCase('pt-BR');
            if (el.value === upper) {
                return;
            }
            var start = el.selectionStart;
            var end = el.selectionEnd;
            el.value = upper;
            if (start !== null && end !== null) {
                el.setSelectionRange(start, end);
            }
        }
        el.addEventListener('input', applyUpper);
        applyUpper();
    });

    var presenceForm = document.getElementById('event-presence-form');
    if (presenceForm) {
        presenceForm.querySelectorAll('[data-presence-toggle]').forEach(function (button) {
            button.addEventListener('click', function () {
                var check = button.getAttribute('data-presence-toggle') === 'all';
                presenceForm.querySelectorAll('input[type="checkbox"]').forEach(function (input) {
                    input.checked = check;
                });
            });
        });
    }

    var manualTipo = document.getElementById('manual-cert-tipo');
    var manualActivity = document.getElementById('manual-activity-field');
    var manualGuest = document.getElementById('manual-guest-field');
    var manualList = document.getElementById('manual-account-list');

    function syncManualCertificateFields() {
        if (!manualTipo) {
            return;
        }
        var tipo = manualTipo.value;
        if (manualActivity) {
            manualActivity.hidden = tipo !== manualTipo.getAttribute('data-activity-tipo');
        }
        if (manualGuest) {
            manualGuest.hidden = tipo !== manualTipo.getAttribute('data-guest-tipo');
        }
    }

    if (manualTipo) {
        manualTipo.addEventListener('change', syncManualCertificateFields);
        syncManualCertificateFields();
    }

    var manualAdd = document.getElementById('manual-add-account');
    if (manualAdd && manualList) {
        manualAdd.addEventListener('click', function () {
            var row = manualList.querySelector('.manual-account-row');
            if (!row) {
                return;
            }
            var copy = row.cloneNode(true);
            copy.querySelectorAll('input').forEach(function (input) {
                input.value = '';
                delete input.dataset.accountState;
            });
            var copiedName = copy.querySelector('.account-lookup-name');
            if (copiedName && copiedName.tagName !== 'INPUT' && copiedName.tagName !== 'TEXTAREA') {
                copiedName.textContent = copiedName.getAttribute('data-placeholder') || '';
                copiedName.classList.add('text-slate-400');
                copiedName.classList.remove('text-slate-800');
            }
            var status = copy.querySelector('.account-lookup-status');
            if (status) {
                status.textContent = '';
            }
            manualList.appendChild(copy);
            if (window.scrollAddedIntoView) {
                window.scrollAddedIntoView(copy);
            }
        });

        manualList.addEventListener('click', function (event) {
            var button = event.target.closest('.manual-remove-account');
            if (!button || manualList.querySelectorAll('.manual-account-row').length < 2) {
                return;
            }
            var row = button.closest('.manual-account-row');
            if (row) {
                row.remove();
            }
        });
    }

    function runCertificateBatch(form) {
        var overlay = document.getElementById('cert-batch-loading');
        var countEl = document.getElementById('cert-batch-loading-count');
        var labelEl = document.getElementById('cert-batch-loading-label');
        var tokenInput = form.querySelector('input[name="_token"]');
        var token = tokenInput ? tokenInput.value : '';
        var batch = form.getAttribute('data-cert-batch');
        var button = form.querySelector('button[type="submit"]');

        function keepPage(event) {
            event.preventDefault();
            event.returnValue = '';
        }

        function showOverlay(countText, labelText) {
            overlay.classList.remove('hidden');
            countEl.textContent = countText;
            labelEl.textContent = labelText || '';
        }

        function postJson(url, payload) {
            return fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(payload)
            }).then(function (response) {
                return response.json().catch(function () {
                    return null;
                }).then(function (data) {
                    if (!response.ok || !data || data.ok === false) {
                        var fallback = response.status === 504
                            ? 'Este certificado passou do tempo de espera. Os anteriores foram gravados. Clique em gerar de novo para continuar.'
                            : 'Não foi possível gerar os certificados. Os já gravados continuam na lista. Clique em gerar de novo para continuar.';
                        throw new Error((data && data.message) || fallback);
                    }
                    return data;
                });
            });
        }

        function finish(updated, stopped, message) {
            return postJson(overlay.getAttribute('data-notice-url'), {
                batch: batch,
                updated: updated,
                stopped: stopped,
                message: message || ''
            }).then(function () {
                window.removeEventListener('beforeunload', keepPage);
                window.location.reload();
            }).catch(function (error) {
                window.removeEventListener('beforeunload', keepPage);
                showOverlay(error.message, '');
                if (button) {
                    button.disabled = false;
                }
            });
        }

        if (button) {
            button.disabled = true;
        }
        window.addEventListener('beforeunload', keepPage);
        showOverlay('Preparando a lista…', '');

        var updated = 0;

        postJson(overlay.getAttribute('data-plan-url'), { batch: batch }).then(function (plan) {
            var targets = plan.targets || [];
            var index = 0;

            function next() {
                if (index >= targets.length) {
                    return finish(updated, false, '');
                }
                var target = targets[index];
                showOverlay('Gerando ' + (index + 1) + ' de ' + targets.length, target.label || '');
                var payload = {
                    batch: batch,
                    kind: target.kind,
                    id: target.id
                };
                if (target.activity_id) {
                    payload.activity_id = target.activity_id;
                }
                return postJson(overlay.getAttribute('data-item-url'), payload).then(function (result) {
                    if (result.updated) {
                        updated += 1;
                    }
                    index += 1;
                    return next();
                });
            }

            return next();
        }).catch(function (error) {
            return finish(updated, true, error.message);
        });
    }

    document.querySelectorAll('form.cert-batch-swal-confirm').forEach(function (form) {
        function onConfirmSubmit(e) {
            e.preventDefault();
            var title = form.getAttribute('data-swal-title') || 'Confirmar';
            var text = form.getAttribute('data-swal-text') || '';

            function submitForm() {
                if (form.getAttribute('data-cert-batch')) {
                    runCertificateBatch(form);
                    return;
                }
                form.removeEventListener('submit', onConfirmSubmit);
                form.submit();
            }

            if (typeof window.Swal === 'undefined') {
                if (window.confirm(text || title)) {
                    submitForm();
                }
                return;
            }

            window.Swal.fire({
                icon: 'question',
                title: title,
                text: text,
                showCancelButton: true,
                confirmButtonText: 'Sim, continuar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
                focusCancel: true,
                customClass: {
                    confirmButton: 'swal2-confirm-rounded',
                    cancelButton: 'swal2-cancel-rounded',
                },
            }).then(function (result) {
                if (result.isConfirmed) {
                    submitForm();
                }
            });
        }

        form.addEventListener('submit', onConfirmSubmit);
    });
});
</script>
<style>
    .swal2-confirm-rounded { border-radius: 0.75rem !important; padding-left: 1.25rem !important; padding-right: 1.25rem !important; }
    .swal2-cancel-rounded { border-radius: 0.75rem !important; padding-left: 1.25rem !important; padding-right: 1.25rem !important; }
    .cert-batch-loading {
        position: fixed;
        inset: 0;
        z-index: 80;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1rem;
        background: rgba(15, 23, 42, 0.45);
    }
    .cert-batch-loading.hidden { display: none; }
</style>
@endpush
