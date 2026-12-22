<?php

namespace App\Services;

use App\Models\Manual;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class ManualCoverStorage
{
    public function store(int $manualId, UploadedFile $upload): string
    {
        $bytes = file_get_contents($upload->getRealPath());
        $size = $bytes === false ? false : @getimagesizefromstring($bytes);
        if (! $size || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
            || $size[0] > 3000 || $size[1] > 3000) {
            throw ValidationException::withMessages(['cover' => 'La imagen debe ser JPG o PNG de hasta 3000 × 3000 píxeles.']);
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            throw ValidationException::withMessages(['cover' => 'No se pudo decodificar la imagen.']);
        }
        if ($size[2] === IMAGETYPE_JPEG) {
            $image = $this->orient($image, $this->jpegOrientation($bytes));
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, 360 / $width, 480 / $height);
        $out = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagealphablending($out, true);
        imagecopyresampled($out, $image, 0, 0, 0, 0, imagesx($out), imagesy($out), $width, $height);
        ob_start();
        try {
            if (! imagejpeg($out, null, 80)) {
                throw new RuntimeException('No se pudo codificar la portada.');
            }
            $jpeg = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $key = 'manual-covers/'.$manualId.'/'.Str::uuid().'.jpg';
        $disk = Storage::disk('local');
        try {
            if (! $disk->put($key, $jpeg)) {
                throw new RuntimeException('No se pudo guardar la portada.');
            }
        } catch (\Throwable $error) {
            $this->delete($manualId, $key);
            throw $error;
        }

        return $key;
    }

    private function managed(int $manualId, ?string $key): bool
    {
        return $key !== null && preg_match('~^manual-covers/'.preg_quote((string) $manualId, '~')
            .'/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.jpg$~D', $key) === 1;
    }

    public function resolve(int $manualId, ?string $key): ?string
    {
        if (! $this->managed($manualId, $key)) {
            return null;
        }
        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $path = realpath($disk->path($key));
        if (! $root || ! $path || ! is_file($path)) {
            return null;
        }
        $prefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        return str_starts_with($path, $prefix) ? $path : null;
    }

    public function delete(int $manualId, ?string $key): void
    {
        if (! $this->managed($manualId, $key)) {
            return;
        }
        try {
            if (! Storage::disk('local')->delete($key)) {
                Log::warning('No se pudo eliminar una portada anterior.', ['manual_id' => $manualId]);
            }
        } catch (\Throwable $error) {
            Log::warning('No se pudo eliminar una portada anterior.', ['manual_id' => $manualId, 'exception' => $error]);
        }
    }

    public function prepareReport(array $report, bool $pdf = false): array
    {
        foreach ($report['groups'] as &$group) {
            foreach ($group['rows'] as &$row) {
                foreach ($row['cells'] as &$cell) {
                    foreach ($cell as &$manual) {
                        $path = $manual['statusKey'] === 'published'
                            ? $this->resolve($manual['id'], $manual['coverPath'] ?? null) : null;
                        unset($manual['coverPath']);
                        if ($pdf) {
                            $manual['coverFile'] = $path;
                        } else {
                            $manual['coverUrl'] = $path ? route('manuals.cover.show', $manual['id'], false) : null;
                        }
                    }
                    unset($manual);
                }
                unset($cell);
            }
            unset($row);
        }
        unset($group);

        return $report;
    }

    // Read the EXIF orientation directly so the optional PHP exif extension is unnecessary.
    private function jpegOrientation(string $bytes): int
    {
        $length = strlen($bytes);
        for ($offset = 2; $offset + 4 <= $length;) {
            if (ord($bytes[$offset]) !== 0xff) {
                break;
            }
            $marker = ord($bytes[$offset + 1]);
            if ($marker === 0xda || $marker === 0xd9) {
                break;
            }
            $segment = unpack('n', substr($bytes, $offset + 2, 2))[1];
            if ($segment < 2 || $offset + 2 + $segment > $length) {
                break;
            }
            if ($marker === 0xe1 && substr($bytes, $offset + 4, 6) === "Exif\0\0") {
                $tiff = substr($bytes, $offset + 10, $segment - 8);
                if (strlen($tiff) < 8) {
                    return 1;
                }
                $little = substr($tiff, 0, 2) === 'II';
                if (! $little && substr($tiff, 0, 2) !== 'MM') {
                    return 1;
                }
                $short = $little ? 'v' : 'n';
                $long = $little ? 'V' : 'N';
                $ifd = unpack($long, substr($tiff, 4, 4))[1];
                if ($ifd + 2 > strlen($tiff)) {
                    return 1;
                }
                $count = unpack($short, substr($tiff, $ifd, 2))[1];
                for ($i = 0; $i < $count; $i++) {
                    $entry = $ifd + 2 + 12 * $i;
                    if ($entry + 12 > strlen($tiff)) {
                        break;
                    }
                    if (unpack($short, substr($tiff, $entry, 2))[1] === 0x0112
                        && unpack($short, substr($tiff, $entry + 2, 2))[1] === 3
                        && unpack($long, substr($tiff, $entry + 4, 4))[1] === 1) {
                        return unpack($short, substr($tiff, $entry + 8, 2))[1];
                    }
                }
            }
            $offset += 2 + $segment;
        }

        return 1;
    }

    private function orient(\GdImage $image, int $orientation): \GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }
        $angle = match ($orientation) {
            3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0,
        };

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }
}
