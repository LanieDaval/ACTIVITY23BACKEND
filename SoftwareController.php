<?php

namespace App\Http\Controllers;

use App\Models\Software;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;

class SoftwareController extends Controller
{
    private function getAuthUser()
    {
        try {
            return JWTAuth::parseToken()->authenticate();
        } catch (JWTException $e) {
            return null;
        }
    }

    // GET /api/software  (public - list all)
    public function index(Request $request)
    {
        $query = Software::with('user:id,first_name,last_name');

        if ($request->has('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('category', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->has('category')) {
            $query->where('category', $request->query('category'));
        }

        $software = $query->orderBy('created_at', 'desc')->paginate(12);

        $software->getCollection()->transform(function ($item) {
            $item->image_url = $item->image ? url('storage/' . $item->image) : null;
            return $item;
        });

        return response()->json($software);
    }

    // GET /api/software/{id}
    public function show($id)
    {
        $item = Software::with('user:id,first_name,last_name')->find($id);

        if (!$item) {
            return response()->json(['error' => 'Software not found'], 404);
        }

        $item->image_url = $item->image ? url('storage/' . $item->image) : null;

        return response()->json(['software' => $item]);
    }

    // POST /api/software  (auth required)
    public function store(Request $request)
    {
        $user = $this->getAuthUser();
        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string',
            'category'    => 'required|string|max:50',
            'price'       => 'nullable|numeric|min:0',
            'version'     => 'nullable|string|max:20',
            'image'       => 'nullable|file|extensions:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        $imagePath = null;
        if ($request->hasFile('image')) {
            $file     = $request->file('image');
            $ext      = strtolower($file->getClientOriginalExtension());
            $filename = 'sw_' . uniqid('', true) . '.' . $ext;
            $destDir  = storage_path('app/public/software-images');
            if (!is_dir($destDir)) mkdir($destDir, 0755, true);
            move_uploaded_file($file->getRealPath(), $destDir . '/' . $filename);
            $imagePath = 'software-images/' . $filename;
        }

        $software = Software::create([
            'name'        => $request->name,
            'description' => $request->description,
            'category'    => $request->category,
            'price'       => $request->price ?? 0.00,
            'version'     => $request->version,
            'image'       => $imagePath,
            'user_id'     => $user->id,
        ]);

        $software->image_url = $imagePath ? url('storage/' . $imagePath) : null;

        return response()->json([
            'message'  => 'Software added successfully!',
            'software' => $software,
        ], 201);
    }

    // PUT /api/software/{id}  (auth required - owner only)
    public function update(Request $request, $id)
    {
        $user = $this->getAuthUser();
        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $software = Software::find($id);
        if (!$software) {
            return response()->json(['error' => 'Software not found'], 404);
        }

        if ($software->user_id !== $user->id) {
            return response()->json(['error' => 'Forbidden: you can only edit your own entries'], 403);
        }

        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string',
            'category'    => 'required|string|max:50',
            'price'       => 'nullable|numeric|min:0',
            'version'     => 'nullable|string|max:20',
            'image'       => 'nullable|file|extensions:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        if ($request->hasFile('image')) {
            if ($software->image && \Storage::disk('public')->exists($software->image)) {
                \Storage::disk('public')->delete($software->image);
            }
            $file     = $request->file('image');
            $ext      = strtolower($file->getClientOriginalExtension());
            $filename = 'sw_' . uniqid('', true) . '.' . $ext;
            $destDir  = storage_path('app/public/software-images');
            if (!is_dir($destDir)) mkdir($destDir, 0755, true);
            move_uploaded_file($file->getRealPath(), $destDir . '/' . $filename);
            $software->image = 'software-images/' . $filename;
        }

        $software->name        = $request->name;
        $software->description = $request->description;
        $software->category    = $request->category;
        $software->price       = $request->price ?? 0.00;
        $software->version     = $request->version;
        $software->save();

        $software->image_url = $software->image ? url('storage/' . $software->image) : null;

        return response()->json([
            'message'  => 'Software updated successfully!',
            'software' => $software,
        ]);
    }

    // DELETE /api/software/{id}  (auth required - owner only)
    public function destroy($id)
    {
        $user = $this->getAuthUser();
        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $software = Software::find($id);
        if (!$software) {
            return response()->json(['error' => 'Software not found'], 404);
        }

        if ($software->user_id !== $user->id) {
            return response()->json(['error' => 'Forbidden: you can only delete your own entries'], 403);
        }

        if ($software->image && \Storage::disk('public')->exists($software->image)) {
            \Storage::disk('public')->delete($software->image);
        }

        $software->delete();

        return response()->json(['message' => 'Software deleted successfully!']);
    }

    // GET /api/my-software  (auth required)
    public function mySoftware(Request $request)
    {
        $user = $this->getAuthUser();
        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $software = Software::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($item) {
                $item->image_url = $item->image ? url('storage/' . $item->image) : null;
                return $item;
            });

        return response()->json(['software' => $software]);
    }
}
