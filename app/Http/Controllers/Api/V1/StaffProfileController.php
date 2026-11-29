<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class StaffProfileController extends Controller
{
    /**
     * What anyone who scans a staff member's QR code may see. Contact details and everything about signing in
     * stay private.
     */
    public function __invoke(string $token): JsonResponse
    {
        $user = User::query()->with('roles')->where('public_token', $token)->firstOrFail();

        return response()->json(['data' => [
            'name' => $user->name,
            'employeeId' => $user->employee_id,
            'role' => Str::headline((string) $user->roles->first()?->name),
            'image' => $user->avatar,
            'bio' => $user->bio,
        ]]);
    }
}
