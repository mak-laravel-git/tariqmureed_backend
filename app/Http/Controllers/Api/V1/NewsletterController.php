<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    /**
     * Signs an email address up for the daily briefing. Signing up twice is not an error: the visitor gets the
     * same answer, and nothing is stored twice.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
        ]);

        NewsletterSubscriber::query()->firstOrCreate(['email' => strtolower(trim($data['email']))]);

        return response()->json(['data' => ['message' => 'Thanks for subscribing. The daily briefing is on its way.']], 201);
    }
}
