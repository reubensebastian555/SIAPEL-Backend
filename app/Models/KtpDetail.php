<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KtpDetail extends Model
{
    /**
     * Nama tabel detail KTP SIAPEL.
     */
    protected $table = 'ktp_detail';

    /**
     * Primary Key sekaligus Foreign Key.
     */
    protected $primaryKey = 'application_id';

    /**
     * UUID berasal dari applications.id.
     * Tidak menggunakan auto-increment.
     */
    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * Kolom yang dapat diisi melalui Eloquent.
     */
    protected $fillable = [
        'application_id',
        'doc_1_path',
        'doc_2_path',
        'doc_selfie_path',
    ];

    /**
     * Relasi detail KTP ke pengajuan induk.
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(
            Application::class,
            'application_id',
            'id'
        );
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
