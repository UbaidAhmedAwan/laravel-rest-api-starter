<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\StoreArticleRequest;
use App\Http\Resources\ArticleResource;
use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class ArticleController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->integer('per_page', 15);
        $perPage = min(max($perPage, 1), 100);

        $articles = Article::query()
            ->with('author:id,name')
            ->published()
            ->latest('published_at')
            ->paginate($perPage);

        return ArticleResource::collection($articles);
    }

    public function show(Article $article): ArticleResource
    {
        $article->load('author:id,name');

        return new ArticleResource($article);
    }

    public function store(StoreArticleRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['user_id'] = $request->user()->id;
        $data['slug'] = Str::slug($data['title']) . '-' . Str::lower(Str::random(6));

        $article = Article::create($data);

        return ArticleResource::make($article->load('author:id,name'))
            ->response()
            ->setStatusCode(201);
    }
}
