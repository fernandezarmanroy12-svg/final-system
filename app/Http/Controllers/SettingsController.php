<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function getOffice()
    {
        $lat = Setting::where('setting_key', 'office_lat')->value('setting_value') ?? '14.5547';
        $lng = Setting::where('setting_key', 'office_lng')->value('setting_value') ?? '121.0244';

        return response()->json(['lat' => (float) $lat, 'lng' => (float) $lng]);
    }

    public function updateOffice(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->json()->all();
        $lat = $data['lat'] ?? 14.5547;
        $lng = $data['lng'] ?? 121.0244;

        Setting::updateOrCreate(['setting_key' => 'office_lat'], ['setting_value' => $lat]);
        Setting::updateOrCreate(['setting_key' => 'office_lng'], ['setting_value' => $lng]);

        return response()->json(['success' => true]);
    }

    public function getPolicies()
    {
        $policies = Setting::where('setting_key', 'policies')->value('setting_value') ?? '';

        return response()->json(['policies' => $policies]);
    }

    public function updatePolicies(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->json()->all();
        $policies = $data['policies'] ?? '';

        Setting::updateOrCreate(['setting_key' => 'policies'], ['setting_value' => $policies]);

        return response()->json(['success' => true]);
    }

    public function getGcashSettings()
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $num = Setting::where('setting_key', 'gcash_number')->value('setting_value') ?? '';
        $name = Setting::where('setting_key', 'gcash_name')->value('setting_value') ?? '';
        $qr = Setting::where('setting_key', 'gcash_qr_path')->value('setting_value') ?? '';
        $fee = Setting::where('setting_key', 'monthly_fee')->value('setting_value') ?? '375';

        return response()->json([
            'gcash_number' => $num,
            'gcash_name' => $name,
            'gcash_qr_path' => $qr,
            'monthly_fee' => $fee,
        ]);
    }

    public function getGcashInfo()
    {
        $num = Setting::where('setting_key', 'gcash_number')->value('setting_value') ?? '';
        $name = Setting::where('setting_key', 'gcash_name')->value('setting_value') ?? '';
        $qr = Setting::where('setting_key', 'gcash_qr_path')->value('setting_value') ?? '';

        return response()->json([
            'gcash_number' => $num,
            'gcash_name' => $name,
            'gcash_qr_path' => $qr,
        ]);
    }

    public function updateGcashSettings(Request $request)
    {
        if (session('role') !== 'admin') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $request->validate([
            'gcash_number' => ['sometimes', 'nullable', 'string', 'max:32'],
            'gcash_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'monthly_fee' => ['sometimes', 'numeric', 'min:0', 'max:10000000'],
            'gcash_qr' => ['sometimes', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
        ]);

        if ($request->hasFile('gcash_qr')) {
            $file = $request->file('gcash_qr');
            $uploadDir = public_path('uploads/');
            if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true) && ! is_dir($uploadDir)) {
                throw new \RuntimeException('Unable to create GCash QR storage.');
            }
            $filename = 'gcash_qr_'.bin2hex(random_bytes(16)).'.'.$file->extension();
            $file->move($uploadDir, $filename);
            $savePath = 'uploads/'.$filename;

            Setting::updateOrCreate(['setting_key' => 'gcash_qr_path'], ['setting_value' => $savePath]);

            if (array_key_exists('gcash_number', $data)) {
                Setting::updateOrCreate(['setting_key' => 'gcash_number'], ['setting_value' => $data['gcash_number']]);
            }
            if (array_key_exists('gcash_name', $data)) {
                Setting::updateOrCreate(['setting_key' => 'gcash_name'], ['setting_value' => $data['gcash_name']]);
            }
            if (array_key_exists('monthly_fee', $data)) {
                Setting::updateOrCreate(['setting_key' => 'monthly_fee'], ['setting_value' => $data['monthly_fee']]);
            }

            return response()->json(['success' => true, 'message' => 'GCash QR code uploaded.', 'path' => $savePath]);
        } else {
            if (isset($data['gcash_number'])) {
                Setting::updateOrCreate(['setting_key' => 'gcash_number'], ['setting_value' => $data['gcash_number']]);
            }
            if (isset($data['gcash_name'])) {
                Setting::updateOrCreate(['setting_key' => 'gcash_name'], ['setting_value' => $data['gcash_name']]);
            }
            if (isset($data['monthly_fee'])) {
                Setting::updateOrCreate(['setting_key' => 'monthly_fee'], ['setting_value' => $data['monthly_fee']]);
            }

            return response()->json(['success' => true, 'message' => 'GCash settings updated.']);
        }
    }
}
