<?php

declare(strict_types=1);

use OdontoApp\Shared\Application\Storage\SignedLink;
use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Domain\Time\FrozenClock;

mutates(SignedLinks::class, SignedLink::class);

const LINK_KEY = 'test-only-link-key-with-32-bytes!';

function linkClock(): FrozenClock
{
    return new FrozenClock('2026-12-24T12:00:00Z');
}

test('RN-PRO-030: a signed link is valid for 5 minutes from the moment it is signed', function (): void {
    $clock = linkClock();
    $links = new SignedLinks(LINK_KEY, $clock);

    $link = $links->sign('exam-files/abc');

    expect($link->expires)->toBe($clock->now()->getTimestamp() + 300)
        ->and($links->verify('exam-files/abc', (string) $link->expires, $link->signature))->toBeTrue();

    $clock->advance('PT5M');
    expect($links->verify('exam-files/abc', (string) $link->expires, $link->signature))->toBeTrue();

    $clock->advance('PT1S');
    expect($links->verify('exam-files/abc', (string) $link->expires, $link->signature))->toBeFalse();
});

test('CA-PRO-003: a link with a changed resource, expiry or signature is refused', function (): void {
    $links = new SignedLinks(LINK_KEY, linkClock());
    $link = $links->sign('exam-files/abc');
    $expires = (string) $link->expires;

    expect($links->verify('exam-files/abd', $expires, $link->signature))->toBeFalse()
        ->and($links->verify('exam-files/abc', (string) ($link->expires + 60), $link->signature))->toBeFalse()
        ->and($links->verify('exam-files/abc', $expires, strrev($link->signature)))->toBeFalse()
        ->and($links->verify('exam-files/abc', $expires, ''))->toBeFalse();
});

test('CA-PRO-003: an expiry that is not a plain positive number is refused before any comparison', function (string $expires): void {
    $links = new SignedLinks(LINK_KEY, linkClock());
    $signature = hash_hmac('sha256', "exam-files/abc|{$expires}", LINK_KEY);

    expect($links->verify('exam-files/abc', $expires, $signature))->toBeFalse();
})->with(['empty' => '', 'negative' => '-1', 'zero' => '0', 'leading zero' => '01798119000', 'decimal' => '1798119000.5', 'with spaces' => ' 1798119000', 'thirteen digits' => '1798119000000']);

test('RN-PRO-030: links signed with another key do not verify', function (): void {
    $clock = linkClock();
    $link = (new SignedLinks(LINK_KEY, $clock))->sign('exam-files/abc');

    expect((new SignedLinks('another-key-also-with-32-bytes!!', $clock))->verify('exam-files/abc', (string) $link->expires, $link->signature))->toBeFalse();
});

test('ADR-0017: the signature is HMAC-SHA256 of resource and expiry, and goes in the query string', function (): void {
    $link = (new SignedLinks(LINK_KEY, linkClock()))->sign('exam-files/abc');

    expect($link->signature)->toBe(hash_hmac('sha256', "exam-files/abc|{$link->expires}", LINK_KEY))
        ->and($link->query())->toBe("expires={$link->expires}&signature={$link->signature}");
});

test('ADR-0017: a signing key shorter than 32 bytes is a programming error', function (): void {
    new SignedLinks(str_repeat('k', 31), linkClock());
})->throws(InvalidArgumentException::class);

test('ADR-0017: a 32-byte signing key is accepted', function (): void {
    expect(new SignedLinks(str_repeat('k', 32), linkClock()))->toBeInstanceOf(SignedLinks::class);
});
