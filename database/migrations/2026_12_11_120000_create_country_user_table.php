<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Companies each staff member may view. users.country_id stays the staff's main company;
     * this table can add more (e.g. a staff who sees both MYR companies).
     */
    public function up(): void
    {
        Schema::create('country_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('country_id')->constrained('countries')->cascadeOnDelete();
            $table->unique(['user_id', 'country_id']);
        });

        // Everyone keeps exactly what they can see today: their own company
        $rows = DB::table('users')->whereNotNull('country_id')->get(['id', 'country_id'])
            ->map(fn ($u) => ['user_id' => $u->id, 'country_id' => $u->country_id])
            ->all();
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('country_user')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('country_user');
    }
};
