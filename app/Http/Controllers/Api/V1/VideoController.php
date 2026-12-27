<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\VideoResource;
use App\Models\Video;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VideoController extends Controller
{
    /**
     * The Videos page: the categories in use, the featured clip and the newest clips, optionally of one category.
     */
    public function index(Request $request): JsonResponse
    {
        $category = trim((string) $request->query('category'));
        $limit = min(max($request->integer('limit', 6), 1), 96);

        $matching = fn (): Builder => $this->videos()->when($category !== '', fn (Builder $query) => $query->whereRaw('lower(category) = ?', [mb_strtolower($category)]));

        $featured = $matching()->where('is_featured', true)->first();
        $others = $matching()->when($featured, fn (Builder $query) => $query->whereKeyNot($featured->id));

        return response()->json(['data' => [
            'categories' => $this->videos()->reorder()->distinct()->orderBy('category')->pluck('category')->values(),
            'featured' => $featured ? (new VideoResource($featured))->resolve($request) : null,
            'videos' => VideoResource::collection((clone $others)->limit($limit)->get())->resolve($request),
            'total' => (clone $others)->count(),
        ]]);
    }

    /**
     * The newest clips for the home page.
     */
    public function highlights(): AnonymousResourceCollection
    {
        return VideoResource::collection($this->videos()->limit(4)->get());
    }

    public function show(string $slug): VideoResource
    {
        $video = $this->videos()->where('slug', $slug)->firstOrFail();

        $video->increment('views');

        return new VideoResource($video);
    }

    /**
     * Whether the website has a video at this address (counts no view).
     */
    public function exists(string $slug): JsonResponse
    {
        return response()->json(['data' => ['exists' => $this->videos()->where('slug', $slug)->exists()]]);
    }

    /**
     * @return Builder<Video>
     */
    private function videos(): Builder
    {
        return Video::query()->visible()->orderByDesc('published_at')->orderByDesc('id');
    }
}
