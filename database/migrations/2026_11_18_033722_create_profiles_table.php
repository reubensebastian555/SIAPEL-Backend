<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel profil pengguna SIAPEL.
     */
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {

            // UUID pengguna sebagai Primary Key.
            // Satu pengguna hanya memiliki satu profil.
            $table->uuid('user_id')->primary();

            // Identitas profil pengguna.
            $table->text('full_name');
            $table->text('nik')->nullable();
            $table->text('whatsapp')->nullable();
            $table->text('kecamatan')->nullable();
            $table->text('kelurahan')->nullable();

            // Timestamp profil (nullable sesuai PostgreSQL lama).
            $table->timestamps();

            // Foreign Key ke tabel users Laravel.
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    /**
     * Menghapus tabel profiles jika rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
