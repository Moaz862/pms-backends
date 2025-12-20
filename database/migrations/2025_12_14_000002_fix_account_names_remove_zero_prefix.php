<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Remove "0" prefix from account names
        DB::table('chart_of_accounts')
            ->where('account_name', 'like', '0%')
            ->get()
            ->each(function ($account) {
                $newName = ltrim($account->account_name, '0');
                DB::table('chart_of_accounts')
                    ->where('id', $account->id)
                    ->update(['account_name' => $newName]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Cannot reliably reverse this migration
    }
};
