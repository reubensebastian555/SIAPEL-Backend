<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    /**
     * Kolom yang dapat diisi.
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * Atribut yang tidak boleh tampil dalam response.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Relasi satu pengguna dengan satu profil.
     */
    public function profile(): HasOne
    {
        return $this->hasOne(
            Profile::class,
            'user_id',
            'id'
        );
    }

    /**
     * Relasi satu pengguna dengan banyak pengajuan.
     */
    public function applications(): HasMany
    {
        return $this->hasMany(
            Application::class,
            'user_id',
            'id'
        );
    }

    /**
     * Attribute casting Laravel.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
