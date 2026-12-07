<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    /**
     * The categories an administrator chose to list in the website footer, in alphabetical order. One with no
     * published story yet is left out, so the footer never leads to an empty page.
     */
    public function footer(): JsonResponse
    {
        return response()->json(['data' => Category::query()
            ->where('status', 'Active')
            ->where('show_in_footer', true)
            ->whereHas('articles', fn (Builder $query) => $query->visible())
            ->orderBy('name')
            ->get(['slug', 'name'])
            ->map(fn (Category $category): array => ['slug' => $category->slug, 'name' => $category->name])
            ->all()]);
    }
}
