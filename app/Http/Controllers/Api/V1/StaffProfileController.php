<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class StaffProfileController extends Controller
{
    /** Digits of a phone number kept secret, counted from its end. */
    private const HIDDEN_DIGITS = 7;

    /** Digits shown even of a short number. */
    private const SHOWN_AT_LEAST = 2;

    /**
     * What anyone who scans a staff member's QR code may see. The phone number is shown in part only, and
     * everything about signing in apart from the email address stays private.
     */
    public function __invoke(string $token): JsonResponse
    {
        $user = User::query()->where('public_token', $token)->firstOrFail();

        return response()->json(['data' => [
            'name' => $user->name,
            'employeeId' => $user->employee_id,
            'email' => $user->email,
            'phone' => $user->phone === null ? null : $this->masked($user->phone),
            'image' => $user->avatar,
            'bio' => $user->bio,
        ]]);
    }

    /**
     * "01712345678" becomes "0171xxxxxxx": the last digits turn into x, spaces and signs stay where they are.
     * Masked here, so the full number never leaves the server.
     */
    private function masked(string $phone): string
    {
        $shown = max(self::SHOWN_AT_LEAST, preg_match_all('/\d/', $phone) - self::HIDDEN_DIGITS);
        $position = 0;

        return (string) preg_replace_callback('/\d/', function (array $digit) use (&$position, $shown): string {
            return ++$position > $shown ? 'x' : $digit[0];
        }, $phone);
    }
}
