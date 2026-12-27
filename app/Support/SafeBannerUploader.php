<?php

namespace App\Support;

use App\Enums\AdPlacement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class SafeBannerUploader
{
    public const MAX_BYTES = 2_097_152; // 2 MB

    public const MAX_DIMENSION = 4096;

    public const MAX_PIXELS = 25_000_000;

    private const ALLOWED_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    private const EXTENSION_TO_MIME = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    private const MALICIOUS_PAYLOAD_PATTERNS = [
        '/<\s*\?\s*php\b/i',
        '/<\s*\?=/i',
        '/<\s*script\b/i',
        '/<\s*svg\b/i',
        '/<\s*iframe\b/i',
        '/javascript\s*:/i',
        '/on(error|load|click|mouseover)\s*=/i',
        '/\b(eval|system|exec|shell_exec|passthru|proc_open|popen)\s*\(/i',
    ];

    /**
     * Validate, sanitize (chunk-aware metadata/EOF scan + GD re-encode), and store a raster image.
     *
     * @return array{filename: string, path: string}
     */
    public function store(UploadedFile $file, string $disk, string $directory, string $prefix = 'ad', ?AdPlacement $placement = null): array
    {
        if (! $file->isValid()) {
            throw new InvalidArgumentException('Berkas banner gagal diunggah atau rusak.');
        }

        $realPath = $file->getRealPath();

        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            throw new InvalidArgumentException('Berkas banner tidak dapat dibaca.');
        }

        $rawBytes = file_get_contents($realPath);

        if (! is_string($rawBytes) || $rawBytes === '') {
            throw new InvalidArgumentException('Berkas banner kosong.');
        }

        if (strlen($rawBytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Ukuran banner maksimal 2 MB.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) ($finfo->buffer($rawBytes) ?: '');
        $extension = self::ALLOWED_EXTENSIONS[$detectedMime] ?? null;

        if ($extension === null) {
            throw new InvalidArgumentException('Format banner tidak didukung. Gunakan PNG, JPG, JPEG, atau WEBP.');
        }

        if (! $this->matchesMagicBytes($rawBytes, $detectedMime)) {
            throw new InvalidArgumentException('Header berkas banner tidak valid atau terindikasi dipalsukan.');
        }

        $this->rejectMaliciousPayload($rawBytes, $detectedMime);

        $dimensions = @getimagesizefromstring($rawBytes);

        if ($dimensions === false || $dimensions[0] <= 0 || $dimensions[1] <= 0) {
            throw new InvalidArgumentException('Berkas yang diunggah bukan gambar raster yang valid.');
        }

        if (($dimensions['mime'] ?? '') !== $detectedMime) {
            throw new InvalidArgumentException('Metadata tipe gambar tidak konsisten dengan isi berkas.');
        }

        if ($dimensions[0] > self::MAX_DIMENSION || $dimensions[1] > self::MAX_DIMENSION) {
            throw new InvalidArgumentException('Dimensi banner terlalu besar (maksimal '.self::MAX_DIMENSION.' × '.self::MAX_DIMENSION.' piksel).');
        }

        if (($dimensions[0] * $dimensions[1]) > self::MAX_PIXELS) {
            throw new InvalidArgumentException('Resolusi banner terlalu besar (maksimal 25 megapiksel).');
        }

        if ($placement !== null) {
            $dimensionError = $placement->validateBannerDimensions((int) $dimensions[0], (int) $dimensions[1]);

            if ($dimensionError !== null) {
                throw new InvalidArgumentException($dimensionError);
            }
        }

        $cleanBytes = $this->reencodeCleanImage($rawBytes, $detectedMime);

        $filename = $prefix.'-'.Str::uuid().'.'.$extension;
        $storedPath = trim($directory, '/').'/'.$filename;

        if (! Storage::disk($disk)->put($storedPath, $cleanBytes)) {
            throw new InvalidArgumentException('Gagal menyimpan berkas banner iklan.');
        }

        return [
            'filename' => $filename,
            'path' => $storedPath,
        ];
    }

    /**
     * Safely resolve a validated private raster image within its expected directory.
     *
     * @return array{path: string, mime: string, last_modified: int, etag: string}|null
     */
    public function resolve(string $diskName, string $directory, string $filename, string $pattern): ?array
    {
        if (preg_match($pattern, $filename) !== 1) {
            return null;
        }

        $normalizedDir = trim($directory, '/');
        $relativePath = $normalizedDir.'/'.$filename;
        $disk = Storage::disk($diskName);

        if (! $disk->exists($relativePath)) {
            return null;
        }

        $baseDir = realpath($disk->path($normalizedDir));
        $fullPath = realpath($disk->path($relativePath));

        if ($baseDir === false || $fullPath === false || ! str_starts_with($fullPath, $baseDir.DIRECTORY_SEPARATOR)) {
            return null;
        }

        $extension = Str::lower(pathinfo($filename, PATHINFO_EXTENSION));
        $mime = self::EXTENSION_TO_MIME[$extension] ?? null;

        if ($mime === null) {
            return null;
        }

        $lastModified = (int) $disk->lastModified($relativePath);

        return [
            'path' => $fullPath,
            'mime' => $mime,
            'last_modified' => $lastModified,
            'etag' => sha1($relativePath.'|'.$lastModified),
        ];
    }

    private function matchesMagicBytes(string $bytes, string $mime): bool
    {
        return match ($mime) {
            'image/png' => str_starts_with($bytes, "\x89PNG\r\n\x1a\n"),
            'image/jpeg' => str_starts_with($bytes, "\xFF\xD8\xFF"),
            'image/webp' => strlen($bytes) >= 12
                && substr($bytes, 0, 4) === 'RIFF'
                && substr($bytes, 8, 4) === 'WEBP',
            default => false,
        };
    }

    private function rejectMaliciousPayload(string $bytes, string $mime): void
    {
        $targets = match ($mime) {
            'image/png' => $this->extractPngMetadataTargets($bytes),
            'image/jpeg' => $this->extractJpegMetadataTargets($bytes),
            'image/webp' => $this->extractWebpMetadataTargets($bytes),
            default => [],
        };

        foreach ($targets as $section => $payload) {
            if ($payload === '') {
                continue;
            }

            if ($section === 'trailing_eof' && (
                stripos($payload, '<?=') !== false
                || stripos($payload, '<?php') !== false
                || stripos($payload, '<script') !== false
                || stripos($payload, '<svg') !== false
            )) {
                Log::warning('Banner upload rejected due to malicious trailing payload.', [
                    'mime' => $mime,
                    'section' => $section,
                ]);

                throw new InvalidArgumentException('Berkas banner ditolak karena mengandung pola skrip atau konten berbahaya.');
            }

            foreach (self::MALICIOUS_PAYLOAD_PATTERNS as $pattern) {
                if (preg_match($pattern, $payload) === 1) {
                    Log::warning('Banner upload rejected due to suspicious metadata payload.', [
                        'mime' => $mime,
                        'section' => $section,
                        'pattern' => $pattern,
                    ]);

                    throw new InvalidArgumentException('Berkas banner ditolak karena mengandung pola skrip atau konten berbahaya.');
                }
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function extractPngMetadataTargets(string $bytes): array
    {
        $targets = [];
        $length = strlen($bytes);
        $offset = 8;
        $chunkIndex = 0;

        while ($offset + 8 <= $length) {
            $unpacked = unpack('Nlen', substr($bytes, $offset, 4));
            $chunkLen = (int) ($unpacked['len'] ?? -1);
            $chunkType = substr($bytes, $offset + 4, 4);
            $dataStart = $offset + 8;

            if ($chunkLen < 0 || $dataStart + $chunkLen + 4 > $length) {
                break;
            }

            $data = substr($bytes, $dataStart, $chunkLen);
            $offset = $dataStart + $chunkLen + 4;

            if ($chunkType === 'IEND') {
                if ($offset < $length) {
                    $targets['trailing_eof'] = substr($bytes, $offset);
                }

                break;
            }

            if (in_array($chunkType, ['IDAT', 'IHDR', 'PLTE', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'pHYs', 'sBIT', 'bKGD', 'hIST', 'tIME'], true)) {
                continue;
            }

            if ($chunkType === 'zTXt') {
                $nullPos = strpos($data, "\x00");
                if ($nullPos !== false && $nullPos + 2 < strlen($data)) {
                    $inflated = @gzuncompress(substr($data, $nullPos + 2), 262_144);
                    if (is_string($inflated)) {
                        $data = substr($data, 0, $nullPos)."\n".$inflated;
                    }
                }
            }

            $targets["png_{$chunkType}_{$chunkIndex}"] = $data;
            $chunkIndex++;
        }

        return $targets;
    }

    /**
     * @return array<string, string>
     */
    private function extractJpegMetadataTargets(string $bytes): array
    {
        $targets = [];
        $length = strlen($bytes);
        $offset = 2;
        $segIndex = 0;

        while ($offset + 1 < $length) {
            if (ord($bytes[$offset]) !== 0xFF) {
                break;
            }

            while ($offset < $length && ord($bytes[$offset]) === 0xFF) {
                $offset++;
            }

            if ($offset >= $length) {
                break;
            }

            $marker = ord($bytes[$offset]);
            $offset++;

            if ($marker === 0xDA || $marker === 0xD9) {
                break;
            }

            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) {
                continue;
            }

            if ($offset + 2 > $length) {
                break;
            }

            $unpacked = unpack('nlen', substr($bytes, $offset, 2));
            $segLen = (int) ($unpacked['len'] ?? 0);

            if ($segLen < 2 || $offset + $segLen > $length) {
                break;
            }

            $payload = substr($bytes, $offset + 2, $segLen - 2);
            $offset += $segLen;

            if ($marker === 0xFE || ($marker >= 0xE0 && $marker <= 0xEF)) {
                $targets[sprintf('jpeg_0x%02X_%d', $marker, $segIndex)] = $payload;
                $segIndex++;
            }
        }

        $eoiPos = strrpos($bytes, "\xFF\xD9");
        if ($eoiPos !== false && $eoiPos + 2 < $length) {
            $targets['trailing_eof'] = substr($bytes, $eoiPos + 2);
        }

        return $targets;
    }

    /**
     * @return array<string, string>
     */
    private function extractWebpMetadataTargets(string $bytes): array
    {
        $targets = [];
        $length = strlen($bytes);

        if ($length < 12) {
            return $targets;
        }

        $unpackedRiff = unpack('Vsize', substr($bytes, 4, 4));
        $declaredEnd = 8 + (int) ($unpackedRiff['size'] ?? 0);
        $offset = 12;
        $chunkIndex = 0;

        while ($offset + 8 <= min($length, $declaredEnd)) {
            $chunkType = substr($bytes, $offset, 4);
            $unpackedLen = unpack('Vlen', substr($bytes, $offset + 4, 4));
            $chunkLen = (int) ($unpackedLen['len'] ?? -1);
            $dataStart = $offset + 8;

            if ($chunkLen < 0 || $dataStart + $chunkLen > $length) {
                break;
            }

            if (! in_array($chunkType, ['VP8 ', 'VP8L', 'VP8X', 'ALPH', 'ICCP', 'ANIM', 'ANMF'], true)) {
                $targets["webp_{$chunkType}_{$chunkIndex}"] = substr($bytes, $dataStart, $chunkLen);
                $chunkIndex++;
            }

            $offset = $dataStart + $chunkLen + ($chunkLen % 2);
        }

        if ($declaredEnd > 12 && $declaredEnd < $length) {
            $targets['trailing_eof'] = substr($bytes, $declaredEnd);
        }

        return $targets;
    }

    private function reencodeCleanImage(string $rawBytes, string $mime): string
    {
        $image = @imagecreatefromstring($rawBytes);

        if ($image === false) {
            throw new InvalidArgumentException('Berkas banner rusak atau tidak dapat diproses ulang dengan aman.');
        }

        ob_start();

        try {
            $encoded = match ($mime) {
                'image/png' => (static function ($gd): bool {
                    imagealphablending($gd, false);
                    imagesavealpha($gd, true);

                    return imagepng($gd, null, 6);
                })($image),
                'image/webp' => (static function ($gd): bool {
                    imagealphablending($gd, false);
                    imagesavealpha($gd, true);

                    return imagewebp($gd, null, 85);
                })($image),
                'image/jpeg' => imagejpeg($image, null, 88),
                default => false,
            };

            $output = ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            imagedestroy($image);

            throw $exception;
        }

        imagedestroy($image);

        if (! $encoded || ! is_string($output) || $output === '') {
            throw new InvalidArgumentException('Gagal memproses ulang berkas banner dengan aman.');
        }

        return $output;
    }
}
