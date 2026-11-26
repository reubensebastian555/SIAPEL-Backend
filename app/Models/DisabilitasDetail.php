<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisabilitasDetail extends Model
{
    /**
     * Nama tabel detail layanan DISABILITAS.
     */
    protected $table = 'disabilitas_detail';

    /**
     * Primary Key sekaligus Foreign Key ke applications.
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
     * Relasi detail DISABILITAS ke pengajuan induk.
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
