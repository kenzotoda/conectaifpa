<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('certificate_template_path')->nullable();
            $table->string('certificate_template_mime', 64)->nullable();
            $table->unsignedInteger('certificate_template_width')->nullable();
            $table->unsignedInteger('certificate_template_height')->nullable();
            $table->json('certificate_texts')->nullable();
            $table->json('certificate_layout')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn([
                'certificate_template_path',
                'certificate_template_mime',
                'certificate_template_width',
                'certificate_template_height',
                'certificate_texts',
                'certificate_layout',
            ]);
        });
    }
};
