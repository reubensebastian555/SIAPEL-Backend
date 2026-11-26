<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AktaDetail extends Model
{
    /**
     * Nama tabel detail AKTA SIAPEL.
     */
    protected $table = 'akta_detail';

    /**
     * Primary Key sekaligus Foreign Key ke applications.
     */
    protected $primaryKey = 'application_id';

    /**
     * UUID berasal dari applications.id.
     */
    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * Kolom yang dapat diisi melalui Eloquent.
     */
    protected $fillable = [
        'application_id',
        'nik_bayi',
        'nama_bayi',
        'nik_ibu',
        'nama_ibu',
        'nomor_kk',
        'doc_1_path',
        'doc_2_path',
        'doc_3_path',
        'doc_4_path',
        'doc_5_path',
        'doc_6_path',
        'doc_7_path',
        'doc_8_path',
        'doc_9_path',
        'doc_selfie_path',
    ];

    /**
     * Relasi detail AKTA ke pengajuan induk.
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
