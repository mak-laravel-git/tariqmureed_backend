<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Article;
use App\Support\ArticleBody;
use Illuminate\Http\Request;

/**
 * A full story with its body blocks, tags and related stories.
 *
 * @mixin Article
 */
class ArticleDetailResource extends ArticleResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $related = Article::query()
            ->visible()
            ->with(['category', 'writer'])
            ->whereKeyNot($this->id)
            ->orderByRaw('category_id = ? desc', [$this->category_id ?? 0])
            ->latest('published_at')
            ->limit(3)
            ->get();

        return [
            ...parent::toArray($request),
            'subtitle' => $this->summary,
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'breadcrumb' => array_values(array_filter([$this->category?->name])),
            'blocks' => ArticleBody::blocks((string) $this->body),
            'seoTitle' => $this->seo_title ?: null,
            'seoDescription' => $this->seo_description ?: null,
            'socialImage' => $this->social_image ?: null,
            'noindex' => (bool) $this->noindex,
            'gallery' => array_values($this->gallery ?? []),
            'tags' => collect(explode(',', (string) $this->tags))->map(fn (string $tag): string => trim($tag))->filter()->values()->all(),
            'related' => ArticleResource::collection($related)->resolve($request),
        ];
    }
}
