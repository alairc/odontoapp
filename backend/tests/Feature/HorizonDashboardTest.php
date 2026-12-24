<?php

declare(strict_types=1);

test('D-002: the application never serves the Horizon dashboard', function (string $environment): void {
    $this->app->instance('env', $environment);

    $this->get('/horizon')->assertForbidden();
    $this->get('/horizon/api/stats')->assertForbidden();
})->with(['local', 'testing', 'production']);
