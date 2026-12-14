<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Event;

class CertificateCanvas
{
    public const MIN_WIDTH = 1754;

    public const MIN_HEIGHT = 1240;

    /** Largura da prévia em px na página de certificados, com a coluna em max-w-5xl. */
    public const PREVIEW_STAGE_WIDTH = 918.4;

    public const PREVIEW_PX_PER_UNIT = 0.72;

    public const PREVIEW_MIN_PX = 8.0;

    /**
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            Certificate::TYPE_PARTICIPATION => 'Participação geral',
            Certificate::TYPE_PRESENTATION => 'Apresentação de trabalho',
            Certificate::TYPE_ACTIVITY => 'Atividade',
            Certificate::TYPE_REVIEWER => 'Avaliador',
            Certificate::TYPE_GUEST => 'Convidado',
            Certificate::TYPE_ORGANIZATION => 'Organização',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function tags(): array
    {
        return [
            'nome' => 'Nome de quem recebe. Na apresentação, todos os autores do trabalho',
            'evento' => 'Nome do evento',
            'carga_horaria' => 'Número da carga horária',
            'clausula_carga' => 'Trecho da carga horária, ou nada se ela não existir',
            'trabalho' => 'Título do trabalho',
            'tipo_trabalho' => 'Tipo do trabalho',
            'atividade' => 'Nome da atividade',
            'tipo_atividade' => 'Tipo da atividade',
            'funcao' => 'Função no certificado',
            'organizacao' => 'Organização',
            'instituicao' => 'Instituição',
            'periodo' => 'Período do evento',
            'periodo_atividade' => 'Período da atividade',
            'local' => 'Local',
            'modalidade' => 'Modalidade',
            'presenca' => 'Presença registrada',
            'matricula' => 'Matrícula',
            'data' => 'Data de emissão',
            'codigo' => 'Código de validação',
        ];
    }

    /**
     * @return array{text: array<string, mixed>, qr: array<string, float>}
     */
    public static function defaultLayout(): array
    {
        return [
            'text' => [
                'x' => 10,
                'y' => 34,
                'w' => 62,
                'size' => 13,
                'color' => '#10233f',
                'align' => 'center',
                'weight' => 'normal',
                'lineHeight' => 1.45,
            ],
            'qr' => [
                'x' => 76,
                'y' => 62,
                'size' => 14,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{text: array<string, mixed>, qr: array<string, float>}
     */
    public static function normalizeLayout(array $input): array
    {
        $defaults = self::defaultLayout();
        $text = is_array($input['text'] ?? null) ? $input['text'] : [];
        $qr = is_array($input['qr'] ?? null) ? $input['qr'] : [];
        $align = (string) ($text['align'] ?? $defaults['text']['align']);
        if (! in_array($align, ['left', 'center', 'right'], true)) {
            $align = 'center';
        }
        $weight = (string) ($text['weight'] ?? 'normal');
        if (! in_array($weight, ['normal', 'bold'], true)) {
            $weight = 'normal';
        }
        $color = strtolower((string) ($text['color'] ?? '#10233f'));
        if (! preg_match('/^#[0-9a-f]{6}$/', $color)) {
            $color = '#10233f';
        }

        return [
            'text' => [
                'x' => self::clamp($text['x'] ?? $defaults['text']['x'], 0, 90),
                'y' => self::clamp($text['y'] ?? $defaults['text']['y'], 0, 90),
                'w' => self::clamp($text['w'] ?? $defaults['text']['w'], 10, 100),
                'size' => self::clamp($text['size'] ?? $defaults['text']['size'], 8, 36),
                'color' => $color,
                'align' => $align,
                'weight' => $weight,
                'lineHeight' => 1.45,
            ],
            'qr' => [
                'x' => self::clamp($qr['x'] ?? $defaults['qr']['x'], 0, 92),
                'y' => self::clamp($qr['y'] ?? $defaults['qr']['y'], 0, 88),
                'size' => self::clamp($qr['size'] ?? $defaults['qr']['size'], 6, 28),
            ],
        ];
    }

    /**
     * @return array{text: array<string, mixed>, qr: array<string, float>}
     */
    public static function layout(Event $event): array
    {
        $stored = is_array($event->certificate_layout) ? $event->certificate_layout : [];

        return self::normalizeLayout($stored);
    }

    /**
     * @return array<string, string>
     */
    public static function texts(Event $event): array
    {
        $stored = is_array($event->certificate_texts) ? $event->certificate_texts : [];
        $out = [];
        foreach (array_keys(self::types()) as $tipo) {
            $out[$tipo] = trim((string) ($stored[$tipo] ?? ''));
        }

        return $out;
    }

    public static function sourceText(Event $event, string $tipo): string
    {
        if ($tipo === Certificate::TYPE_COAUTHOR) {
            $tipo = Certificate::TYPE_PRESENTATION;
        }

        $custom = trim((string) data_get($event->certificate_texts, $tipo, ''));

        return $custom !== '' ? $custom : self::defaultPlain($tipo);
    }

    public static function defaultPlain(string $tipo): string
    {
        $body = match ($tipo) {
            Certificate::TYPE_PRESENTATION => 'Certificamos que {nome} apresentaram o trabalho intitulado {trabalho}, no âmbito do evento {evento}, por {instituicao}.',
            Certificate::TYPE_ACTIVITY => 'Certificamos que {nome} participou da {tipo_atividade} \'{atividade}\'{clausula_carga}, no evento {evento}, promovido por {instituicao}.',
            Certificate::TYPE_REVIEWER => 'Certificamos que {nome} atuou como {funcao} dos trabalhos submetidos ao evento {evento}{clausula_carga}, sob a organização de {organizacao}, na instituição {instituicao}.',
            Certificate::TYPE_GUEST => 'Certificamos que {nome} participou como {funcao} do evento {evento}{clausula_carga}, sob a organização de {organizacao}, na instituição {instituicao}.',
            Certificate::TYPE_ORGANIZATION => 'Certificamos que {nome} integrou a organização do evento {evento}, na função de {funcao}{clausula_carga}, na instituição {instituicao}.',
            default => 'Certificamos que {nome} participou do evento {evento}{clausula_carga}, sob a organização de {organizacao}, na instituição {instituicao}.',
        };

        return $body."\n\nPeríodo: {periodo}\nPeríodo da atividade: {periodo_atividade}\nLocal: {local}\nModalidade: {modalidade}\nPresença: {presenca}\nMatrícula: {matricula}\nEmitido em: {data}\nCódigo de validação: {codigo}";
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function varsFrom(array $data): array
    {
        $hours = $data['hours'] ?? '';
        if ($hours === null || $hours === '-') {
            $hours = '';
        }

        return [
            'nome' => (string) ($data['recipientName'] ?? ''),
            'evento' => (string) ($data['eventTitle'] ?? ''),
            'carga_horaria' => (string) $hours,
            'trabalho' => (string) ($data['workTitle'] ?? ''),
            'tipo_trabalho' => (string) ($data['workType'] ?? ''),
            'atividade' => (string) ($data['activityTitle'] ?? ''),
            'tipo_atividade' => (string) ($data['activityTypeLabel'] ?? ''),
            'funcao' => (string) ($data['recipientRole'] ?? ''),
            'organizacao' => (string) ($data['organizer'] ?? ''),
            'instituicao' => (string) ($data['institution'] ?? ''),
            'periodo' => (string) ($data['period'] ?? ''),
            'periodo_atividade' => (string) ($data['activityPeriod'] ?? ''),
            'local' => (string) ($data['place'] ?? ''),
            'modalidade' => (string) ($data['modality'] ?? ''),
            'presenca' => (string) ($data['presence'] ?? ''),
            'matricula' => (string) ($data['matricula'] ?? ''),
            'data' => (string) ($data['issuedDate'] ?? ''),
            'codigo' => (string) ($data['validationCode'] ?? ''),
        ];
    }

    /**
     * @param  array<string, string>  $vars
     */
    public static function renderText(string $source, array $vars): string
    {
        $source = str_replace(["\r\n", "\r"], "\n", $source);
        $map = self::replacementMap($vars);
        $kept = [];
        foreach (explode("\n", $source) as $line) {
            if (trim($line) === '') {
                $kept[] = '&nbsp;';

                continue;
            }
            $rendered = self::renderLine($line, $map);
            $plain = trim(strip_tags(str_replace('&nbsp;', ' ', $rendered)));
            if ($plain === '' || preg_match('/:\s*$/u', $plain)) {
                continue;
            }
            $kept[] = $rendered;
        }

        return implode('<br>', $kept);
    }

    /**
     * A prévia desenha a fonte em pixels na largura fixa da página de certificados.
     * O PDF usa a mesma fração da folha A4, em pontos.
     */
    public static function previewFontPx(float $size): float
    {
        return max(self::PREVIEW_MIN_PX, $size * self::PREVIEW_PX_PER_UNIT);
    }

    public static function pageWidthPt(): float
    {
        return 297 * 72 / 25.4;
    }

    public static function fontSizePt(float $size): float
    {
        return round(self::previewFontPx($size) / self::PREVIEW_STAGE_WIDTH * self::pageWidthPt(), 2);
    }

    public static function revision(Event $event): string
    {
        return substr(hash('sha256', json_encode([
            'path' => (string) $event->certificate_template_path,
            'texts' => self::texts($event),
            'layout' => self::layout($event),
            'defaults' => array_map(
                fn (string $tipo) => self::defaultPlain($tipo),
                array_keys(self::types())
            ),
        ], JSON_UNESCAPED_UNICODE)), 0, 16);
    }

    /**
     * @param  array<string, string>  $vars
     * @return array<string, string>
     */
    private static function replacementMap(array $vars): array
    {
        $hours = trim((string) ($vars['carga_horaria'] ?? ''));
        $clause = ($hours === '' || $hours === '-')
            ? ''
            : ', com carga horária de <strong>'.e($hours).' hora(s)</strong>';

        $bold = ['nome', 'evento', 'trabalho', 'tipo_trabalho', 'atividade', 'tipo_atividade', 'funcao', 'organizacao', 'instituicao', 'carga_horaria'];
        $map = ['{clausula_carga}' => $clause];
        foreach ($vars as $key => $value) {
            $safe = nl2br(e($value), false);
            if (in_array($key, $bold, true) && $safe !== '' && $safe !== '-') {
                $safe = '<strong>'.$safe.'</strong>';
            }
            $map['{'.$key.'}'] = $safe;
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $map
     */
    private static function renderLine(string $line, array $map): string
    {
        $parts = preg_split('/\*\*(.+?)\*\*/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return strtr(e($line), $map);
        }

        $html = '';
        foreach ($parts as $index => $part) {
            $piece = strtr(e($part), $map);
            $html .= $index % 2 === 1 ? '<strong>'.$piece.'</strong>' : $piece;
        }

        return $html;
    }

    private static function clamp(mixed $value, float $min, float $max): float
    {
        $number = is_numeric($value) ? (float) $value : $min;

        return round(max($min, min($max, $number)), 2);
    }
}
