<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Video;
use App\Support\EditorialTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The Videos module of the dashboard. A video is either a file from the media library or a link of a video site.
 *
 * @extends ResourceController<Video>
 */
class VideoController extends ResourceController
{
    protected function model(): string
    {
        return Video::class;
    }

    protected function subject(): string
    {
        return 'video';
    }

    protected function searchColumns(): array
    {
        return ['title', 'category', 'description'];
    }

    protected function rules(Request $request): array
    {
        $isFile = $request->input('source') === Video::FILE;

        return [
            'title' => ['required', 'string', 'max:150'],
            'subtitle' => ['required', 'string', 'max:60'],
            'source' => ['required', Rule::in([Video::FILE, Video::LINK])],
            'url' => [
                'required', 'string', 'max:2000',
                ...($isFile ? ['regex:/\.(mp4|webm|mov|m4v)([?#].*)?$/i'] : ['url:http,https']),
            ],
            'status' => ['required', Rule::in([Video::PUBLISHED, Video::DRAFT, Video::ARCHIVED])],
            'notes' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'string', 'max:2000'],
            'duration' => ['nullable', 'string', 'regex:/^\d{1,2}(:\d{2}){1,2}$/'],
            'featured' => ['nullable', 'boolean'],
            'publishAt' => ['nullable', 'date'],
        ];
    }

    protected function messages(): array
    {
        return [
            'url.regex' => 'Choose a video file: MP4, WebM, MOV or M4V.',
            'url.url' => 'Paste the full web address of the video, starting with https://.',
            'duration.regex' => 'Write the length as minutes and seconds, for example 4:32.',
        ];
    }

    protected function save(Model $model, array $data): void
    {
        $model->fill([
            'title' => trim($data['title']),
            'category' => trim($data['subtitle']),
            'source' => $data['source'],
            'url' => trim($data['url']),
            'status' => $data['status'],
            'description' => $data['notes'] ?? null,
            'thumbnail' => $data['image'] ?? null,
            'duration' => $data['duration'] ?? null,
            'is_featured' => (bool) ($data['featured'] ?? false),
        ]);

        if (! $model->exists) {
            $model->slug = Video::uniqueSlug($data['title']);
            $model->user_id = request()->user()?->id;
        }

        // Published stays hidden until its time comes; without a time it goes live now.
        $model->published_at = match ($data['status']) {
            Video::PUBLISHED => EditorialTime::toStored($data['publishAt'] ?? null) ?? $model->published_at ?? now(),
            default => EditorialTime::toStored($data['publishAt'] ?? null) ?? $model->published_at,
        };

        $model->save();
    }

    protected function record(Model $model): array
    {
        $scheduled = $model->status === Video::PUBLISHED && $model->published_at?->isFuture();

        return [
            'id' => (string) $model->id,
            'title' => $model->title,
            'subtitle' => $model->category,
            'owner' => $model->source === Video::FILE ? 'Uploaded file' : 'Video link',
            'status' => $scheduled ? 'Scheduled' : $model->status,
            'updatedAt' => $model->updated_at->diffForHumans(),
            'notes' => $model->description,
            'image' => $model->thumbnail,
            'thumbnail' => $model->thumbnail ?: $model->linkThumbnail(),
            'source' => $model->source,
            'url' => $model->url,
            'duration' => $model->duration,
            'featured' => $model->is_featured,
            'rawStatus' => $model->status,
            'publishAt' => EditorialTime::toInput($model->published_at),
            'views' => $model->views,
            'slug' => $model->slug,
        ];
    }
}
