<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Services\FileService;
use Illuminate\Http\Request;

class FileStorageController extends Controller
{
    public function uploadImage(Request $request, $dir)
    {
        return FileService::compressSave("/$dir", $request->file("file"), request('w'), request('h'));
    }

    public function deleteImage(Request $request, $dir)
    {
        $fileName = strip_tags(file_get_contents("php://input"));
        FileService::delete($fileName);
        return "success";
    }

    public function previewImage(Request $request, $dir)
    {
        return response()->file(
            public_path("storage" . $request->load),
            [
                "Access-Control-Expose-Headers" =>  "Content-Disposition, Content-Length, X-Content-Transfer-Id",
                'Content-Type' => 'image/jpeg',
                'Content-Length' => '3965123',
                'Content-Disposition' => 'inline; filename="my-file.jpg"',
                'X-Content-Transfer-Id' => $request->load
            ]
        );
    }

    public function previewImage1(Request $request)
    {
        $path = public_path("storage" . $request->load);

        if (!file_exists($path)) {
            abort(404);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        // Convert WebP to JPEG
        if ($extension === 'webp') {

            $image = imagecreatefromwebp($path);

            if (!$image) {
                abort(500, 'Unable to load WebP image');
            }

            ob_start();

            imagejpeg($image, null, 90);

            $imageData = ob_get_clean();

            imagedestroy($image);

            return response($imageData, 200, [
                'Content-Type' => 'image/jpeg',
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET, OPTIONS',
                'Access-Control-Allow-Headers' => '*',
                'Content-Disposition' => 'inline',
                'Cache-Control' => 'public, max-age=86400',
                'X-Content-Transfer-Id' => $request->load,
            ]);
        }

        // JPG, PNG, etc.
        $mimeType = mime_content_type($path);

        return response()->file($path, [
            'Content-Type' => $mimeType,
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            'Access-Control-Allow-Headers' => '*',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Transfer-Id' => $request->load,
        ]);
    }
}
