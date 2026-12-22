<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hapus username dari users (arahan user 22 Des 2026): login kini HANYA
 * nomor HP + password. Backup dump DB sudah diambil sebelum migrasi ini
 * (golden rules §6.4 - arsip sebelum menghapus).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Index unique harus dihapus duluan - SQLite/MySQL menolak
            // DROP COLUMN selama index masih merujuk kolomnya.
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'username_changed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 64)->unique()->after('nama');
            $table->timestamp('username_changed_at')->nullable()->after('phone');
        });
    }
};
