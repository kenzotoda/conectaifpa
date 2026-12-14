<section id="cert-modelo" class="dash-card scroll-mt-6 overflow-hidden rounded-2xl">
    <div class="dash-accent" aria-hidden="true"></div>
    <div class="p-6 sm:p-7 space-y-6">
        <div class="flex flex-wrap items-start gap-4">
            <span class="dash-avatar inline-flex h-11 min-w-[2.75rem] shrink-0 items-center justify-center rounded-xl text-sm font-bold">1</span>
            <div class="min-w-0 flex-1">
                <h2 class="dash-title text-lg font-bold tracking-tight m-0">Modelo e textos</h2>
                <p class="text-sm text-slate-600 m-0 mt-2 leading-relaxed">Um único modelo vale para todos os tipos de certificado. Logos, imagens e assinaturas precisam já estar no arquivo. O que muda de um tipo para outro é só o texto. A posição, o tamanho e o QR são os mesmos para todos.</p>
            </div>
        </div>

        <div class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950 leading-relaxed">
            Recomendado: <strong>1754 × 1240 pixels</strong>, orientação paisagem. Formatos aceitos: <strong>PDF, JPG e PNG</strong>. Imagens menores são ampliadas para chegar nessa resolução. Um arquivo já maior é mantido.
            @if($event->certificate_template_width && $event->certificate_template_height)
                <span class="block mt-1">Modelo atual: <strong>{{ $event->certificate_template_width }} × {{ $event->certificate_template_height }} pixels</strong>.</span>
            @endif
        </div>

        <form action="{{ route('events.certificates.template.store', $event) }}" method="POST" enctype="multipart/form-data" class="flex flex-col items-start gap-3">
            @csrf
            <label class="block w-full text-sm text-slate-700">
                <span class="font-medium text-slate-900">Arquivo do modelo</span>
                <input type="file" name="template" accept=".pdf,.jpg,.jpeg,.png,image/png,image/jpeg,application/pdf" required class="mt-1 block w-full text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-slate-800">
            </label>
            <button type="submit" class="dash-btn inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-semibold">Enviar modelo</button>
        </form>

        <form id="certificate-canvas-form" action="{{ route('events.certificates.canvas', $event) }}" method="POST" class="space-y-5">
            @csrf
            <input type="hidden" name="texts" id="certificate-texts-input">
            <input type="hidden" name="layout" id="certificate-layout-input">

            <div class="flex flex-col gap-6">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500 m-0 mb-2">Prévia</p>
                    <div id="cert-stage" class="relative w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-200" style="aspect-ratio: 1754 / 1240;">
                        @if($event->certificate_template_path)
                            <img id="cert-stage-bg" src="{{ route('events.certificates.template.show', $event) }}?v={{ $event->updated_at?->getTimestamp() }}" alt="Modelo do certificado" class="absolute inset-0 h-full w-full" style="object-fit: fill; z-index: 0; pointer-events: none;">
                        @else
                            <p class="absolute inset-x-4 top-4 m-0 text-center text-xs text-slate-500">Envie o modelo para ver a arte ao fundo. O texto e o QR já podem ser posicionados.</p>
                        @endif
                        <div id="cert-stage-text" class="cert-item absolute cursor-grab px-1" style="touch-action: none;">
                            <div id="cert-stage-text-body"></div>
                            <span class="cert-handle cert-handle-e" data-resize="text-w" title="Largura do texto"></span>
                            <span class="cert-handle cert-handle-se" data-resize="text-size" title="Tamanho da letra"></span>
                        </div>
                        <div id="cert-stage-qr-wrap" class="cert-item absolute cursor-grab" style="touch-action: none;">
                            <img id="cert-stage-qr" alt="QR de validação" src="{{ $certificateSampleQr }}" class="block w-full h-auto bg-white">
                            <span class="cert-handle cert-handle-se" data-resize="qr" title="Tamanho do QR"></span>
                        </div>
                    </div>
                    <p class="m-0 mt-2 text-xs text-slate-500">Arraste o texto ou o QR para mover. Puxe a alça da direita para a largura e a alça do canto para o tamanho. A prévia usa dados de exemplo e vale para todos os tipos.</p>
                </div>

                <div class="space-y-4">
                    <label class="block text-sm text-slate-700">
                        <span class="font-medium text-slate-900">Texto deste tipo</span>
                        <span class="block text-xs text-slate-500 mt-0.5">O modelo e o enquadramento continuam os mesmos. Coautores usam o texto de apresentação, com todos os autores em {nome}.</span>
                        <select id="certificate-type" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
                            @foreach($certificateTypes as $tipo => $label)
                                <option value="{{ $tipo }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                            <span class="text-sm font-medium text-slate-900">Texto</span>
                            <span class="flex items-center gap-3">
                                <button type="button" id="certificate-bold-selection" class="text-xs font-semibold text-slate-800">Negrito</button>
                                <button type="button" id="certificate-restore-text" class="text-xs font-semibold text-emerald-700">Restaurar texto padrão</button>
                            </span>
                        </div>
                        <textarea id="certificate-text" rows="8" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm leading-relaxed"></textarea>
                        <p class="m-0 mt-1 text-xs text-slate-500">Selecione uma palavra ou frase e clique em Negrito. O trecho fica entre asteriscos, como **palavra**, e aparece em negrito na prévia. Cada Enter vazio vira uma linha em branco na prévia e no certificado.</p>
                        <div class="flex flex-wrap gap-1.5 mt-2">
                            @foreach($certificateTags as $tag => $help)
                                <button type="button" class="certificate-tag rounded-full border border-slate-200 bg-slate-50 px-2 py-1 text-[11px] font-medium text-slate-700" data-tag="{{ '{'.$tag.'}' }}" title="{{ $help }}">{{ '{'.$tag.'}' }}</button>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex flex-col gap-3">
                        <label class="flex flex-col items-start text-sm text-slate-700">
                            <span>Cor</span>
                            <input id="certificate-color" type="color" class="mt-1 block h-10 w-full max-w-xs rounded-xl border border-slate-200 bg-white px-1">
                        </label>
                        <label class="text-sm text-slate-700">Alinhamento
                            <select id="certificate-align" class="mt-1 w-full max-w-xs rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
                                <option value="left">Esquerda</option>
                                <option value="center">Centro</option>
                                <option value="right">Direita</option>
                            </select>
                        </label>
                        <label class="text-sm text-slate-700">Peso
                            <select id="certificate-weight" class="mt-1 w-full max-w-xs rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
                                <option value="normal">Normal</option>
                                <option value="bold">Negrito</option>
                            </select>
                        </label>
                    </div>

                    <button type="submit" class="dash-btn inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-semibold">Salvar textos e posições</button>
                </div>
            </div>
        </form>
    </div>
</section>

<style>
    #cert-stage-text,
    #cert-stage-qr-wrap {
        z-index: 2;
        outline: 1px dashed rgba(22, 163, 74, 0.85);
        outline-offset: 2px;
    }
    .cert-handle {
        position: absolute;
        width: 12px;
        height: 12px;
        background: #fff;
        border: 2px solid #17853a;
        border-radius: 2px;
        z-index: 3;
        touch-action: none;
    }
    .cert-handle-e {
        right: -7px;
        top: 50%;
        margin-top: -6px;
        cursor: ew-resize;
    }
    .cert-handle-se {
        right: -7px;
        bottom: -7px;
        cursor: nwse-resize;
    }
</style>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var texts = @json($certificateTexts);
    var defaults = @json($certificateDefaults);
    var layout = @json($certificateLayout);
    var previewStageWidth = @json(\App\Services\CertificateCanvas::PREVIEW_STAGE_WIDTH);
    var previewPxPerUnit = @json(\App\Services\CertificateCanvas::PREVIEW_PX_PER_UNIT);
    var previewMinPx = @json(\App\Services\CertificateCanvas::PREVIEW_MIN_PX);
    var sample = @json($certificateSample);
    var bold = ['nome', 'evento', 'trabalho', 'tipo_trabalho', 'atividade', 'tipo_atividade', 'funcao', 'organizacao', 'instituicao', 'carga_horaria'];
    var typeInput = document.getElementById('certificate-type');
    var textInput = document.getElementById('certificate-text');
    var stageText = document.getElementById('cert-stage-text');
    var stageTextBody = document.getElementById('cert-stage-text-body');
    var stageQrWrap = document.getElementById('cert-stage-qr-wrap');
    var stageQr = document.getElementById('cert-stage-qr');
    var form = document.getElementById('certificate-canvas-form');
    if (!typeInput || !textInput || !stageText || !stageTextBody || !stageQrWrap || !stageQr || !form) {
        return;
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function applyTags(source) {
        var values = Object.assign({}, sample);
        if (typeInput.value === 'apresentacao') {
            values.nome = 'Maria Silva, João Souza e Ana Lima';
        }
        var hours = String(values.carga_horaria || '');
        var clause = hours && hours !== '-'
            ? ', com carga horária de <strong>' + escapeHtml(hours) + ' hora(s)</strong>'
            : '';
        var map = { '{clausula_carga}': clause };
        Object.keys(values).forEach(function (key) {
            var safe = escapeHtml(values[key] == null ? '' : values[key]).replace(/\n/g, '<br>');
            if (bold.indexOf(key) !== -1 && safe !== '' && safe !== '-') {
                safe = '<strong>' + safe + '</strong>';
            }
            map['{' + key + '}'] = safe;
        });
        var tokens = Object.keys(map).sort(function (a, b) { return b.length - a.length; });
        return String(source).replace(/\r\n/g, '\n').split('\n').map(function (line) {
            if (line.trim() === '') {
                return '&nbsp;';
            }
            return line.split(/\*\*(.+?)\*\*/).map(function (part, index) {
                var rendered = escapeHtml(part);
                tokens.forEach(function (token) {
                    rendered = rendered.split(token).join(map[token]);
                });
                return index % 2 === 1 ? '<strong>' + rendered + '</strong>' : rendered;
            }).join('');
        }).filter(function (rendered) {
            if (rendered === '&nbsp;') {
                return true;
            }
            var plain = rendered.replace(/<[^>]+>/g, '').replace(/&nbsp;/g, ' ').trim();
            return plain !== '' && !/:\s*$/.test(plain);
        }).join('<br>');
    }

    function clamp(value, min, max) {
        return Math.max(min, Math.min(max, Math.round(value * 10) / 10));
    }

    function paint() {
        var text = layout.text;
        var qr = layout.qr;
        stageText.style.left = text.x + '%';
        stageText.style.top = text.y + '%';
        stageText.style.width = text.w + '%';
        var stageWidth = document.getElementById('cert-stage').getBoundingClientRect().width || previewStageWidth;
        var fontPx = Math.max(previewMinPx, text.size * previewPxPerUnit) * (stageWidth / previewStageWidth);
        stageText.style.fontSize = fontPx + 'px';
        stageText.style.color = text.color;
        stageText.style.textAlign = text.align;
        stageText.style.fontWeight = text.weight;
        stageText.style.lineHeight = '1.45';
        stageTextBody.innerHTML = applyTags(textInput.value);
        stageQrWrap.style.left = qr.x + '%';
        stageQrWrap.style.top = qr.y + '%';
        stageQrWrap.style.width = qr.size + '%';
        document.getElementById('certificate-color').value = text.color;
        document.getElementById('certificate-align').value = text.align;
        document.getElementById('certificate-weight').value = text.weight;
    }

    function rememberText() {
        texts[typeInput.value] = textInput.value;
    }

    function showType(tipo) {
        textInput.value = texts[tipo] || defaults[tipo] || '';
        paint();
    }

    function pointerDrag(event, onMove) {
        if (event.button !== 0) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        var stage = document.getElementById('cert-stage');
        var rect = stage.getBoundingClientRect();
        var startX = event.clientX;
        var startY = event.clientY;
        function move(ev) {
            onMove((ev.clientX - startX) / rect.width * 100, (ev.clientY - startY) / rect.height * 100);
            paint();
        }
        function up() {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', up);
        }
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', up);
    }

    typeInput.addEventListener('change', function () {
        showType(typeInput.value);
    });
    textInput.addEventListener('input', function () {
        rememberText();
        paint();
    });
    document.getElementById('certificate-bold-selection').addEventListener('click', function () {
        var start = textInput.selectionStart || 0;
        var end = textInput.selectionEnd || 0;
        var value = textInput.value;
        var selected = value.slice(start, end);
        if (selected === '') {
            textInput.value = value.slice(0, start) + '****' + value.slice(end);
            textInput.selectionStart = textInput.selectionEnd = start + 2;
        } else if (selected.indexOf('**') === 0 && selected.lastIndexOf('**') === selected.length - 2 && selected.length >= 4) {
            var inner = selected.slice(2, -2);
            textInput.value = value.slice(0, start) + inner + value.slice(end);
            textInput.selectionStart = start;
            textInput.selectionEnd = start + inner.length;
        } else if (value.slice(Math.max(0, start - 2), start) === '**' && value.slice(end, end + 2) === '**') {
            textInput.value = value.slice(0, start - 2) + selected + value.slice(end + 2);
            textInput.selectionStart = start - 2;
            textInput.selectionEnd = end - 2;
        } else {
            textInput.value = value.slice(0, start) + '**' + selected + '**' + value.slice(end);
            textInput.selectionStart = start;
            textInput.selectionEnd = end + 4;
        }
        textInput.focus();
        rememberText();
        paint();
    });
    document.getElementById('certificate-restore-text').addEventListener('click', function () {
        textInput.value = defaults[typeInput.value] || '';
        rememberText();
        paint();
    });
    document.querySelectorAll('.certificate-tag').forEach(function (button) {
        button.addEventListener('click', function () {
            var tag = button.getAttribute('data-tag') || '';
            var start = textInput.selectionStart || 0;
            var end = textInput.selectionEnd || 0;
            textInput.value = textInput.value.slice(0, start) + tag + textInput.value.slice(end);
            textInput.focus();
            textInput.selectionStart = textInput.selectionEnd = start + tag.length;
            rememberText();
            paint();
        });
    });
    document.getElementById('certificate-color').addEventListener('input', function (event) {
        layout.text.color = event.target.value;
        paint();
    });
    document.getElementById('certificate-align').addEventListener('change', function (event) {
        layout.text.align = event.target.value;
        paint();
    });
    document.getElementById('certificate-weight').addEventListener('change', function (event) {
        layout.text.weight = event.target.value;
        paint();
    });
    stageText.addEventListener('pointerdown', function (event) {
        if (event.target.closest('.cert-handle')) {
            return;
        }
        var originX = layout.text.x;
        var originY = layout.text.y;
        pointerDrag(event, function (dx, dy) {
            layout.text.x = clamp(originX + dx, 0, 90);
            layout.text.y = clamp(originY + dy, 0, 88);
        });
    });
    stageQrWrap.addEventListener('pointerdown', function (event) {
        if (event.target.closest('.cert-handle')) {
            return;
        }
        var originX = layout.qr.x;
        var originY = layout.qr.y;
        pointerDrag(event, function (dx, dy) {
            layout.qr.x = clamp(originX + dx, 0, 92);
            layout.qr.y = clamp(originY + dy, 0, 88);
        });
    });
    stageText.querySelector('[data-resize="text-w"]').addEventListener('pointerdown', function (event) {
        var origin = layout.text.w;
        pointerDrag(event, function (dx) {
            layout.text.w = clamp(origin + dx, 15, 96);
        });
    });
    stageText.querySelector('[data-resize="text-size"]').addEventListener('pointerdown', function (event) {
        var originSize = layout.text.size;
        var originWidth = layout.text.w;
        pointerDrag(event, function (dx, dy) {
            layout.text.size = clamp(originSize + dy * 0.55, 8, 36);
            layout.text.w = clamp(originWidth + dx, 15, 96);
        });
    });
    stageQrWrap.querySelector('[data-resize="qr"]').addEventListener('pointerdown', function (event) {
        var origin = layout.qr.size;
        pointerDrag(event, function (dx, dy) {
            layout.qr.size = clamp(origin + Math.max(dx, dy), 6, 28);
        });
    });
    form.addEventListener('submit', function () {
        rememberText();
        document.getElementById('certificate-texts-input').value = JSON.stringify(texts);
        document.getElementById('certificate-layout-input').value = JSON.stringify(layout);
    });

    showType(typeInput.value);
    window.addEventListener('resize', paint);
});
</script>
@endpush
