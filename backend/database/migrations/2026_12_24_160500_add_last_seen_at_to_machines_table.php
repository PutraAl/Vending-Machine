<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->timestamp('last_seen_at')->nullable()->after('status');
            $table->index('last_seen_at');
        });

        $latestTelemetries = DB::table('telemetries')
            ->select('machine_id', DB::raw('MAX(created_at) as last_seen_at'))
            ->groupBy('machine_id')
            ->get();

        foreach ($latestTelemetries as $row) {
            DB::table('machines')
                ->where('id', $row->machine_id)
                ->update(['last_seen_at' => $row->last_seen_at]);
        }

        $timeoutSeconds = max(5, (int) config('vending.machine_offline_timeout_seconds', 20));
        $cutoff = now()->subSeconds($timeoutSeconds);

        DB::table('machines')
            ->where('status', 'ONLINE')
            ->where(function ($query) use ($cutoff): void {
                $query->whereNull('last_seen_at')
                    ->orWhere('last_seen_at', '<', $cutoff);
            })
            ->update(['status' => 'OFFLINE']);
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropIndex(['last_seen_at']);
            $table->dropColumn('last_seen_at');
        });
    }
};
