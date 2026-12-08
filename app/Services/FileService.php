<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\ImageManager;

class FileService
{
    public static function save(string $destination, UploadedFile $imageFile, string $temperatureFile = null)
    {
        if ($imageFile != null) {
            $path = public_path('uploads') . $destination;
            $name = $imageFile->hashName();
            $fileName = "energexs_" . $name;

            if ($imageFile->move($path, $fileName)) {
                FileService::delete($temperatureFile);
                return "$destination/$fileName";
            }

            return null;
        }
    }

    public static function compressSave(string $destination, UploadedFile $imageFile, $w, $h) 
    {
        if ($imageFile != null) {
            $fileName = "cam_pos_" . \Str::uuid()->toString() . ".webp";

            $manager = new ImageManager(new Driver());
            $image = $manager->read($imageFile);
            $image->cover($w, $h);
            $encoded = $image->toWebp(80);

            Storage::disk('public')->put("$destination/$fileName", $encoded->toString());

            return "$destination/$fileName";
        }
    }

    public static function delete(string $temperatureFile = null)
    {
        $tmp = public_path() . '/uploads' . $temperatureFile;
        if ($temperatureFile != null) {
            File::delete($tmp);
            Log::info("Delete file $tmp successfully");
        }
    }
}
