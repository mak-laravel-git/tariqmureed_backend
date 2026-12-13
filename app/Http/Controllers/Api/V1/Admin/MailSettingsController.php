<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\TestMailRequest;
use App\Http\Requests\Api\V1\Admin\UpdateMailSettingsRequest;
use App\Models\ActivityLog;
use App\Support\ConfigureMail;
use App\Support\MailSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;
use Throwable;

class MailSettingsController extends Controller
{
    /** SMTP / mail settings for the admin Email page. */
    public function show(): JsonResponse
    {
        return response()->json(['data' => MailSettings::forAdmin()]);
    }

    public function update(UpdateMailSettingsRequest $request): JsonResponse
    {
        $values = $request->validated();
        $values['scheme'] = $values['scheme'] ?? '';
        $values['port'] = isset($values['port']) ? (string) $values['port'] : '';

        MailSettings::update($values);
        ConfigureMail::apply();

        ActivityLog::record($request->user(), 'updated', 'settings', 'Email / SMTP settings');

        return response()->json(['data' => MailSettings::forAdmin()]);
    }

    /** Sends a short test message so an admin can confirm the credentials work. */
    public function test(TestMailRequest $request): JsonResponse
    {
        ConfigureMail::apply();

        if (! MailSettings::isConfigured()) {
            return response()->json(['message' => 'Save a working SMTP host and From address first.'], 422);
        }

        $to = $request->validated('to');

        try {
            Mail::raw(
                "This is a test email from the TMN Sport admin dashboard.\n\nIf you received it, SMTP is configured correctly.",
                function ($message) use ($to): void {
                    $message->to($to)->subject('TMN Sport — SMTP test');
                },
            );
        } catch (Throwable $exception) {
            return response()->json([
                'message' => 'The test email could not be sent: '.$exception->getMessage(),
            ], 422);
        }

        ActivityLog::record($request->user(), 'updated', 'settings', "Sent SMTP test to {$to}");

        return response()->json(['data' => ['message' => "Test email sent to {$to}."]]);
    }
}
