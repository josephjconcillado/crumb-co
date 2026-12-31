<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Re-draws every upload as a new WebP, which drops hidden data and anything that is not a picture. */
class Images
{
    public function store(UploadedFile $f, string $folder, int $max = 1400): string
    {
        [$w, $h] = @getimagesize($f->getRealPath()) ?: [0, 0];
        if (! $w || $w * $h > 40_000_000) throw ValidationException::withMessages(['image' => 'Use a JPG, PNG or WebP picture under 40 megapixels.']);
        $im = @imagecreatefromstring(file_get_contents($f->getRealPath()));
        if (! $im) throw ValidationException::withMessages(['image' => 'This picture could not be read.']);
        $k = min(1, $max / max($w, $h)); $out = imagecreatetruecolor((int) ($w * $k), (int) ($h * $k));
        imagealphablending($out, false); imagesavealpha($out, true); imagecopyresampled($out, $im, 0, 0, 0, 0, (int) ($w * $k), (int) ($h * $k), $w, $h);
        $dir = public_path("uploads/$folder"); if (! is_dir($dir)) mkdir($dir, 0755, true);
        $name = Str::random(32).'.webp'; imagewebp($out, "$dir/$name", 84);
        return "/uploads/$folder/$name";
    }
}
