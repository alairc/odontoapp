<?php

declare(strict_types=1);

/*
 * S-04: the legacy kept exam files under public/. Here no disk is public, none
 * points inside public/, no storage:link exists and no route serves local files.
 */

test('S-04: no filesystem disk is public or stored under public/', function (): void {
    $publicPath = public_path();
    $wrong = [];

    foreach (config('filesystems.disks') as $name => $disk) {
        $root = (string) ($disk['root'] ?? '');

        if (($disk['visibility'] ?? null) === 'public' || ($root !== '' && str_starts_with($root, $publicPath))) {
            $wrong[] = $name;
        }
    }

    expect($wrong)->toBe([])
        ->and(config('filesystems.disks'))->not->toHaveKey('public')
        ->and(config('filesystems.links'))->toBe([]);
});

test('S-04: no route serves files of the local disk', function (): void {
    expect(config('filesystems.disks.local.serve'))->toBeFalse();

    $this->get('/storage/anything.pdf')->assertNotFound();
});
