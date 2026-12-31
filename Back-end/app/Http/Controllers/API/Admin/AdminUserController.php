<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminUserController extends Controller
{
    /**
     * Get all users for admin panel
     */
    public function index(): JsonResponse
    {
        $users = User::withCount('orders')
            ->withSum('orders', 'total')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Users fetched successfully.',
            'data' => $users,
        ]);
    }

    public function updateRole(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'role' => 'required|in:customer,admin',
        ]);

        return DB::transaction(function () use ($request, $user, $validated) {
            User::where('role', 'admin')
                ->lockForUpdate()
                ->get(['id']);

            $user = User::lockForUpdate()->findOrFail($user->id);

            if ($request->user()->is($user) && $validated['role'] !== 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot remove your own admin role.',
                ], 422);
            }

            if (
                $user->role === 'admin' &&
                $validated['role'] === 'customer' &&
                User::where('role', 'admin')->count() <= 1
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'At least one admin account must remain.',
                ], 422);
            }

            $user->update([
                'role' => $validated['role'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'User role updated successfully.',
                'data' => $user->fresh(),
            ]);
        });
    }
}