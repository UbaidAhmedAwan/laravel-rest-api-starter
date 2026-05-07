<?php

declare(strict_types=1);

it('returns ok status from the health endpoint', function () {
    $response = $this->getJson('/api/health');

    $response
        ->assertOk()
        ->assertJsonStructure([
            'status',
            'app',
            'version',
            'checks' => ['database', 'cache'],
            'timestamp',
        ])
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', true)
        ->assertJsonPath('checks.cache', true);
});

it('reports the configured app name', function () {
    $this->getJson('/api/health')
        ->assertJsonPath('app', config('app.name'));
});
