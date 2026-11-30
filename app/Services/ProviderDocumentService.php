<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProviderDocumentService
{
    public const MAX_FILE_SIZE_BYTES = 5 * 1024 * 1024; // 5 MB strict ceiling

    public const ALLOWED_MIME_TO_EXT = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'application/pdf' => 'pdf',
    ];

    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    /**
     * Strictly validate real MIME type, size, and binary header (anti-polyglot / anti-webshell),
     * then store under a randomized non-executable filename on the private `local` disk.
     */
    public static function store(UploadedFile $file, string $directory, string $prefix = 'doc'): string
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'فشل رفع الملف. يُرجى المحاولة مجدداً.']);
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_FILE_SIZE_BYTES) {
            throw ValidationException::withMessages(['file' => 'حجم الملف يجب أن لا يتجاوز 5 ميجابايت.']);
        }

        // Verify real server-side MIME type via finfo (NEVER trust client filename or client MIME!)
        $realMime = strtolower((string) ($file->getMimeType() ?: ''));
        if (! array_key_exists($realMime, self::ALLOWED_MIME_TO_EXT)) {
            Log::channel('security')->warning('REJECTED_DISALLOWED_UPLOAD_MIME', [
                'detected_mime' => $realMime,
                'client_ext'    => $file->getClientOriginalExtension(),
                'size'          => $size,
            ]);
            throw ValidationException::withMessages([
                'file' => 'نوع الملف غير مسموح به. يُسمح فقط بالصور (JPG, PNG, WEBP) أو ملفات PDF.',
            ]);
        }

        // Inspect leading bytes (fail-closed: reject unreadable/empty streams)
        $head = self::readHeadBytes($file, 4096);
        if ($head === '') {
            throw ValidationException::withMessages([
                'file' => 'تعذّر قراءة محتوى الملف. يُرجى رفع ملف صالح.',
            ]);
        }

        // Cross-check magic bytes directly via finfo buffer so spoofed extensions/MIME are impossible
        if (class_exists(\finfo::class)) {
            $bufferMime = strtolower((string) ((new \finfo(FILEINFO_MIME_TYPE))->buffer($head) ?: ''));
            if ($bufferMime !== '' && ! array_key_exists($bufferMime, self::ALLOWED_MIME_TO_EXT)) {
                Log::channel('security')->warning('REJECTED_DISALLOWED_UPLOAD_MAGIC_BYTES', [
                    'buffer_mime'   => $bufferMime,
                    'detected_mime' => $realMime,
                    'client_ext'    => $file->getClientOriginalExtension(),
                ]);
                throw ValidationException::withMessages([
                    'file' => 'نوع الملف الحقيقي غير مسموح به. يُسمح فقط بالصور (JPG, PNG, WEBP) أو ملفات PDF.',
                ]);
            }
            if ($bufferMime !== '') {
                $realMime = $bufferMime;
            }
        }

        if (preg_match('/<\?php|<\?=|<script\b|<svg\b|<!doctype\s+html/i', $head)) {
            Log::channel('security')->critical('BLOCKED_MALICIOUS_UPLOAD_PAYLOAD', [
                'detected_mime' => $realMime,
                'client_ext'    => $file->getClientOriginalExtension(),
            ]);
            throw ValidationException::withMessages([
                'file' => 'تم رفض الملف لاحتوائه على محتوى غير آمن.',
            ]);
        }

        if ($realMime === 'application/pdf' && ! str_contains(substr($head, 0, 1024), '%PDF-')) {
            throw ValidationException::withMessages([
                'file' => 'ملف الـ PDF غير صالح أو تالف.',
            ]);
        }

        // Derive extension strictly from verified server-side MIME map
        $safeExt  = self::ALLOWED_MIME_TO_EXT[$realMime];
        $safePref = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'doc';
        $baseName = $safePref . '_' . now()->format('Ymd_His') . '_' . Str::lower(Str::random(12));

        // Automatically resize & re-encode uploaded images to lightweight compressed WebP
        // (cuts file size ~75% AND strips EXIF metadata / trailing polyglot payloads)
        if ($realMime !== 'application/pdf') {
            $webpBytes = self::optimizeImageToWebp($file, $realMime);
            if ($webpBytes !== null) {
                $targetPath = trim($directory, '/') . '/' . $baseName . '.webp';
                Storage::disk('local')->put($targetPath, $webpBytes);
                return $targetPath;
            }
        }

        return $file->storeAs($directory, $baseName . '.' . $safeExt, 'local');
    }

    /**
     * Resize (max 1600px) and compress JPG/PNG/WEBP image uploads to WebP (quality 82).
     * Returns raw WebP bytes on success, or null if GD cannot process the stream.
     */
    private static function optimizeImageToWebp(UploadedFile $file, string $mime, int $maxDim = 1600, int $quality = 82): ?string
    {
        if (! function_exists('imagewebp')) {
            return null;
        }

        $realPath = $file->getRealPath();
        $rawBytes = ($realPath && is_readable($realPath)) ? @file_get_contents($realPath) : null;
        if (! is_string($rawBytes) || $rawBytes === '') {
            try {
                $rawBytes = $file->getContent();
            } catch (\Throwable) {
                return null;
            }
        }

        $src = @imagecreatefromstring($rawBytes);
        if (! $src) {
            return null;
        }

        $w = imagesx($src);
        $h = imagesy($src);

        if ($w > $maxDim || $h > $maxDim) {
            $ratio = min($maxDim / $w, $maxDim / $h);
            $nw    = max(1, (int) round($w * $ratio));
            $nh    = max(1, (int) round($h * $ratio));
            $dst   = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src);
            $src = $dst;
        } else {
            if (function_exists('imagepalettetotruecolor')) {
                @imagepalettetotruecolor($src);
            }
            imagealphablending($src, true);
            imagesavealpha($src, true);
        }

        ob_start();
        $ok   = @imagewebp($src, null, $quality);
        $data = ob_get_clean();
        imagedestroy($src);

        return ($ok && is_string($data) && strlen($data) > 0) ? $data : null;
    }

    /**
     * Safely read up to $maxBytes from an uploaded file across both Linux and Windows streams.
     */
    private static function readHeadBytes(UploadedFile $file, int $maxBytes = 2048): string
    {
        $realPath = $file->getRealPath();
        if ($realPath && is_readable($realPath)) {
            $handle = @fopen($realPath, 'rb');
            if ($handle !== false) {
                $chunk = fread($handle, $maxBytes);
                fclose($handle);
                if (is_string($chunk)) {
                    return $chunk;
                }
            }
        }

        try {
            return substr((string) $file->getContent(), 0, $maxBytes);
        } catch (\Throwable) {
            return '';
        }
    }

    public static function isImage(?string $path): bool
    {
        if (! $path) {
            return false;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
    }

    public static function isPdf(?string $path): bool
    {
        if (! $path) {
            return false;
        }
        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf';
    }

    public static function resolveMimeType(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $extMap = [
            'pdf'  => 'application/pdf',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
        ];

        if (isset($extMap[$ext])) {
            return $extMap[$ext];
        }

        return 'application/octet-stream';
    }

    /**
     * Stream an image or PDF inline (for browser/mobile viewing) or as a download when ?download=1.
     */
    public static function streamResponse(string $path, Request $request, ?string $friendlyBaseName = null): StreamedResponse
    {
        // Guard against directory traversal on stored path
        if (str_contains($path, '..') || ! Storage::disk('local')->exists($path)) {
            abort(404, 'الملف غير موجود.');
        }

        $mime        = self::resolveMimeType($path);
        $ext         = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'bin';
        $safeBase    = $friendlyBaseName
            ? preg_replace('/[^a-zA-Z0-9_-]/', '_', $friendlyBaseName)
            : pathinfo($path, PATHINFO_FILENAME);
        $fileName    = trim((string) $safeBase, '_') . '.' . $ext;
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        $headers = [
            'Content-Type'           => $mime,
            'Content-Disposition'    => "{$disposition}; filename=\"{$fileName}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Accept-Ranges'          => 'bytes',
            'Cache-Control'          => 'private, no-store, max-age=0',
        ];

        $size = Storage::disk('local')->size($path);
        if (is_int($size) && $size > 0) {
            $headers['Content-Length'] = (string) $size;
        }

        return Storage::disk('local')->response($path, $fileName, $headers);
    }
}
