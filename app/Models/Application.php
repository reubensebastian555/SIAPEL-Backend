<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Application extends Model
{
    use HasUuids;

    /**
     * Nama tabel database.
     */
    protected $table = 'applications';

    /**
     * Kolom yang dapat diisi melalui mass assignment.
     */
    protected $fillable = [
        'user_id',
        'service_type',
        'category',
        'submission_code',
        'submission_date',
        'status',
        'note',
        'nik_pelapor',
        'nama_pelapor',
        'email',
        'whatsapp',
        'kecamatan',
        'kelurahan',
        'keterangan',
    ];

    /**
     * Konstanta status pengajuan SIAPEL.
     */
    public const STATUS_SUBMITTED = 'SUBMITTED';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_NEED_REVISION = 'NEED_REVISION';

    /**
     * Daftar status yang diizinkan.
     */
    public const STATUSES = [
        self::STATUS_SUBMITTED,
        self::STATUS_PROCESSING,
        self::STATUS_COMPLETED,
        self::STATUS_NEED_REVISION,
    ];

    /**
     * Relasi pengajuan dengan pengguna.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'user_id',
            'id'
        );
    }

    /**
     * Relasi pengajuan dengan detail layanan KIA.
     */
    public function kiaDetail(): HasOne
    {
        return $this->hasOne(
            KiaDetail::class,
            'application_id',
            'id'
        );
    }

    /**
     * Relasi pengajuan dengan detail layanan KTP.
     */
    public function ktpDetail(): HasOne
    {
        return $this->hasOne(
            KtpDetail::class,
            'application_id',
            'id'
        );
    }

    /**
     * Relasi pengajuan dengan detail layanan KK.
     */
    public function kkDetail(): HasOne
    {
        return $this->hasOne(
            KkDetail::class,
            'application_id',
            'id'
        );
    }

    /**
     * Relasi pengajuan dengan detail layanan AKTA.
     */
    public function aktaDetail(): HasOne
    {
        return $this->hasOne(
            AktaDetail::class,
            'application_id',
            'id'
        );
    }

    /**
     * Relasi pengajuan dengan detail layanan DISABILITAS.
     */
    public function disabilitasDetail(): HasOne
    {
        return $this->hasOne(
            DisabilitasDetail::class,
            'application_id',
            'id'
        );
    }

    /**
     * Casting atribut.
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
