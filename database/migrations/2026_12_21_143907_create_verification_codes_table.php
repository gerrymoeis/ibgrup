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
        Schema::create('verification_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kanal', 16);
            /*
             * tujuan (nomor HP) memakai cast `encrypted` di model.
             * Karena terenkripsi, kolom ini TIDAK boleh dipakai WHERE/CARI.
             * Pencarian rate limit cukup lewat user_id: pada Fase 1 satu
             * nomor hanya boleh dimiliki satu akun (users.phone unique).
             */
            $table->string('tujuan', 64);
            $table->string('kode_hash');
            $table->timestamp('kedaluwarsa_pada');
            $table->timestamp('dipakai_pada')->nullable();
            $table->unsignedInteger('percobaan')->default(0);
            $table->string('kanal_pengiriman', 16)->nullable();
            $table->string('status_kirim', 32)->nullable();
            $table->string('gagal_alasan', 255)->nullable();
            $table->timestamp('dikirim_pada')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'kanal', 'dipakai_pada']);
            $table->index('kedaluwarsa_pada');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('verification_codes');
    }
};
