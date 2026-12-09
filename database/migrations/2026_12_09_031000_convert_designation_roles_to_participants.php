<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereIn('role', ['guest', 'reviewer', 'organizer'])
            ->update(['role' => 'participant']);
    }

    public function down(): void
    {
        // Convidado, avaliador e organizador deixam de ser papéis da conta.
    }
};
