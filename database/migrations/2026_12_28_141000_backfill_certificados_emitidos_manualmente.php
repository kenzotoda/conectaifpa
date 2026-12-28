<?php

use App\Services\CertificateManualBackfill;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(CertificateManualBackfill::class)->run();
    }

    public function down(): void
    {
        // A origem recuperada permanece no certificado.
    }
};
