<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel token autentikasi Sanctum SIAPEL.
     * Mendukung UUID pada model User Laravel.
     */
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();

            // UUID polymorphic relation untuk users.id.
            $table->uuidMorphs('tokenable');

            // Informasi token autentikasi.
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();

            // Waktu penggunaan dan kedaluwarsa token.
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();

            // Timestamp Laravel.
            $table->timestamps();
        });
    }

    /**
     * Menghapus tabel token saat rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
