<?php

declare(strict_types=1);

test('ADR-0005: the health check answers 200 (container health checks use it)', function (): void {
    $this->get('/up')->assertOk();
});
