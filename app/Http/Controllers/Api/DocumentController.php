<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DocumentController extends Controller
{
    private const DISK = 'siapel_documents';

    private const DETAIL_TABLES = [
        'KIA' => 'kia_detail',
        'KTP' => 'ktp_detail',
        'KK' => 'kk_detail',
        'AKTA' => 'akta_detail',
        'DISABILITAS' => 'disabilitas_detail',
    ];

    private const DOCUMENT_COUNTS = [
        'KIA' => 3,
        'KTP' => 2,
        'KK' => 10,
        'AKTA' => 9,
        'DISABILITAS' => 2,
    ];

    private const ALLOWED_MIME_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /**
     * Upload atau mengganti dokumen pengajuan.
     */
    public function store(
        Request $request,
        string $application,
        string $slot
    ): JsonResponse {
        $disk = Storage::disk(self::DISK);

        $newPath = null;
        $oldPath = null;

        try {
            $result = DB::transaction(function () use (
                $request,
                $application,
                $slot,
                $disk,
                &$newPath,
                &$oldPath
            ) {
                $record = $this->findOwnedApplication(
                    $request,
                    $application
                );

                $this->ensureEditable($record);

                $column = $this->resolveSlot($record, $slot);

                $this->ensureSlotAvailable($record, $slot);

                $request->validate([
                    'file' => [
                        'required',
                        'file',
                        'max:2048',
                        'mimes:jpg,jpeg,png,pdf,doc,docx',
                        'extensions:jpg,jpeg,png,pdf,doc,docx',
                    ],
                ]);

                $file = $request->file('file');

                // Validasi minimum ukuran file berdasarkan byte.
                $fileSize = $file->getSize();

                if ($fileSize === false || $fileSize < 1) {
                    throw ValidationException::withMessages([
                        'file' => [
                            'Dokumen tidak boleh kosong.',
                        ],
                    ]);
                }

                $extension = strtolower(
                    $file->getClientOriginalExtension()
                );

                // Validasi kesesuaian MIME dan ekstensi.
                $detectedMime = $file->getMimeType();

                $expectedMime = self::ALLOWED_MIME_TYPES[
                    $extension
                ] ?? null;

                if (
                    $expectedMime === null ||
                    $detectedMime !== $expectedMime
                ) {
                    throw ValidationException::withMessages([
                        'file' => [
                            'Isi file tidak sesuai dengan ekstensi dokumen.',
                        ],
                    ]);
                }

                if ($extension === 'jpeg') {
                    $extension = 'jpg';
                }

                $table = self::DETAIL_TABLES[
                    $record->service_type
                ];

                $detail = DB::table($table)
                    ->where('application_id', $record->id)
                    ->lockForUpdate()
                    ->first();

                abort_if(
                    $detail === null,
                    404,
                    'Detail pengajuan tidak ditemukan.'
                );

                $oldPath = $detail->{$column};

                if (!empty($oldPath)) {
                    $this->ensureOwnedPath(
                        $record,
                        $oldPath
                    );
                }

                $directory = $this->documentDirectory($record);

                $filename = $slot . '_' .
                    Str::uuid()->toString() .
                    '.' . $extension;

                $newPath = $directory . '/' . $filename;

                $storedPath = $disk->putFileAs(
                    $directory,
                    $file,
                    $filename,
                    ['visibility' => 'private']
                );

                if ($storedPath !== $newPath) {
                    throw new \RuntimeException(
                        'Dokumen gagal disimpan.'
                    );
                }

                DB::table($table)
                    ->where('application_id', $record->id)
                    ->update([
                        $column => $newPath,
                        'updated_at' => now(),
                    ]);

                $record->touch();

                return [
                    'slot' => $slot,
                    'column' => $column,
                    'path' => $newPath,
                    'size' => $fileSize,
                    'mime_type' => $detectedMime,
                    'replaced' => !empty($oldPath),
                ];
            });

        } catch (Throwable $exception) {
            // Cleanup file baru jika operasi database gagal.
            if ($newPath !== null) {
                $this->deleteFileBestEffort($newPath);
            }

            throw $exception;
        }

        // Hapus file lama hanya setelah transaksi berhasil.
        if (!empty($oldPath) && $oldPath !== $newPath) {
            $this->deleteFileBestEffort($oldPath);
        }

        return response()->json([
            'message' => $result['replaced']
                ? 'Dokumen berhasil diperbarui.'
                : 'Dokumen berhasil diunggah.',
            'data' => $result,
        ], $result['replaced'] ? 200 : 201);
    }

    /**
     * Mengakses dokumen privat milik pengguna.
     */
    public function show(
        Request $request,
        string $application,
        string $slot
    ): StreamedResponse {
        return DB::transaction(function () use (
            $request,
            $application,
            $slot
        ) {
            $record = $this->findOwnedApplication(
                $request,
                $application
            );

            $column = $this->resolveSlot($record, $slot);

            $table = self::DETAIL_TABLES[
                $record->service_type
            ];

            $detail = DB::table($table)
                ->where('application_id', $record->id)
                ->first();

            abort_if(
                $detail === null,
                404,
                'Detail pengajuan tidak ditemukan.'
            );

            $path = $detail->{$column};

            abort_if(
                empty($path),
                404,
                'Dokumen tidak ditemukan.'
            );

            $this->ensureOwnedPath($record, $path);

            $disk = Storage::disk(self::DISK);

            abort_unless(
                $disk->exists($path),
                404,
                'File dokumen tidak ditemukan.'
            );

            $extension = strtolower(
                pathinfo($path, PATHINFO_EXTENSION)
            );

            $mimeType = match ($extension) {
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'pdf' => 'application/pdf',
                'doc' => 'application/msword',
                'docx' =>
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                default => 'application/octet-stream',
            };

            // Buka stream ketika pengajuan masih terkunci.
            $stream = $disk->readStream($path);

            if (!is_resource($stream)) {
                abort(404, 'File dokumen tidak dapat dibaca.');
            }

            $filename = $slot . '.' . $extension;

            return response()->streamDownload(
                function () use ($stream) {
                    try {
                        fpassthru($stream);
                    } finally {
                        fclose($stream);
                    }
                },
                $filename,
                [
                    'Content-Type' => $mimeType,
                    'Cache-Control' =>
                        'private, no-store, max-age=0',
                    'X-Content-Type-Options' => 'nosniff',
                ]
            );
        });
    }

    /**
     * Menghapus dokumen tertentu milik pengguna.
     */
    public function destroy(
        Request $request,
        string $application,
        string $slot
    ): JsonResponse {
        $oldPath = DB::transaction(function () use (
            $request,
            $application,
            $slot
        ) {
            $record = $this->findOwnedApplication(
                $request,
                $application
            );

            $this->ensureEditable($record);

            $column = $this->resolveSlot($record, $slot);

            $table = self::DETAIL_TABLES[
                $record->service_type
            ];

            $detail = DB::table($table)
                ->where('application_id', $record->id)
                ->lockForUpdate()
                ->first();

            abort_if(
                $detail === null,
                404,
                'Detail pengajuan tidak ditemukan.'
            );

            $path = $detail->{$column};

            abort_if(
                empty($path),
                404,
                'Dokumen tidak ditemukan.'
            );

            $this->ensureOwnedPath($record, $path);

            DB::table($table)
                ->where('application_id', $record->id)
                ->update([
                    $column => null,
                    'updated_at' => now(),
                ]);

            $record->touch();

            return $path;
        });

        // Cleanup file fisik setelah metadata berhasil dihapus.
        $this->deleteFileBestEffort($oldPath);

        return response()->json([
            'message' => 'Dokumen berhasil dihapus.',
        ]);
    }

    /**
     * Ownership authorization dan row locking.
     */
    private function findOwnedApplication(
        Request $request,
        string $application
    ): Application {
        return Application::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($application)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Memastikan status pengajuan mengizinkan perubahan.
     */
    private function ensureEditable(
        Application $application
    ): void {
        abort_unless(
            in_array($application->status, [
                Application::STATUS_SUBMITTED,
                Application::STATUS_NEED_REVISION,
            ], true),
            409,
            'Dokumen tidak dapat diubah pada status pengajuan ini.'
        );
    }

    /**
     * Pemetaan slot Android ke kolom MariaDB.
     */
    private function resolveSlot(
        Application $application,
        string $slot
    ): string {
        $count = self::DOCUMENT_COUNTS[
            $application->service_type
        ] ?? null;

        abort_if(
            $count === null,
            422,
            'Jenis layanan tidak valid.'
        );

        if ($slot === 'docSelfie') {
            return 'doc_selfie_path';
        }

        for ($i = 1; $i <= $count; $i++) {
            if ($slot === 'doc' . $i) {
                return 'doc_' . $i . '_path';
            }
        }

        throw ValidationException::withMessages([
            'slot' => [
                'Slot dokumen tidak valid untuk layanan ini.',
            ],
        ]);
    }

    /**
     * Pembatasan slot berdasarkan kategori terverifikasi.
     */
    private function ensureSlotAvailable(
        Application $application,
        string $slot
    ): void {
        $service = $application->service_type;
        $category = $application->category;

        if (
            $service === 'KIA' &&
            $category === 'KIA + KK'
        ) {
            throw ValidationException::withMessages([
                'slot' => [
                    'Kategori KIA + KK tidak menggunakan dokumen.',
                ],
            ]);
        }

        if (
            $service === 'KIA' &&
            in_array($category, [
                'KIA RUSAK',
                'KIA HILANG',
            ], true) &&
            $slot === 'doc3'
        ) {
            throw ValidationException::withMessages([
                'slot' => [
                    'Slot dokumen tidak digunakan pada kategori ini.',
                ],
            ]);
        }

        if (
            $service === 'KTP' &&
            $category === 'KTP PEREKAMAN' &&
            $slot === 'doc2'
        ) {
            throw ValidationException::withMessages([
                'slot' => [
                    'Slot dokumen tidak digunakan pada kategori ini.',
                ],
            ]);
        }
    }

    /**
     * Direktori dokumen ditentukan sepenuhnya oleh server.
     */
    private function documentDirectory(
        Application $application
    ): string {
        return $application->user_id .
            '/' .
            $application->id;
    }

    /**
     * Mencegah akses terhadap path di luar pengajuan.
     */
    private function ensureOwnedPath(
        Application $application,
        string $path
    ): void {
        $prefix = $this->documentDirectory($application) . '/';

        abort_unless(
            str_starts_with($path, $prefix),
            404,
            'Lokasi dokumen tidak valid.'
        );

        $filename = substr($path, strlen($prefix));

        abort_unless(
            preg_match(
                '/^doc(?:[1-9]|10|Selfie)_[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(jpg|jpeg|png|pdf|doc|docx)$/D',
                $filename
            ) === 1,
            404,
            'Lokasi dokumen tidak valid.'
        );
    }

    /**
     * Cleanup file dengan pencatatan kegagalan.
     */
    private function deleteFileBestEffort(
        string $path
    ): void {
        try {
            $disk = Storage::disk(self::DISK);

            if ($disk->exists($path)) {
                if (!$disk->delete($path)) {
                    throw new \RuntimeException(
                        'Cleanup dokumen gagal.'
                    );
                }
            }

        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
