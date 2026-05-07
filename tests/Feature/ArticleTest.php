<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('lists only published articles, newest first', function () {
    $user = User::factory()->create();

    $oldest = Article::factory()->for($user)->create(['published_at' => now()->subDays(10)]);
    $newest = Article::factory()->for($user)->create(['published_at' => now()->subHour()]);
    $draft = Article::factory()->for($user)->draft()->create();
    $scheduled = Article::factory()->for($user)->scheduled()->create();

    $response = $this->getJson('/api/articles')->assertOk();

    $ids = collect($response->json('data'))->pluck('id')->all();

    expect($ids)->toBe([$newest->id, $oldest->id])
        ->not->toContain($draft->id)
        ->not->toContain($scheduled->id);
});

it('paginates with a configurable per_page', function () {
    Article::factory()->count(25)->create();

    $this->getJson('/api/articles?per_page=10')
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.per_page', 10);
});

it('returns a single article with author embedded', function () {
    $author = User::factory()->create(['name' => 'Ada Lovelace']);
    $article = Article::factory()->for($author)->create();

    $this->getJson("/api/articles/{$article->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $article->id)
        ->assertJsonPath('data.title', $article->title)
        ->assertJsonPath('data.author.name', 'Ada Lovelace');
});

it('returns 404 for an unknown article', function () {
    $this->getJson('/api/articles/999999')->assertNotFound();
});

it('rejects unauthenticated POST requests', function () {
    $this->postJson('/api/articles', [
        'title' => 'Hello World',
        'body' => 'A body that is long enough.',
    ])->assertUnauthorized();
});

it('creates an article when authenticated', function () {
    Sanctum::actingAs(User::factory()->create());

    $payload = [
        'title' => 'Shipping Laravel APIs in 2025',
        'excerpt' => 'A pragmatic guide.',
        'body' => 'Body content goes here and is plenty long enough to pass validation.',
        'published_at' => now()->toIso8601String(),
    ];

    $this->postJson('/api/articles', $payload)
        ->assertCreated()
        ->assertJsonPath('data.title', $payload['title'])
        ->assertJsonPath('data.excerpt', $payload['excerpt'])
        ->assertJsonStructure(['data' => ['id', 'slug', 'author', 'created_at']]);

    $this->assertDatabaseHas('articles', ['title' => $payload['title']]);
});

it('validates the create payload', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/articles', ['title' => 'no', 'body' => 'short'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'body']);
});

it('assigns the article to the authenticated user', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/articles', [
        'title' => 'Ownership matters',
        'body' => 'A body that meets the minimum length requirement.',
    ])->assertCreated();

    $this->assertDatabaseHas('articles', [
        'user_id' => $user->id,
        'title' => 'Ownership matters',
    ]);
});
