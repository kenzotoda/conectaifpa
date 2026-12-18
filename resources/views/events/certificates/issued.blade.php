@extends('layouts.newMain')

@section('title', 'Certificados emitidos: '.$event->title)

@section('content')
<div class="dash-page min-h-screen">
<div class="max-w-6xl mx-auto px-4 py-10 space-y-6">
    <p class="text-sm m-0"><a href="{{ route('events.certificates.index', $event) }}" class="dash-link no-underline">← Voltar</a></p>
    <h1 class="dash-title text-2xl font-bold m-0">Certificados emitidos</h1>

    <div class="dash-card dash-table works-datatable rounded-2xl">
        <table id="issuedCertificatesTable" class="w-full text-sm text-left">
            <thead class="text-left">
                <tr>
                    <th class="px-4 py-3 font-medium">Data</th>
                    <th class="px-4 py-3 font-medium">Participante</th>
                    <th class="px-4 py-3 font-medium">Tipo</th>
                    <th class="px-4 py-3 font-medium">Código</th>
                    <th class="px-4 py-3 font-medium text-right">PDF</th>
                </tr>
            </thead>
            <tbody>
                @foreach($certificates as $c)
                    <tr class="border-t border-slate-100">
                        <td class="px-4 py-2 whitespace-nowrap" data-order="{{ $c->data_emissao?->timestamp ?? 0 }}">{{ $c->data_emissao?->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-2">
                            {{ $c->recipientDisplayName() }}
                            @if(! $c->user_id)
                                <span class="block text-xs text-slate-500">Sem conta. Baixe e entregue</span>
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            {{ \App\Models\Certificate::typeLabel($c->tipo) }}
                            @if($c->work)
                                <span class="block text-xs text-slate-500">{{ $c->work->listTitleCompact(true) }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 font-mono text-xs">{{ $c->codigo_validacao }}</td>
                        <td class="px-4 py-2 text-right">
                            <a href="{{ route('certificates.download', $c) }}" class="dash-link font-medium no-underline">Baixar</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
</div>
@endsection
