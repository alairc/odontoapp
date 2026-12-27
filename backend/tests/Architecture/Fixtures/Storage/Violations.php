<?php

/*
 * Fixture: reaches the filesystem layer outside the FileStorage adapter
 * (ADR-0007, ADR-0017). Never loaded nor executed; only tokenized by the
 * self-test. Each violating line carries the tag of the rule that must catch it.
 */

use Illuminate\Support\Facades\Storage; // ✗ storage
use Illuminate\Filesystem\FilesystemManager; // ✗ storage
use Illuminate\Contracts\Filesystem\Filesystem; // ✗ storage
use League\Flysystem\FilesystemOperator; // ✗ storage
use Aws\S3\S3Client; // ✗ storage

Storage::disk('files')->put('exam.pdf', $data); // ✗ storage
\Illuminate\Support\Facades\Storage::get('exam.pdf'); // ✗ storage
$disk = app('filesystem'); // ✗ storage
$disk = app('filesystem.disk'); // ✗ storage
