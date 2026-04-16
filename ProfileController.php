<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;

class ProfileController extends Controller
{
    // GET /api/profile
    public function show(Request $request)
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
        } catch (JWTException $e) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return response()->json([
            'user' => [
                'id'              => $user->id,
                'first_name'      => $user->first_name,
                'last_name'       => $user->last_name,
                'email'           => $user->email,
                'phone'           => $user->phone,
                'country'         => $user->country,
                'profile_picture' => $user->profile_picture
                    ? url('storage/' . $user->profile_picture)
                    : null,
                'is_verified'     => $user->is_verified,
                'created_at'      => $user->created_at,
            ],
        ]);
    }

    // PUT /api/profile
    public function update(Request $request)
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
        } catch (JWTException $e) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:100',
            'last_name'  => 'required|string|max:100',
            'phone'      => 'nullable|string|max:30',
            'country'    => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        $user->first_name = $request->first_name;
        $user->last_name  = $request->last_name;
        $user->phone      = $request->phone;
        $user->country    = $request->country;
        $user->save();

        return response()->json([
            'message' => 'Profile updated successfully!',
            'user'    => [
                'id'              => $user->id,
                'first_name'      => $user->first_name,
                'last_name'       => $user->last_name,
                'email'           => $user->email,
                'phone'           => $user->phone,
                'country'         => $user->country,
                'profile_picture' => $user->profile_picture
                    ? url('storage/' . $user->profile_picture)
                    : null,
                'is_verified'     => $user->is_verified,
            ],
        ]);
    }

    // POST /api/profile/picture
    public function uploadPicture(Request $request)
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
        } catch (JWTException $e) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $validator = Validator::make($request->all(), [
            'picture' => 'required|file|extensions:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        // Delete old picture if exists
        if ($user->profile_picture && \Storage::disk('public')->exists($user->profile_picture)) {
            \Storage::disk('public')->delete($user->profile_picture);
        }

        $file     = $request->file('picture');
        $ext      = strtolower($file->getClientOriginalExtension());
        $filename = 'pic_' . uniqid('', true) . '.' . $ext;
        $destDir  = storage_path('app/public/profile-pictures');
        if (!is_dir($destDir)) mkdir($destDir, 0755, true);
        move_uploaded_file($file->getRealPath(), $destDir . '/' . $filename);
        $path = 'profile-pictures/' . $filename;
        $user->profile_picture = $path;
        $user->save();

        return response()->json([
            'message'         => 'Profile picture updated!',
            'profile_picture' => url('storage/' . $path),
        ]);
    }

    // PUT /api/profile/password
    public function changePassword(Request $request)
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
        } catch (JWTException $e) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $validator = Validator::make($request->all(), [
            'current_password' => 'required',
            'new_password'     => 'required|min:6',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json(['error' => 'Current password is incorrect'], 400);
        }

        $user->password = Hash::make($request->new_password);
        $user->save();

        return response()->json(['message' => 'Password changed successfully!']);
    }
}
