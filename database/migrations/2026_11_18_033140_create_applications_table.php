<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel induk pengajuan SIAPEL.
     */
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {

            // Primary Key menggunakan UUID.
            $table->uuid('id')->primary();

            // Relasi pengguna ke tabel users Laravel.
            $table->foreignUuid('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // Informasi pengajuan.
            $table->text('service_type');
            $table->text('category');
            $table->string('submission_code', 191)->unique();
            $table->text('submission_date');

            // Timeline status pengajuan.
            $table->string('status', 32)->default('SUBMITTED');
            $table->text('note')->nullable();

            // Data pelapor.
            $table->text('nik_pelapor');
            $table->text('nama_pelapor');
            $table->text('email');
            $table->text('whatsapp');
            $table->text('kecamatan');
            $table->text('kelurahan');
            $table->text('keterangan');

            // Timestamp pembuatan dan pembaruan.
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')
                ->useCurrent()
                ->useCurrentOnUpdate();
        });
    }

    /**
     * Menghapus tabel jika migration di-rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
