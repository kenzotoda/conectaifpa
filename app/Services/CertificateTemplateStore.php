<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class CertificateTemplateStore
{
    public function __construct(
        private SupabaseObjectClient $objects
    ) {}

    public function store(Event $event, UploadedFile $file): void
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(60);

        $extension = strtolower($file->getClientOriginalExtension());
        $mime = (string) $file->getMimeType();
        $binary = (string) file_get_contents($file->getRealPath());
        $isPdf = $extension === 'pdf' || str_contains($mime, 'pdf');

        if ($isPdf) {
            $binary = $this->rasterizePdf($binary);
            $preferred = 'image/png';
        } else {
            $preferred = ($extension === 'png' || str_contains($mime, 'png')) ? 'image/png' : 'image/jpeg';
        }

        [$out, $storedMime, $width, $height] = $this->normalize($binary, $preferred);
        $ext = $storedMime === 'image/png' ? 'png' : 'jpg';
        $path = 'events/'.$event->id.'/modelo.'.$ext;
        $this->put($path, $out, $storedMime);

        $previous = (string) $event->certificate_template_path;
        if ($previous !== '' && $previous !== $path) {
            $this->delete($previous);
        }

        $event->forceFill([
            'certificate_template_path' => $path,
            'certificate_template_mime' => $storedMime,
            'certificate_template_width' => $width,
            'certificate_template_height' => $height,
        ])->save();
    }

    /**
     * Grava um PNG mínimo no disco local para os testes emitirem o PDF sem o arquivo fixo antigo.
     */
    public function attachLocalFixture(Event $event): void
    {
        [$binary, $mime, $width, $height] = $this->normalize($this->tinyPng(), 'image/png');
        $path = 'events/'.$event->id.'/modelo.png';
        Storage::disk('public')->put($path, $binary);
        $event->forceFill([
            'certificate_template_path' => $path,
            'certificate_template_mime' => $mime,
            'certificate_template_width' => $width,
            'certificate_template_height' => $height,
        ])->save();
    }

    public function dataUri(Event $event): ?string
    {
        $file = $this->read($event);
        if ($file === null) {
            return null;
        }

        return 'data:'.$file['mime'].';base64,'.base64_encode($file['binary']);
    }

    /**
     * @return array{binary: string, mime: string}|null
     */
    public function read(Event $event): ?array
    {
        $path = (string) $event->certificate_template_path;
        if ($path === '') {
            return null;
        }

        if ($this->objects->isConfigured()) {
            $remote = $this->readRemote($path, (string) ($event->certificate_template_mime ?: 'image/jpeg'));
            if ($remote !== null) {
                return $remote;
            }
        }

        if (Storage::disk('public')->exists($path)) {
            return [
                'binary' => (string) Storage::disk('public')->get($path),
                'mime' => (string) ($event->certificate_template_mime ?: 'image/jpeg'),
            ];
        }

        return null;
    }

    /**
     * @return array{binary: string, mime: string}|null
     */
    private function readRemote(string $path, string $fallbackMime): ?array
    {
        $response = $this->objects->fetch((string) config('services.supabase.bucket_templates'), $path);
        if (! $response || ! $response->successful() || $response->body() === '') {
            return null;
        }

        $mime = $response->header('Content-Type') ?: $fallbackMime;
        $mime = trim(explode(';', (string) $mime)[0]);

        return [
            'binary' => $response->body(),
            'mime' => $mime !== '' ? $mime : $fallbackMime,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: int, 3: int}
     */
    public function normalize(string $binary, string $preferred): array
    {
        $src = @imagecreatefromstring($binary);
        if ($src === false) {
            throw new \RuntimeException('Não foi possível ler a imagem. Envie JPG, PNG ou um PDF de uma página.');
        }

        $width = imagesx($src);
        $height = imagesy($src);
        $scale = 1.0;
        if ($width < CertificateCanvas::MIN_WIDTH || $height < CertificateCanvas::MIN_HEIGHT) {
            $scale = max(
                CertificateCanvas::MIN_WIDTH / max(1, $width),
                CertificateCanvas::MIN_HEIGHT / max(1, $height)
            );
        }

        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        if ($scale > 1.001) {
            $dst = imagecreatetruecolor($targetWidth, $targetHeight);
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $targetWidth, $targetHeight, $white);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
            imagedestroy($src);
            $src = $dst;
        }

        if ($preferred === 'image/png') {
            ob_start();
            imagepng($src, null, 6);
            $out = (string) ob_get_clean();
            $mime = 'image/png';
        } else {
            ob_start();
            imagejpeg($src, null, 93);
            $out = (string) ob_get_clean();
            $mime = 'image/jpeg';
        }
        imagedestroy($src);

        return [$out, $mime, $targetWidth, $targetHeight];
    }

    private function put(string $path, string $binary, string $mime): void
    {
        if ($this->objects->isConfigured()) {
            $bucket = (string) config('services.supabase.bucket_templates');
            $this->ensureBucket($bucket);
            $this->objects->upload($bucket, $path, $binary, $mime);
            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }

            return;
        }

        Storage::disk('public')->put($path, $binary);
    }

    private function delete(string $path): void
    {
        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }

        if ($this->objects->isConfigured()) {
            $this->objects->deleteObject((string) config('services.supabase.bucket_templates'), $path);
        }
    }

    private function ensureBucket(string $bucket): void
    {
        $base = rtrim((string) config('services.supabase.url'), '/');
        Http::withHeaders($this->objects->headers())
            ->post($base.'/storage/v1/bucket', [
                'id' => $bucket,
                'name' => $bucket,
                'public' => false,
            ]);
    }

    private function rasterizePdf(string $binary): string
    {
        $dir = storage_path('app/certificate-templates');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $id = uniqid('tpl', true);
        $pdf = $dir.DIRECTORY_SEPARATOR.$id.'.pdf';
        $png = $dir.DIRECTORY_SEPARATOR.$id.'.png';
        file_put_contents($pdf, $binary);

        try {
            $this->renderPdfPage($pdf, $png);

            if (! is_file($png) || $this->pngIsBlank($png)) {
                throw new \RuntimeException('O PDF foi recebido, mas a página saiu em branco. Exporte o modelo como JPG ou PNG, ou envie um PDF de uma página em que a arte, as logos e as assinaturas estejam visíveis.');
            }

            return (string) file_get_contents($png);
        } finally {
            @unlink($pdf);
            @unlink($png);
        }
    }

    private function renderPdfPage(string $pdf, string $png): void
    {
        $cairo = $this->popplerBinary();
        $gs = $this->ghostscriptBinary();
        if ($cairo === null && $gs === null) {
            throw new \RuntimeException('O servidor não tem o conversor de PDF. Instale o Poppler (pdftocairo) ou o Ghostscript. JPG e PNG seguem válidos.');
        }

        if ($cairo !== null) {
            $base = substr($png, 0, -4);
            $this->runProcess([
                $cairo, '-png', '-scale-to', '2480', '-f', '1', '-l', '1', '-singlefile', $pdf, $base,
            ]);
            if (is_file($png) && ! $this->pngIsBlank($png)) {
                return;
            }
            @unlink($png);
        }

        if ($gs === null) {
            return;
        }

        $this->ghostscriptPng($gs, $pdf, $png);
        if (is_file($png) && ! $this->pngIsBlank($png)) {
            return;
        }

        $flat = $png.'.flat.pdf';
        $this->runProcess([
            $gs, '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dQUIET',
            '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.4', '-dPDFSETTINGS=/prepress',
            '-sOutputFile='.$flat, $pdf,
        ]);
        if (is_file($flat)) {
            @unlink($png);
            $this->ghostscriptPng($gs, $flat, $png);
        }
        @unlink($flat);
    }

    private function ghostscriptPng(string $gs, string $pdf, string $png): void
    {
        $this->runProcess([
            $gs, '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dQUIET', '-dUseCropBox',
            '-sDEVICE=png16m', '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4',
            '-dFirstPage=1', '-dLastPage=1', '-dPDFFitPage', '-g2480x1754',
            '-sOutputFile='.$png, $pdf,
        ]);
    }

    /**
     * @param  list<string>  $command
     */
    private function runProcess(array $command, int $timeoutSeconds = 25): void
    {
        $process = @proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, null, null, ['bypass_shell' => true]);

        if (! is_resource($process)) {
            throw new \RuntimeException('Não foi possível iniciar a conversão do PDF neste servidor.');
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $started = time();
        try {
            while (true) {
                $status = proc_get_status($process);
                stream_get_contents($pipes[1]);
                stream_get_contents($pipes[2]);
                if (! $status['running']) {
                    return;
                }
                if ((time() - $started) >= $timeoutSeconds) {
                    proc_terminate($process);
                    throw new \RuntimeException('A conversão do PDF passou do tempo. Envie um PDF de uma página, mais leve.');
                }
                usleep(100000);
            }
        } finally {
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }
    }

    private function pngIsBlank(string $path): bool
    {
        if (! is_file($path)) {
            return true;
        }

        $src = @imagecreatefrompng($path);
        if ($src === false) {
            return true;
        }

        $thumb = imagecreatetruecolor(80, 56);
        $white = imagecolorallocate($thumb, 255, 255, 255);
        imagefilledrectangle($thumb, 0, 0, 79, 55, $white);
        imagecopyresampled($thumb, $src, 0, 0, 0, 0, 80, 56, imagesx($src), imagesy($src));
        $ink = 0;
        for ($y = 0; $y < 56; $y++) {
            for ($x = 0; $x < 80; $x++) {
                $rgb = imagecolorat($thumb, $x, $y);
                $red = ($rgb >> 16) & 255;
                $green = ($rgb >> 8) & 255;
                $blue = $rgb & 255;
                if ($red < 248 || $green < 248 || $blue < 248) {
                    $ink++;
                }
            }
        }
        imagedestroy($src);
        imagedestroy($thumb);

        return $ink < 8;
    }

    private function popplerBinary(): ?string
    {
        $path = (string) config('services.poppler');
        if ($path !== '' && is_file($path)) {
            return $path;
        }

        foreach ([
            'C:\\laragon\\bin\\poppler\\pdftocairo.exe',
            '/usr/bin/pdftocairo',
            '/usr/local/bin/pdftocairo',
        ] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return $this->which('pdftocairo');
    }

    private function ghostscriptBinary(): ?string
    {
        $candidates = [
            (string) config('services.ghostscript'),
            'C:\\laragon\\bin\\gs\\bin\\gswin64c.exe',
            'C:\\laragon\\bin\\gs\\bin\\gswin32c.exe',
        ];

        $localAppData = getenv('LOCALAPPDATA');
        if (is_string($localAppData) && $localAppData !== '') {
            $candidates[] = $localAppData.'\\gs\\bin\\gswin64c.exe';
            foreach (glob($localAppData.'\\gs\\*\\bin\\gswin64c.exe') ?: [] as $path) {
                $candidates[] = $path;
            }
        }

        foreach ([
            'C:\\Program Files\\gs\\gs*\\bin\\gswin64c.exe',
            'C:\\Program Files (x86)\\gs\\gs*\\bin\\gswin32c.exe',
        ] as $pattern) {
            foreach (glob($pattern) ?: [] as $path) {
                $candidates[] = $path;
            }
        }

        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }

        foreach (['gswin64c', 'gswin32c', 'gs'] as $binary) {
            $found = $this->which($binary);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private function which(string $binary): ?string
    {
        $command = stripos(PHP_OS, 'WIN') === 0
            ? 'where '.escapeshellarg($binary)
            : 'command -v '.escapeshellarg($binary);
        $output = [];
        $code = 1;
        @exec($command, $output, $code);
        if ($code !== 0 || ! isset($output[0])) {
            return null;
        }

        $path = trim($output[0]);

        return is_file($path) ? $path : null;
    }

    private function tinyPng(): string
    {
        $image = imagecreatetruecolor(20, 14);
        $white = imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 0, 0, 20, 14, $white);
        ob_start();
        imagepng($image);
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        return $binary;
    }
}
