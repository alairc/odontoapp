<?php

declare(strict_types=1);

use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\LocalTime;
use OdontoApp\Scheduling\Domain\WaitlistRequest;
use OdontoApp\Scheduling\Domain\WaitlistShift;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/*
 * Which times suit a waiting-list request (RN-AGE-051): its professional or
 * any, one of its weekdays or any, and its shift cut at noon (D-066).
 */

mutates(WaitlistRequest::class, WaitlistShift::class);

beforeEach(function (): void {
    $this->maria = new Uuid('0193b4c2-0000-7000-8000-000000000001');
    $this->rafael = new Uuid('0193b4c2-0000-7000-8000-000000000002');
    $this->at = static fn (string $date, string $start, string $end): AppointmentTime => new AppointmentTime(new CalendarDate($date), new LocalTime($start), new LocalTime($end));
    $this->request = fn (?Uuid $professional, array $preferences): WaitlistRequest => WaitlistRequest::add(
        new Uuid('0193b4c2-0000-7000-8000-0000000000aa'),
        new Uuid('0193b4c2-0000-7000-8000-0000000000bb'),
        new Uuid('0193b4c2-0000-7000-8000-0000000000cc'),
        $professional,
        $preferences,
        new CalendarDate('2026-12-20'),
        $this->maria,
        new DateTimeImmutable('2026-12-20 12:00:00+00:00'),
    );
});

test('D-066: the morning ends by 12:00 and the afternoon starts at 12:00', function (): void {
    expect(WaitlistShift::Morning->fits(($this->at)('2027-01-04', '11:00', '12:00')))->toBeTrue()
        ->and(WaitlistShift::Morning->fits(($this->at)('2027-01-04', '11:30', '12:30')))->toBeFalse()
        ->and(WaitlistShift::Afternoon->fits(($this->at)('2027-01-04', '12:00', '12:30')))->toBeTrue()
        ->and(WaitlistShift::Afternoon->fits(($this->at)('2027-01-04', '11:30', '12:30')))->toBeFalse()
        ->and(WaitlistShift::Any->fits(($this->at)('2027-01-04', '11:30', '12:30')))->toBeTrue();
});

test('RN-AGE-051: a request suits its professional or any, one of its weekdays or any, and its shift', function (): void {
    $any = ($this->request)(null, []);
    $rafaelWednesdayAfternoon = ($this->request)($this->rafael, ['weekdays' => [5, '3', 3], 'shift' => 'afternoon']);
    $wednesday = ($this->at)('2027-01-06', '14:00', '15:00');

    expect($any->matches($this->maria, $wednesday))->toBeTrue()
        ->and($any->weekdays())->toBe([])
        ->and($any->shift())->toBe(WaitlistShift::Any)
        ->and($rafaelWednesdayAfternoon->weekdays())->toHaveCount(2)
        ->and($rafaelWednesdayAfternoon->matches($this->rafael, $wednesday))->toBeTrue()
        ->and($rafaelWednesdayAfternoon->matches($this->maria, $wednesday))->toBeFalse()
        ->and($rafaelWednesdayAfternoon->matches($this->rafael, ($this->at)('2027-01-07', '14:00', '15:00')))->toBeFalse()
        ->and($rafaelWednesdayAfternoon->matches($this->rafael, ($this->at)('2027-01-06', '09:00', '10:00')))->toBeFalse();
});

test('RN-AGE-052: the request leaves the list after its last day, and a request off the list does not change', function (): void {
    $request = ($this->request)(null, ['until' => '2026-12-31']);

    expect($request->isOnList(new CalendarDate('2026-12-31')))->toBeTrue()
        ->and($request->isOnList(new CalendarDate('2027-01-01')))->toBeFalse()
        ->and($request->isExpired(new CalendarDate('2027-01-01')))->toBeTrue()
        ->and(fn () => $request->close($this->maria, new CalendarDate('2027-01-01'), new DateTimeImmutable('2027-01-01 12:00:00+00:00')))
        ->toThrow(DomainException::class, 'Este pedido já saiu da lista de espera.');
});
