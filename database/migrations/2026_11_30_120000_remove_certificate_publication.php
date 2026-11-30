<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('certificados')->where('tipo', 'publicacao')->delete();

        foreach (DB::table('events')->whereNotNull('certificate_texts')->get(['id', 'certificate_texts']) as $event) {
            $texts = json_decode((string) $event->certificate_texts, true);
            if (! is_array($texts) || ! array_key_exists('publicacao', $texts)) {
                continue;
            }

            unset($texts['publicacao']);
            DB::table('events')->where('id', $event->id)->update([
                'certificate_texts' => json_encode($texts, JSON_UNESCAPED_UNICODE),
            ]);
        }

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('certificate_publication_hours');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->decimal('certificate_publication_hours', 8, 2)->nullable();
        });
    }
};
