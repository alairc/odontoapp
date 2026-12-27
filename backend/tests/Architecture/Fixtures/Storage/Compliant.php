<?php

/*
 * Fixture: code that keeps away from the filesystem layer. Never loaded nor
 * executed; the storage detector must find nothing here.
 */

use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;
use Illuminate\Support\Facades\StorageLink;

$storage->put($key, $stream, 'image/png');
$this->storage->delete($key);
$path = storage_path('logs');
$text = 'Storage of the clinic';
$config = 'filesystems';
