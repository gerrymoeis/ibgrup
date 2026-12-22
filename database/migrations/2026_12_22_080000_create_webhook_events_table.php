<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            /*
             * ID unik dari Meta (wamid untuk pesan/status). Unique = dedup
             * bawaan: webhook bisa dikirim ulang sampai 7 hari (riset W7).
             */
            $table->string('event_id', 128)->unique();
            $table->string('jenis', 16);
            $table->string('status_kirim', 32)->nullable();
            $table->json('payload');
            $table->timestamps();

            $table->index(['jenis', 'status_kirim']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
