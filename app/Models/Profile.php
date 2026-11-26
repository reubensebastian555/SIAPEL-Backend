<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Profile extends Model
{
    /**
     * Nama tabel database.
     */
    protected $table = 'profiles';

    /**
     * Primary Key menggunakan UUID pengguna.
     */
    protected $primaryKey = 'user_id';

    /**
     * UUID bukan auto-increment.
     */
    public $incrementing = false;

    /**
     * Tipe Primary Key.
     */
    protected $keyType = 'string';

    /**
     * Kolom yang boleh diisi.
     */
    protected $fillable = [
        'user_id',
        'full_name',
        'nik',
        'whatsapp',
        'kecamatan',
        'kelurahan',
    ];

    /**
     * Relasi profil ke pengguna Laravel.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * Casting timestamp.
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
