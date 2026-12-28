@extends('layouts.newMain')

@section('title', 'Certificados emitidos: '.$event->title)

@section('content')
<div class="dash-page min-h-screen">
<div class="max-w-7xl mx-auto px-4 py-8 sm:py-10 space-y-5">
    <div class="space-y-2">
        <p class="text-sm m-0"><a href="{{ route('events.certificates.index', $event) }}" class="dash-link no-underline">← Voltar</a></p>
        <h1 class="dash-title text-2xl font-bold m-0">Certificados emitidos</h1>
        <p class="dash-muted text-sm m-0">{{ $certificates->count() }} {{ $certificates->count() === 1 ? 'certificado' : 'certificados' }} deste evento.</p>
    </div>

    <div class="dash-card dash-table works-datatable issued-datatable rounded-2xl">
        <table id="issuedCertificatesTable" class="w-full text-sm text-left">
            <thead class="text-left">
                <tr>
                    <th class="issued-col-date px-3 py-3 font-medium">Data</th>
                    <th class="issued-col-person px-3 py-3 font-medium">Participante</th>
                    <th class="issued-col-type px-3 py-3 font-medium">Tipo</th>
                    <th class="issued-col-origin px-3 py-3 font-medium">Emissão</th>
                    <th class="issued-col-code px-3 py-3 font-medium">Código</th>
                    <th class="issued-col-pdf px-3 py-3 font-medium text-right">PDF</th>
                </tr>
            </thead>
            <tbody>
                @foreach($certificates as $c)
                    <tr class="border-t border-slate-100">
                        <td data-label="Data" class="issued-col-date px-3 py-3" data-order="{{ $c->data_emissao?->timestamp ?? 0 }}">
                            <span class="block whitespace-nowrap">{{ $c->data_emissao?->format('d/m/Y') }}</span>
                            <span class="block text-xs dash-muted whitespace-nowrap">{{ $c->data_emissao?->format('H:i') }}</span>
                        </td>
                        <td data-label="Participante" class="issued-col-person px-3 py-3">
                            <span class="block font-medium text-slate-900">{{ $c->recipientDisplayName() }}</span>
                            @if($c->user?->email)
                                <span class="block text-xs text-slate-500 break-all">{{ $c->user->email }}</span>
                            @elseif(! $c->user_id)
                                <span class="block text-xs text-slate-500">Sem conta. Baixe e entregue</span>
                            @endif
                        </td>
                        <td data-label="Tipo" class="issued-col-type px-3 py-3">
                            <span class="block">{{ \App\Models\Certificate::typeLabel($c->tipo) }}</span>
                            @if($c->work)
                                <span class="block text-xs text-slate-500">{{ $c->work->listTitleCompact(true) }}</span>
                            @endif
                        </td>
                        <td data-label="Emissão" class="issued-col-origin px-3 py-3">
                            @if($c->emitido_manualmente)
                                <span class="dash-badge inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold tracking-wide">Manual</span>
                            @else
                                <span class="dash-badge-positive inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold tracking-wide">Lote</span>
                            @endif
                        </td>
                        <td data-label="Código" class="issued-col-code px-3 py-3">
                            <span class="issued-code">{{ $c->codigo_validacao }}</span>
                        </td>
                        <td data-label="PDF" class="issued-col-pdf px-3 py-3 text-right">
                            <a href="{{ route('certificates.download', $c) }}" class="dash-btn-secondary inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-semibold no-underline whitespace-nowrap">Baixar</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
</div>
@endsection
