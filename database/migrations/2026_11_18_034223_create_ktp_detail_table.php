<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel detail layanan KTP SIAPEL.
     */
    public function up(): void
    {
        Schema::create('ktp_detail', function (Blueprint $table) {

            // Primary Key sekaligus Foreign Key ke applications.
            $table->uuid('application_id')->primary();

            // Lokasi dokumen layanan KTP.
            $table->text('doc_1_path')->nullable();
            $table->text('doc_2_path')->nullable();
            $table->text('doc_selfie_path')->nullable();

            // Timestamp pembuatan dan pembaruan.
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            // Relasi ke tabel induk pengajuan.
            $table->foreign('application_id')
                ->references('id')
                ->on('applications')
                ->cascadeOnDelete();
        });
    }

    /**
     * Menghapus tabel ketika rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('ktp_detail');
    }
};
