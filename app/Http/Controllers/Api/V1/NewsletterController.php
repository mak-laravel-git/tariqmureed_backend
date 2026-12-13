<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\NewsletterWelcomeMail;
use App\Models\NewsletterSubscriber;
use App\Support\ConfigureMail;
use App\Support\MailSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

class NewsletterController extends Controller
{
    /**
     * Signs an email address up for the daily briefing. Signing up twice is not an error: the visitor gets the
     * same answer, and nothing is stored twice. A welcome mail is sent only for new addresses when SMTP works.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
        ]);

        $email = strtolower(trim($data['email']));
        $subscriber = NewsletterSubscriber::query()->firstOrCreate(['email' => $email]);

        if ($subscriber->wasRecentlyCreated && MailSettings::isConfigured()) {
            try {
                ConfigureMail::apply();
                Mail::to($email)->send(new NewsletterWelcomeMail($email));
            } catch (Throwable) {
                // Subscription still succeeds if mail delivery fails.
            }
        }

        return response()->json(['data' => ['message' => 'Thanks for subscribing. The daily briefing is on its way.']], 201);
    }
}
