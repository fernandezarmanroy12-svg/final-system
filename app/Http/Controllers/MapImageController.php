<?php

namespace App\Http\Controllers;

use App\Models\MapImage;
use Illuminate\Http\Request;

class MapImageController extends Controller
{
    public function index()
    {
        $images = MapImage::orderBy('uploaded_at', 'DESC')->get();

        return response()->json($images);
    }

    public function store(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'image' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
        ]);

        $file = $request->file('image');
        $uploadDir = public_path('uploads/');
        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true) && ! is_dir($uploadDir)) {
            throw new \RuntimeException('Unable to create map image storage.');
        }

        $filename = 'map_'.bin2hex(random_bytes(16)).'.'.$file->extension();
        $file->move($uploadDir, $filename);
        $imageUrl = 'uploads/'.$filename;

        $image = MapImage::create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'image_path' => $imageUrl,
            'lat' => $data['lat'],
            'lng' => $data['lng'],
        ]);

        return response()->json(['success' => true, 'id' => $image->id]);
    }

    public function destroy(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->json()->all();
        $id = $data['id'] ?? 0;

        MapImage::where('id', $id)->delete();

        return response()->json(['success' => true]);
    }
}
