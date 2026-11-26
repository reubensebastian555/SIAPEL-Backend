<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Memperbaiki tokenable_id agar mendukung UUID SIAPEL.
     */
    public function up(): void
    {
        // Hindari perubahan tipe jika sudah ada token.
        if (DB::table('personal_access_tokens')->exists()) {
            throw new RuntimeException(
                'Migrasi dibatalkan: tabel token tidak kosong.'
            );
        }

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            // Hapus index polymorphic lama.
            $table->dropIndex(
                'personal_access_tokens_tokenable_type_tokenable_id_index'
            );
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            // Ubah BIGINT UNSIGNED menjadi CHAR(36).
            $table->uuid('tokenable_id')->change();
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            // Buat kembali index polymorphic.
            $table->index(
                ['tokenable_type', 'tokenable_id'],
                'personal_access_tokens_tokenable_type_tokenable_id_index'
            );
        });
    }

    /**
     * Rollback hanya diperbolehkan jika belum ada token.
     */
    public function down(): void
    {
        if (DB::table('personal_access_tokens')->exists()) {
            throw new RuntimeException(
                'Rollback dibatalkan: tabel token tidak kosong.'
            );
        }

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropIndex(
                'personal_access_tokens_tokenable_type_tokenable_id_index'
            );
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->unsignedBigInteger('tokenable_id')->change();
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->index(
                ['tokenable_type', 'tokenable_id'],
                'personal_access_tokens_tokenable_type_tokenable_id_index'
            );
        });
    }
};
