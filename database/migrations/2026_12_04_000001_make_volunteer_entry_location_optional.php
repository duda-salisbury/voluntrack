<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hours can be logged without choosing a location. Existing entries keep
     * their locations; the foreign key is preserved.
     */
    public function up(): void
    {
        Schema::table('volunteer_entries', function (Blueprint $table) {
            $table->foreignId('location_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('volunteer_entries', function (Blueprint $table) {
            $table->foreignId('location_id')->nullable(false)->change();
        });
    }
};
