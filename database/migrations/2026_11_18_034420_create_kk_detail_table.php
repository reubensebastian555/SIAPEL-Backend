<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel detail layanan KK SIAPEL.
     */
    public function up(): void
    {
        Schema::create('kk_detail', function (Blueprint $table) {

            // Primary Key sekaligus Foreign Key ke applications.
            $table->uuid('application_id')->primary();

            // Data anak dan Kartu Keluarga.
            $table->text('nik_anak')->nullable();
            $table->text('nama_anak')->nullable();
            $table->text('nomor_kk')->nullable();

            // Lokasi dokumen layanan KK.
            $table->text('doc_1_path')->nullable();
            $table->text('doc_2_path')->nullable();
            $table->text('doc_3_path')->nullable();
            $table->text('doc_4_path')->nullable();
            $table->text('doc_5_path')->nullable();
            $table->text('doc_6_path')->nullable();
            $table->text('doc_7_path')->nullable();
            $table->text('doc_8_path')->nullable();
            $table->text('doc_9_path')->nullable();
            $table->text('doc_10_path')->nullable();
            $table->text('doc_selfie_path')->nullable();

            // Timestamp pembuatan dan pembaruan.
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            // Foreign Key ke tabel induk pengajuan.
            $table->foreign('application_id')
                ->references('id')
                ->on('applications')
                ->cascadeOnDelete();
        });
    }

    /**
     * Menghapus tabel jika migration di-rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('kk_detail');
    }
};
