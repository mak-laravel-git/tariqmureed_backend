<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NewsletterSubscriberController extends Controller
{
    /**
     * The addresses signed up for the daily briefing, newest first, as read-only rows of the shared admin table.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max($request->integer('per_page', 10), 1), 100);
        $search = trim((string) $request->query('q'));

        $subscribers = NewsletterSubscriber::query()
            ->when($search !== '', fn ($query) => $query->where('email', 'like', "%{$search}%"))
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'data' => $subscribers->getCollection()->map(fn (NewsletterSubscriber $subscriber): array => $this->record($subscriber))->values(),
            'meta' => ['total' => $subscribers->total()],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(['data' => $this->record(NewsletterSubscriber::query()->findOrFail($id))]);
    }

    /**
     * @return array{id: string, title: string, subtitle: string, owner: string, status: string, updatedAt: string, notes: null}
     */
    private function record(NewsletterSubscriber $subscriber): array
    {
        return [
            'id' => (string) $subscriber->id,
            'title' => $subscriber->email,
            'subtitle' => 'Daily briefing',
            'owner' => 'Website form',
            'status' => 'Active',
            'updatedAt' => $subscriber->created_at->format('j M Y, H:i'),
            'notes' => null,
        ];
    }
}
