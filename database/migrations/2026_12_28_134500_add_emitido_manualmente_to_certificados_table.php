<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificados', function (Blueprint $table) {
            $table->boolean('emitido_manualmente')->default(false)->after('data_emissao');
        });

        // Convidado manual fica ligado à conta, sem cadastro na lista de convidados.
        DB::table('certificados')
            ->where('tipo', 'convidado')
            ->whereNotNull('user_id')
            ->whereNull('event_guest_id')
            ->update(['emitido_manualmente' => true]);
    }

    public function down(): void
    {
        Schema::table('certificados', function (Blueprint $table) {
            $table->dropColumn('emitido_manualmente');
        });
    }
};
