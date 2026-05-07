<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Article;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $demo = User::factory()->create([
            'name' => 'Demo Author',
            'email' => 'demo@example.test',
        ]);

        Article::factory()->count(15)->for($demo)->create();

        User::factory()
            ->count(3)
            ->has(Article::factory()->count(5))
            ->create();
    }
}
