<?php

namespace App\Services;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CheckStoragePath
{
    /**
     * Normalisasi verdict string ke 'pass' atau 'failed'.
     *
     * @param string|bool $verdict
     * @return string 'pass'|'failed'
     */
    public static function normalizeVerdict($verdict): string
    {
        if (is_bool($verdict)) {
            return $verdict ? 'pass' : 'failed';
        }

        $v = strtolower(trim((string) $verdict));
        if (in_array($v, ['pass', 'match', 'success', 'ok', 'true', '1'], true)) {
            return 'pass';
        }

        return 'failed';
    }

    /**
     * Sanitasi extension (e.g. 'jpeg' -> 'jpg', strip leading dot).
     */
    public static function sanitizeExtension(?string $ext): string
    {
        $ext = strtolower(ltrim(trim((string) $ext), '.'));
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        if (!in_array($ext, ['jpg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }
        return $ext;
    }

    /**
     * Sanitasi session key agar aman sebagai bagian nama file/folder.
     */
    public static function sanitizeKey(?string $key): string
    {
        $cleaned = preg_replace('/[^A-Za-z0-9\-_]/', '_', trim((string) $key));
        return $cleaned !== '' ? $cleaned : 'sess';
    }

    /**
     * Format nama file reference:
     * {YYYYMMDD}-{id_reference}-{session_key}-{side}{slot_number}.{ext}
     */
    public static function referenceFilename(
        string $date,
        $refId,
        string $sessionKey,
        ?string $side = 'single',
        $slotNumber = 1,
        string $ext = 'jpg'
    ): string {
        $safeRefId = (int) $refId;
        $safeKey = self::sanitizeKey($sessionKey);
        $safeSide = in_array(strtolower((string) $side), ['front', 'back', 'single'], true)
            ? strtolower((string) $side)
            : 'single';
        $safeSlot = max(1, (int) $slotNumber);
        $safeExt = self::sanitizeExtension($ext);

        return "{$date}-{$safeRefId}-{$safeKey}-{$safeSide}{$safeSlot}.{$safeExt}";
    }

    /**
     * Relative path reference:
     * reference/{tanggal}/{id_reference}/{filename}
     */
    public static function referenceRelativePath(
        $refId,
        ?string $date = null,
        ?string $sessionKey = null,
        ?string $side = 'single',
        $slotNumber = 1,
        string $ext = 'jpg'
    ): string {
        $date = $date ? preg_replace('/[^0-9]/', '', $date) : now()->format('Ymd');
        if (strlen($date) !== 8) {
            $date = now()->format('Ymd');
        }
        $safeRefId = (int) $refId;
        $sessionKey = $sessionKey ?: 'sess-' . $safeRefId;
        $filename = self::referenceFilename($date, $safeRefId, $sessionKey, $side, $slotNumber, $ext);

        return "reference/{$date}/{$safeRefId}/{$filename}";
    }

    /**
     * Format nama file check capture:
     * {YYYYMMDD}-{reference_id}-{session_id}-slot{slot_number}.{ext}
     */
    public static function checkCaptureFilename(
        string $date,
        $refId,
        $sessionId,
        $slotNumber,
        string $ext = 'jpg'
    ): string {
        $safeRefId = $refId ? (int) $refId : 0;
        $safeSessionId = (int) $sessionId;
        $safeSlot = max(1, (int) $slotNumber);
        $safeExt = self::sanitizeExtension($ext);

        return "{$date}-{$safeRefId}-{$safeSessionId}-slot{$safeSlot}.{$safeExt}";
    }

    /**
     * Relative path pending check capture:
     * check-captures/check-pending/{tanggal}/{user-id}/{filename}
     */
    public static function checkPendingRelativePath(
        $userId,
        $refId,
        $sessionId,
        $slotNumber,
        string $ext = 'jpg',
        ?string $date = null
    ): string {
        $date = $date ? preg_replace('/[^0-9]/', '', $date) : now()->format('Ymd');
        if (strlen($date) !== 8) {
            $date = now()->format('Ymd');
        }
        $safeUserId = (int) $userId;
        $filename = self::checkCaptureFilename($date, $refId, $sessionId, $slotNumber, $ext);

        return "check-captures/check-pending/{$date}/{$safeUserId}/{$filename}";
    }

    /**
     * Relative path verdict check capture:
     * check-captures/check-{pass|failed}/{tanggal}/{user-id}/{filename}
     */
    public static function checkVerdictRelativePath(
        string $verdict,
        $userId,
        $refId,
        $sessionId,
        $slotNumber,
        string $ext = 'jpg',
        ?string $date = null
    ): string {
        $date = $date ? preg_replace('/[^0-9]/', '', $date) : now()->format('Ymd');
        if (strlen($date) !== 8) {
            $date = now()->format('Ymd');
        }
        $safeUserId = (int) $userId;
        $normVerdict = self::normalizeVerdict($verdict);
        $targetFolder = "check-{$normVerdict}";
        $filename = self::checkCaptureFilename($date, $refId, $sessionId, $slotNumber, $ext);

        return "check-captures/{$targetFolder}/{$date}/{$safeUserId}/{$filename}";
    }

    /**
     * Memindahkan 1 CheckCapture dari pending ke folder verdict (check-pass atau check-failed),
     * dan mengupdate kolom image_path serta filename_stored di database.
     *
     * @param CheckCapture $capture
     * @param string|bool $verdict
     * @param string|null $disk Nama disk filesystem (default null = ambil dari config captures_disk)
     * @return string|null Path baru, atau path lama jika tidak ada perubahan
     */
    public static function moveCaptureToVerdict(CheckCapture $capture, $verdict, ?string $disk = null): ?string
    {
        $currentPath = $capture->image_path;
        if (empty($currentPath)) {
            return null;
        }

        $diskName = $disk ?: config('filesystems.captures_disk', 'captures');
        $normVerdict = self::normalizeVerdict($verdict);
        $targetFolder = "check-{$normVerdict}";

        // Tentukan path tujuan:
        // Jika path saat ini mengandung /check-pending/, ganti dengan targetFolder
        if (strpos($currentPath, 'check-captures/check-pending/') !== false) {
            $newPath = str_replace('check-captures/check-pending/', "check-captures/{$targetFolder}/", $currentPath);
        } elseif (strpos($currentPath, 'check-captures/check-pass/') !== false && $normVerdict === 'failed') {
            $newPath = str_replace('check-captures/check-pass/', 'check-captures/check-failed/', $currentPath);
        } elseif (strpos($currentPath, 'check-captures/check-failed/') !== false && $normVerdict === 'pass') {
            $newPath = str_replace('check-captures/check-failed/', 'check-captures/check-pass/', $currentPath);
        } elseif (preg_match('#^check-captures/([^/]+)/([^/]+)/([^/]+)$#', $currentPath, $m)) {
            // Format legacy: check-captures/{user_id}/{session_id}/{filename}
            $userId = $m[1];
            $sessionId = $m[2];
            $oldFilename = $m[3];
            $ext = pathinfo($oldFilename, PATHINFO_EXTENSION) ?: 'jpg';
            $date = $capture->created_at ? $capture->created_at->format('Ymd') : now()->format('Ymd');
            $newPath = self::checkVerdictRelativePath(
                $normVerdict,
                $userId,
                $capture->reference_id,
                $sessionId,
                $capture->slot_number,
                $ext,
                $date
            );
        } else {
            // Sudah berada di folder target atau path tidak dikenali
            return $currentPath;
        }

        if ($newPath === $currentPath) {
            return $currentPath;
        }

        $storage = Storage::disk($diskName);
        if ($storage->exists($currentPath)) {
            try {
                // Pastikan target directory ada
                $targetDir = dirname($newPath);
                if (!$storage->exists($targetDir)) {
                    $storage->makeDirectory($targetDir);
                }

                $moved = $storage->move($currentPath, $newPath);
                if ($moved) {
                    $capture->update([
                        'image_path'      => $newPath,
                        'filename_stored' => basename($newPath),
                    ]);
                    Log::info("[CHECK STORAGE] Moved capture #{$capture->id} to {$newPath}");
                    return $newPath;
                } else {
                    Log::warning("[CHECK STORAGE] Failed to move capture #{$capture->id} from {$currentPath} to {$newPath}");
                }
            } catch (\Exception $e) {
                Log::error("[CHECK STORAGE] Exception moving capture #{$capture->id}", [
                    'from'  => $currentPath,
                    'to'    => $newPath,
                    'error' => $e->getMessage(),
                ]);
            }
        } else {
            // File fisik tidak ada di currentPath, tapi jika perlu update DB path
            Log::warning("[CHECK STORAGE] Physical file missing for capture #{$capture->id}: {$currentPath}");
        }

        return $currentPath;
    }

    /**
     * Memindahkan semua CheckCapture pada 1 CheckingSession ke folder verdict (check-pass atau check-failed).
     *
     * @param CheckingSession $session
     * @param string|bool $verdict
     * @param string|null $disk
     * @return array List perubahan path per capture
     */
    public static function moveSessionCapturesToVerdict(CheckingSession $session, $verdict, ?string $disk = null): array
    {
        $diskName = $disk ?: config('filesystems.captures_disk', 'captures');
        $results = [];
        $captures = $session->captures;
        if (!$captures || $captures->isEmpty()) {
            $captures = CheckCapture::where('checking_session_id', $session->id)->get();
        }

        foreach ($captures as $capture) {
            $oldPath = $capture->image_path;
            $newPath = self::moveCaptureToVerdict($capture, $verdict, $diskName);
            $results[] = [
                'capture_id' => $capture->id,
                'slot'       => $capture->slot_number,
                'old_path'   => $oldPath,
                'new_path'   => $newPath,
                'moved'      => ($oldPath !== $newPath),
            ];
        }

        return $results;
    }
}
