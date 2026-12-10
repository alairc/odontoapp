<?php

/*
 * Fixture: a domain class that reads the clock itself and uses float. Never loaded;
 * only tokenized by the self-test.
 */

final class Appointment
{
    private float $price; // ✗ float

    public function schedule(): void
    {
        $today = now(); // ✗ clock
        $day = date('Y-m-d'); // ✗ clock
        $stamp = time(); // ✗ clock
        $start = Carbon::now(); // ✗ clock
        $end = CarbonImmutable::today(); // ✗ clock
        $at = new DateTimeImmutable(); // ✗ clock
        $other = new \DateTime('now'); // ✗ clock
        $id = uniqid(); // ✗ clock
        sleep(1); // ✗ clock sleep
        $total = (float) $this->price; // ✗ float
        $rate = 1.5; // ✗ float
        $value = floatval('10.5'); // ✗ float
    }
}
