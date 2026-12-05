<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Accounts that already exist were never asked to confirm an email address.
     * Mark them verified once so the new confirmation prompt only reaches
     * accounts created from now on. Newly registered or changed addresses start
     * unverified.
     */
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        // Intentionally irreversible: the original unverified state is not recorded.
    }
};
