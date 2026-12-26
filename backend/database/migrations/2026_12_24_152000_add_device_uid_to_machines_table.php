<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->string('device_uid', 64)->nullable()->after('machine_code');
        });

        DB::table('machines')
            ->whereNull('device_uid')
            ->orderBy('id')
            ->chunkById(100, function ($machines): void {
                foreach ($machines as $machine) {
                    DB::table('machines')
                        ->where('id', $machine->id)
                        ->update([
                            'device_uid' => 'DEV-' . strtoupper((string) Str::ulid()),
                        ]);
                }
            });

        Schema::table('machines', function (Blueprint $table) {
            $table->string('device_uid', 64)->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropUnique(['device_uid']);
            $table->dropColumn('device_uid');
        });
    }
};
