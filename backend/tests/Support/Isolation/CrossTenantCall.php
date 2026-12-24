<?php

declare(strict_types=1);

namespace Tests\Support\Isolation;

use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Route parameters and a valid body for one call: a body that fails validation
 * would answer 422 before the lookup and prove nothing about isolation. A
 * route that takes files gets them too, and the call goes as multipart.
 */
final readonly class CrossTenantCall
{
    /**
     * @param  array<string, string>  $parameters
     * @param  array<string, mixed>  $payload
     * @param  array<string, UploadedFile>  $files
     */
    public function __construct(
        public array $parameters,
        public array $payload = [],
        public array $files = [],
    ) {}

    /** Sends the call as JSON, or as multipart when it has files, by the user the test acts as. */
    public function send(TestCase $test, string $method, string $uri): TestResponse
    {
        if ($this->files === []) {
            return $test->json($method, $uri, $this->payload);
        }

        return $test->call($method, $uri, $this->payload, [], $this->files, ['HTTP_ACCEPT' => 'application/json']);
    }
}
