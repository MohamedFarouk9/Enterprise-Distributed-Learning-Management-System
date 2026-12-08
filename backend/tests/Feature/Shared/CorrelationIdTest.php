<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Shared\Http\Middleware\AssignCorrelationId;

beforeEach(function (): void {
    Route::get('/_test/correlation', fn () => response()->json([
        'correlation_id' => Context::get(AssignCorrelationId::CONTEXT_KEY),
    ]));
});

it('generates a UUIDv7 correlation id when the header is missing', function (): void {
    $response = $this->getJson('/_test/correlation');

    $id = $response->headers->get(AssignCorrelationId::HEADER);

    $response->assertOk();
    expect($id)->not->toBeNull()
        ->and(Str::isUuid($id))->toBeTrue();
});

it('preserves a well-formed incoming correlation id', function (): void {
    $incoming = 'gw-01JF3K9ZQ8X2M4N6P7R8S9T0VW';

    $this->getJson('/_test/correlation', [AssignCorrelationId::HEADER => $incoming])
        ->assertOk()
        ->assertHeader(AssignCorrelationId::HEADER, $incoming)
        ->assertJson(['correlation_id' => $incoming]);
});

it('replaces malformed or malicious correlation ids', function (string $malicious): void {
    $response = $this->getJson('/_test/correlation', [AssignCorrelationId::HEADER => $malicious]);

    $id = $response->headers->get(AssignCorrelationId::HEADER);

    expect($id)->not->toBe($malicious)
        ->and(Str::isUuid($id))->toBeTrue();
})->with([
    'too short' => ['abc'],
    'log injection newline' => ["valid-id-123\n{\"level\":\"emergency\"}"],
    'script tag' => ['<script>alert(1)</script>'],
    'oversized' => [str_repeat('a', 129)],
]);

it('exposes the correlation id to application code through Context', function (): void {
    $response = $this->getJson('/_test/correlation');

    expect($response->json('correlation_id'))
        ->toBe($response->headers->get(AssignCorrelationId::HEADER));
});
