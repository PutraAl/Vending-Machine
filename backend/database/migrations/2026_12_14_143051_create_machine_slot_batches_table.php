
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('machine_slot_batches', function (Blueprint $table) {
            $table->id();

            $table->foreignId('machine_id')
                ->constrained('machines')
                ->restrictOnDelete();

            $table->foreignId('slot_id')
                ->constrained('machine_slots')
                ->restrictOnDelete();

            $table->foreignId('product_id')
                ->constrained('products')
                ->restrictOnDelete();

            // Informasi pengisian
            $table->unsignedInteger('quantity_added');
            $table->unsignedInteger('quantity_remaining');
            $table->unsignedInteger('quantity_reserved')->default(0);

            $table->timestamp('filled_at')->nullable();

            // Disiapkan untuk fitur expiration tahap 3
            $table->unsignedInteger('shelf_life_minutes')->nullable();
            $table->timestamp('expires_at')->nullable();

            // Status transaksi restok
            $table->string('restock_status', 20)->default('COMPLETED');

            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(['machine_id', 'filled_at']);
            $table->index(['slot_id', 'filled_at']);
            $table->index('expires_at');
            $table->index('restock_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_slot_batches');
    }
};
