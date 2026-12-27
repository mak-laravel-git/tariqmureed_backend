<?php

namespace App\Models;

use App\Models\Concerns\GeneratesUniqueSlug;
use Database\Factories\VideoFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A clip on the website's Videos page: a file from the media library or a link of a video site.
 */
class Video extends Model
{
    /** @use HasFactory<VideoFactory> */
    use GeneratesUniqueSlug, HasFactory;

    public const FILE = 'file';

    public const LINK = 'link';

    public const DRAFT = 'Draft';

    public const PUBLISHED = 'Published';

    public const ARCHIVED = 'Archived';

    /** The categories offered in the dashboard; any other name may be typed too. */
    public const CATEGORIES = ['Highlights', 'Interviews', 'Analysis', 'Features', 'Match Reports', 'Behind the Scenes'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Videos visitors can watch: published, with a publication time that has passed.
     *
     * @param  Builder<Video>  $query
     */
    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->where('status', self::PUBLISHED)->where('published_at', '<=', now());
    }

    /**
     * The still picture YouTube keeps for a linked video, or null for a file or any other site.
     */
    public function linkThumbnail(): ?string
    {
        if ($this->source !== self::LINK) {
            return null;
        }

        $url = parse_url($this->url);
        $host = preg_replace('/^(www|m)\./', '', strtolower((string) ($url['host'] ?? '')));
        $path = (string) ($url['path'] ?? '');
        parse_str((string) ($url['query'] ?? ''), $query);

        $id = match (true) {
            $host === 'youtu.be' => ltrim($path, '/'),
            in_array($host, ['youtube.com', 'youtube-nocookie.com'], true) && ($query['v'] ?? '') !== '' => (string) $query['v'],
            in_array($host, ['youtube.com', 'youtube-nocookie.com'], true) && preg_match('#^/(?:shorts|embed|live|v)/([\w-]+)#', $path, $match) === 1 => $match[1],
            default => '',
        };

        return preg_match('/^[\w-]{6,}$/', $id) === 1 ? "https://img.youtube.com/vi/{$id}/hqdefault.jpg" : null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
