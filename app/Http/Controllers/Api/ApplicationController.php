<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class ApplicationController extends Controller
{
    /**
     * Kategori asli layanan SIAPEL.
     */
    private const CATEGORIES = [
        'KIA' => [
            'KIA BARU',
            'KIA RUSAK',
            'KIA HILANG',
            'KIA RUBAH',
            'KIA + KK',
        ],
        'KTP' => [
            'KTP RUSAK',
            'KTP HILANG',
            'KTP RUBAH',
            'KTP PEREKAMAN',
        ],
        'KK' => [
            'KK Tunggal',
            'KK + KTP',
            'KK + KIA',
        ],
        'AKTA' => [
            'Paket Kelahiran Umum + KIA + KK',
            'Paket Kelahiran Terlambat + KIA + KK',
            'Kelahiran Terlambat Tunggal',
            'Paket Kelahiran Umum + KIA + KK + KTP',
            'Paket Kelahiran Terlambat + KIA + KK + KTP',
            'Paket Kelahiran Terlambat + KK + KTP',
            'Paket Kelahiran Terlambat + KTP',
        ],
        'DISABILITAS' => [
            'Biometric',
            'Perekaman KTP',
        ],
    ];

    /**
     * Relasi detail berdasarkan jenis layanan.
     */
    private const DETAIL_RELATIONS = [
        'KIA' => 'kiaDetail',
        'KTP' => 'ktpDetail',
        'KK' => 'kkDetail',
        'AKTA' => 'aktaDetail',
        'DISABILITAS' => 'disabilitasDetail',
    ];

    private const DETAIL_TABLES = [
        'KIA' => 'kia_detail',
        'KTP' => 'ktp_detail',
        'KK' => 'kk_detail',
        'AKTA' => 'akta_detail',
        'DISABILITAS' => 'disabilitas_detail',
    ];

    /**
     * GET: Daftar pengajuan milik pengguna.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_type' => [
                'sometimes',
                Rule::in(array_keys(self::CATEGORIES)),
            ],
            'status' => [
                'sometimes',
                Rule::in(Application::STATUSES),
            ],
            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $query = Application::query()
            ->where('user_id', $request->user()->id)
            ->with(array_values(self::DETAIL_RELATIONS))
            ->latest('created_at');

        if (isset($validated['service_type'])) {
            $query->where(
                'service_type',
                $validated['service_type']
            );
        }

        if (isset($validated['status'])) {
            $query->where(
                'status',
                $validated['status']
            );
        }

        return response()->json(
            $query->paginate($validated['per_page'] ?? 20)
        );
    }

    /**
     * POST: Membuat pengajuan baru.
     */
    public function store(Request $request): JsonResponse
    {
        [$data, $detail] = $this->validatePayload($request);

        $serviceType = $data['service_type'];

        for ($attempt = 0; $attempt < 10; $attempt++) {
            try {
                $application = DB::transaction(
                    function () use (
                        $request,
                        $data,
                        $detail,
                        $serviceType
                    ) {
                        $application = Application::create(
                            array_merge($data, [
                                'user_id' => $request->user()->id,
                                'submission_code' =>
                                    $this->generateSubmissionCode(
                                        $serviceType
                                    ),
                                'submission_date' =>
                                    now('Asia/Jakarta')->format('d-m-Y'),
                                'status' => Application::STATUS_SUBMITTED,
                                'note' => null,
                            ])
                        );

                        $this->saveDetail(
                            $application,
                            $detail
                        );

                        return $this->loadDetail($application);
                    }
                );

                return response()->json([
                    'message' => 'Pengajuan berhasil dibuat.',
                    'data' => $application,
                ], 201);

            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === 9) {
                    throw $exception;
                }
            }
        }

        abort(503, 'Kode pengajuan belum dapat dibuat.');
    }

    /**
     * GET: Detail pengajuan milik pengguna.
     */
    public function show(
        Request $request,
        string $application
    ): JsonResponse {
        $record = Application::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($application)
            ->firstOrFail();

        return response()->json([
            'data' => $this->loadDetail($record),
        ]);
    }

    /**
     * PUT/PATCH: Mengubah pengajuan milik pengguna.
     *
     * Menggunakan payload formulir lengkap.
     * Dokumen yang tersimpan dipertahankan.
     * Perubahan dokumen ditangani oleh DocumentController.
     */
    public function update(
        Request $request,
        string $application
    ): JsonResponse {
        return DB::transaction(
            function () use ($request, $application) {
                $record = Application::query()
                    ->where('user_id', $request->user()->id)
                    ->whereKey($application)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (!in_array($record->status, [
                    Application::STATUS_SUBMITTED,
                    Application::STATUS_NEED_REVISION,
                ], true)) {
                    return response()->json([
                        'message' =>
                            'Pengajuan tidak dapat diubah pada status ini.',
                    ], 409);
                }

                [$data, $detail] = $this->validatePayload(
                    $request,
                    $record->service_type
                );

                // UPDATE data formulir tidak mengubah path dokumen.
                // Upload, replace, dan delete dokumen individual
                // tetap ditangani oleh DocumentController.

                $record->fill($data);

                $record->status = Application::STATUS_SUBMITTED;

                $record->save();

                $this->saveDetail($record, $detail);

                return response()->json([
                    'message' => 'Pengajuan berhasil diperbarui.',
                    'data' => $this->loadDetail($record),
                ]);
            }
        );
    }

    /**
     * DELETE: Menghapus pengajuan milik pengguna beserta dokumennya.
     * Seluruh status dapat dihapus sesuai perilaku SIAPEL sebelumnya.
     */
    public function destroy(
        Request $request,
        string $application
    ): JsonResponse {
        $documentPaths = DB::transaction(
            function () use ($request, $application): array {
                $record = Application::query()
                    ->where('user_id', $request->user()->id)
                    ->whereKey($application)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Kumpulkan dan validasi path sebelum parent/detail dihapus.
                $paths = $this->collectDocumentPaths($record);

                // FK ON DELETE CASCADE menghapus detail layanan.
                $record->delete();

                return $paths;
            }
        );

        // Cleanup fisik setelah transaksi database berhasil.
        // Kegagalan cleanup dicatat; database yang sudah commit tidak dibatalkan.
        $disk = Storage::disk('siapel_documents');

        foreach ($documentPaths as $path) {
            try {
                if ($disk->exists($path) && !$disk->delete($path)) {
                    throw new RuntimeException(
                        'Cleanup dokumen pengajuan gagal: ' . $path
                    );
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return response()->json([
            'message' => 'Pengajuan berhasil dihapus.',
        ]);
    }

    /**
     * Validasi data induk dan detail layanan.
     */
    private function validatePayload(
        Request $request,
        ?string $existingServiceType = null
    ): array {
        $service = $request->validate([
            'service_type' => [
                'required',
                'string',
                Rule::in(
                    $existingServiceType === null
                        ? array_keys(self::CATEGORIES)
                        : [$existingServiceType]
                ),
            ],
        ]);

        $serviceType = $service['service_type'];

        $nameRule = [
            'required',
            'string',
            'max:60',
            'regex:/^\p{L}[\p{L}\s\'-]*\s+\p{L}[\p{L}\s\'-]*$/u',
        ];

        $optionalNameRule = [
            'nullable',
            'string',
            'max:60',
            'regex:/^\p{L}[\p{L}\s\'-]*\s+\p{L}[\p{L}\s\'-]*$/u',
        ];

        $nikRule = [
            'required',
            'string',
            'regex:/^[0-9]{16}$/',
        ];

        $optionalNikRule = [
            'nullable',
            'string',
            'regex:/^[0-9]{16}$/',
        ];

        $rules = [
            'service_type' => [
                'required',
                Rule::in([$serviceType]),
            ],
            'category' => [
                'required',
                'string',
                Rule::in(self::CATEGORIES[$serviceType]),
            ],
            'nik_pelapor' => $nikRule,
            'nama_pelapor' => $nameRule,
            'email' => ['required', 'email', 'max:254'],
            'whatsapp' => [
                'required',
                'string',
                'regex:/^[0-9]+$/',
                'max:20',
            ],
            'kecamatan' => [
                'required', 'string', 'max:100',
            ],
            'kelurahan' => [
                'required', 'string', 'max:100',
            ],
            'keterangan' => [
                'nullable', 'string', 'max:5000',
            ],

            // Atribut yang hanya boleh ditentukan server.
            'id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'submission_code' => ['prohibited'],
            'submission_date' => ['prohibited'],
            'status' => ['prohibited'],
            'note' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
            'detail.application_id' => ['prohibited'],
        ];

        $detailRules = match ($serviceType) {
            'KIA' => [
                'detail' => [
                    'required',
                    'array:nik_anak,nama_anak',
                ],
                'detail.nik_anak' => $nikRule,
                'detail.nama_anak' => $nameRule,
            ],

            'KK' => [
                'detail' => [
                    'sometimes',
                    'array:nik_anak,nama_anak,nomor_kk',
                ],
                'detail.nik_anak' => $optionalNikRule,
                'detail.nama_anak' => $optionalNameRule,
                'detail.nomor_kk' => $optionalNikRule,
            ],

            'AKTA' => [
                'detail' => [
                    'required',
                    'array:nik_bayi,nama_bayi,nik_ibu,nama_ibu,nomor_kk',
                ],
                'detail.nik_bayi' => $optionalNikRule,
                'detail.nama_bayi' => $nameRule,
                'detail.nik_ibu' => $nikRule,
                'detail.nama_ibu' => $nameRule,
                'detail.nomor_kk' => $nikRule,
            ],

            default => [
                'detail' => [
                    'sometimes',
                    'array',
                    'max:0',
                ],
            ],
        };

        // Path dokumen tidak boleh ditentukan oleh client.
        for ($i = 1; $i <= 10; $i++) {
            $rules["doc_{$i}_path"] = ['prohibited'];
            $rules["detail.doc_{$i}_path"] = ['prohibited'];
        }

        $rules['doc_selfie_path'] = ['prohibited'];
        $rules['detail.doc_selfie_path'] = ['prohibited'];

        $validated = $request->validate(
            array_merge($rules, $detailRules)
        );

        $data = Arr::only($validated, [
            'service_type',
            'category',
            'nik_pelapor',
            'nama_pelapor',
            'email',
            'whatsapp',
            'kecamatan',
            'kelurahan',
            'keterangan',
        ]);

        $data['keterangan'] = $data['keterangan'] ?? '';

        return [
            $data,
            $validated['detail'] ?? [],
        ];
    }

    /**
     * Membuat kode dengan format asli SIAPEL.
     */
    private function generateSubmissionCode(
        string $serviceType
    ): string {
        $prefix = $serviceType === 'DISABILITAS'
            ? 'DIS'
            : $serviceType;

        return $prefix . '-' . str_pad(
            (string) random_int(0, 999999),
            6,
            '0',
            STR_PAD_LEFT
        );
    }

    /**
     * Menyimpan detail sesuai jenis layanan.
     */
    private function saveDetail(
        Application $application,
        array $detail
    ): void {
        $table = self::DETAIL_TABLES[
            $application->service_type
        ];

        $fields = match ($application->service_type) {
            'KIA' => [
                'nik_anak',
                'nama_anak',
            ],
            'KK' => [
                'nik_anak',
                'nama_anak',
                'nomor_kk',
            ],
            'AKTA' => [
                'nik_bayi',
                'nama_bayi',
                'nik_ibu',
                'nama_ibu',
                'nomor_kk',
            ],
            default => [],
        };

        $values = [];

        foreach ($fields as $field) {
            $values[$field] = $detail[$field] ?? null;
        }

        $query = DB::table($table)
            ->where('application_id', $application->id);

        if ($query->exists()) {
            $query->update(array_merge($values, [
                'updated_at' => now(),
            ]));
        } else {
            DB::table($table)->insert(
                array_merge($values, [
                    'application_id' => $application->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
            );
        }
    }

    /**
     * Memuat detail layanan yang sesuai.
     */
    private function loadDetail(
        Application $application
    ): Application {
        return $application->load(
            self::DETAIL_RELATIONS[$application->service_type]
        );
    }

    /**
     * Pemeriksaan sementara keberadaan dokumen.
     *
     * Dipertahankan untuk kompatibilitas kode.
     * Tidak lagi digunakan sebagai penghalang UPDATE.
     */
    private function hasStoredDocuments(
        Application $application
    ): bool {
        $detail = DB::table(
            self::DETAIL_TABLES[$application->service_type]
        )
            ->where('application_id', $application->id)
            ->first();

        if ($detail === null) {
            return false;
        }

        foreach ((array) $detail as $column => $value) {
            if (
                str_starts_with($column, 'doc_')
                && str_ends_with($column, '_path')
                && $value !== null
                && $value !== ''
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mengumpulkan seluruh path dokumen milik satu pengajuan
     * sebelum penghapusan database dilakukan.
     *
     * Cleanup hanya diperbolehkan untuk file di direktori
     * milik pengguna dan pengajuan bersangkutan.
     */
    private function collectDocumentPaths(
        Application $application
    ): array {
        $detail = DB::table(
            self::DETAIL_TABLES[$application->service_type]
        )
            ->where('application_id', $application->id)
            ->lockForUpdate()
            ->first();

        if ($detail === null) {
            return [];
        }

        $prefix = $application->user_id .
            '/' . $application->id . '/';

        $paths = [];

        foreach ((array) $detail as $column => $value) {
            // Hanya proses kolom dokumen yang dikenal SIAPEL.
            if (
                preg_match(
                    '/^doc_(?:[1-9]|10|selfie)_path$/D',
                    $column
                ) !== 1
            ) {
                continue;
            }

            // Slot dokumen kosong tidak memerlukan cleanup.
            if ($value === null || $value === '') {
                continue;
            }

            $slot = $column === 'doc_selfie_path'
                ? 'docSelfie'
                : 'doc' . substr($column, 4, -5);

            // Path harus berada di direktori pengajuan ini.
            $validPrefix = is_string($value) &&
                str_starts_with($value, $prefix);

            $filename = $validPrefix
                ? substr($value, strlen($prefix))
                : '';

            // Tolak path yang mengandung subdirektori.
            $validFilename = $filename !== '' &&
                !str_contains($filename, '/') &&
                !str_contains($filename, chr(92));

            // Nama file harus sesuai dengan slot dokumen.
            $expectedStart = $slot . '_';

            $validSlot = $validFilename &&
                str_starts_with($filename, $expectedStart);

            // Validasi UUID dan ekstensi file yang dibuat server.
            $suffix = $validSlot
                ? substr($filename, strlen($expectedStart))
                : '';

            $validFormat = preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(?:jpg|jpeg|png|pdf|doc|docx)$/D',
                $suffix
            ) === 1;

            if (
                !$validPrefix ||
                !$validFilename ||
                !$validSlot ||
                !$validFormat
            ) {
                report(new RuntimeException(
                    'SIAPEL cleanup rejected document column: ' .
                    $column
                ));

                abort(
                    409,
                    'Lokasi dokumen pengajuan tidak valid.'
                );
            }

            $paths[] = $value;
        }

        return array_values(array_unique($paths));
    }
}
