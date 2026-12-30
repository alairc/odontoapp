<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Billing\PaymentInstructions;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalFileKind;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalNote;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Invoice\InvoicePayment;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceState;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceStatus;
use OdontoApp\Subscriptions\Domain\Invoice\PaymentMethod;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;
use OdontoApp\Subscriptions\Domain\ValueObject\BilledParty;
use OdontoApp\Subscriptions\Domain\ValueObject\BillingCycle;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\Violated;

/* The cycles and the invoice, without a database (RN-ASS-050 to RN-ASS-057). */

mutates(Invoice::class, InvoiceState::class, BillingCycle::class, FiscalFileKind::class, PaymentInstructions::class, BilledParty::class);

$day = static fn (string $date): DateTimeImmutable => new DateTimeImmutable($date, new DateTimeZone('UTC'));

$invoice = static fn (int $cents = 19990): Invoice => Invoice::issue(
    new Uuid('01936d00-0000-7000-8000-000000000001'),
    new Uuid('01936a00-0000-7000-8000-000000000001'),
    new Uuid('01936c00-0000-7000-8000-000000000001'),
    7,
    new Uuid('01936b00-0000-7000-8000-000000000001'),
    'Essencial',
    2,
    Money::fromCents($cents),
    new BillingCycle($day('2027-05-01'), BillingPeriod::Monthly, 1),
    $day('2027-05-01'),
    new BilledParty('company', 'Clínica Sorriso Exemplo Ltda.', ClinicInput::CNPJ, null, ClinicInput::address(), 'financeiro@sorriso.example'),
);

$payment = static fn (int $cents, string $paidOn, string $recordedOn): InvoicePayment => new InvoicePayment(
    new Uuid('01936e00-0000-7000-8000-000000000001'), $day($paidOn), PaymentMethod::Pix, Money::fromCents($cents), null, $day($recordedOn), $day($recordedOn),
);

test('RN-ASS-050: ciclo do dia 31 volta ao dia 31 (CA-ASS-019)', function (string $start, BillingPeriod $period, int $billingDay, string $end, string $next) use ($day): void {
    $cycle = new BillingCycle($day($start), $period, $billingDay);

    expect([$cycle->endsOn->format('Y-m-d'), $cycle->nextOn->format('Y-m-d')])->toBe([$end, $next]);
})->with([
    'the short month takes its last day' => ['2027-01-31', BillingPeriod::Monthly, 31, '2027-02-27', '2027-02-28'],
    'and the next goes back' => ['2027-02-28', BillingPeriod::Monthly, 31, '2027-03-30', '2027-03-31'],
    'a month of 30 days' => ['2027-03-31', BillingPeriod::Monthly, 31, '2027-04-29', '2027-04-30'],
    'a leap year' => ['2028-01-31', BillingPeriod::Monthly, 31, '2028-02-28', '2028-02-29'],
    'an ordinary day' => ['2027-05-01', BillingPeriod::Monthly, 1, '2027-05-31', '2027-06-01'],
    'the turn of the year' => ['2027-12-15', BillingPeriod::Monthly, 15, '2028-01-14', '2028-01-15'],
    'yearly' => ['2027-05-01', BillingPeriod::Yearly, 1, '2028-04-30', '2028-05-01'],
    'yearly from 29/02' => ['2028-02-29', BillingPeriod::Yearly, 29, '2029-02-27', '2029-02-28'],
]);

test('RN-ASS-051: the invoice copies the plan and the price, covers the cycle and is due in 5 days', function () use ($invoice): void {
    $issued = $invoice();

    expect([$issued->number(), $issued->planName(), $issued->planVersion()])->toBe([7, 'Essencial', 2])
        ->and([$issued->periodStartsOn()->format('Y-m-d'), $issued->periodEndsOn()->format('Y-m-d'), $issued->issuedOn()->format('Y-m-d'), $issued->dueOn()->format('Y-m-d')])
        ->toBe(['2027-05-01', '2027-05-31', '2027-05-01', '2027-05-06'])
        ->and($issued->amount()->cents)->toBe(19990)
        ->and($issued->status())->toBe(InvoiceStatus::Open)
        ->and($issued->billedTo()->toArray())->toBe([
            'type' => 'company', 'legalName' => 'Clínica Sorriso Exemplo Ltda.', 'document' => ClinicInput::CNPJ,
            'municipalRegistration' => null, 'address' => ClinicInput::address(), 'email' => 'financeiro@sorriso.example',
        ]);
});

test('RN-ASS-060, RN-ASS-061: 10 days of grace after the due date, and on the 11th the account is delinquent', function (InvoiceStatus $status, string $today, InvoiceState $state) use ($day): void {
    expect(InvoiceState::on($status, $day('2027-05-06'), $day($today)))->toBe($state);
})->with([
    'before' => [InvoiceStatus::Open, '2027-05-01', InvoiceState::Open],
    'the due date' => [InvoiceStatus::Open, '2027-05-06', InvoiceState::Open],
    'the day after' => [InvoiceStatus::Open, '2027-05-07', InvoiceState::InGrace],
    'the 10th day' => [InvoiceStatus::Open, '2027-05-16', InvoiceState::InGrace],
    'the 11th day' => [InvoiceStatus::Open, '2027-05-17', InvoiceState::Delinquent],
    'paid, however late' => [InvoiceStatus::Paid, '2027-09-01', InvoiceState::Paid],
    'cancelled, however late' => [InvoiceStatus::Cancelled, '2027-09-01', InvoiceState::Cancelled],
]);

test('RN-ASS-053: only the whole amount is a payment, on a day that already came', function () use ($invoice, $payment): void {
    $issued = $invoice();
    $less = Violated::error(fn () => $issued->pay($payment(19989, '2027-05-03', '2027-05-03')));
    $more = Violated::error(fn () => $issued->pay($payment(19991, '2027-05-03', '2027-05-03')));
    $future = Violated::error(fn () => $issued->pay($payment(19990, '2027-05-04', '2027-05-03')));

    expect([$less->errorCode, $less->violations[0]->field, $more->errorCode])->toBe(['PAYMENT_AMOUNT_MISMATCH', 'amount', 'PAYMENT_AMOUNT_MISMATCH'])
        ->and([$future->errorCode, $future->violations[0]->field])->toBe(['PAYMENT_DATE_IN_FUTURE', 'paid_on'])
        ->and($issued->status())->toBe(InvoiceStatus::Open)
        ->and($issued->payment())->toBeNull();

    $issued->pay($payment(19990, '2027-05-03', '2027-05-03'));
    $again = Violated::error(fn () => $issued->pay($payment(19990, '2027-05-03', '2027-05-03')));

    expect($issued->status())->toBe(InvoiceStatus::Paid)
        ->and($issued->payment()?->amount->cents)->toBe(19990)
        ->and([$again->errorCode, $again->kind])->toBe(['INVOICE_NOT_OPEN', ErrorKind::Conflict]);
});

test('RN-ASS-054: a discount is less than the price, takes the place of the earlier and changes what is due', function () use ($invoice, $payment): void {
    $issued = $invoice();
    $code = fn (int $cents): string => Violated::error(fn () => $issued->grantDiscount(Money::fromCents($cents), 'x'))->errorCode;

    expect([$code(0), $code(-1), $code(19990), $code(20000)])->toBe(['DISCOUNT_INVALID', 'DISCOUNT_INVALID', 'DISCOUNT_TOO_HIGH', 'DISCOUNT_TOO_HIGH'])
        ->and($issued->discount()->cents)->toBe(0);

    $issued->grantDiscount(Money::fromCents(19989), 'Quase tudo');
    expect($issued->amount()->cents)->toBe(1);

    $issued->grantDiscount(Money::fromCents(5000), 'Negociação');
    expect([$issued->amount()->cents, $issued->discountReason()])->toBe([14990, 'Negociação']);

    $issued->pay($payment(14990, '2027-05-03', '2027-05-03'));
    expect($code(100))->toBe('INVOICE_NOT_OPEN');
});

test('RN-ASS-054: a reversal opens the invoice again with its original due date', function () use ($invoice, $payment, $day): void {
    $issued = $invoice();
    $none = Violated::error(fn () => $issued->reversePayment('x', $day('2027-05-20')));
    $issued->pay($payment(19990, '2027-05-03', '2027-05-03'));
    $issued->reversePayment('Pix devolvido', $day('2027-05-20'));

    expect([$none->errorCode, $none->kind])->toBe(['INVOICE_NOT_PAID', ErrorKind::Conflict])
        ->and($issued->status())->toBe(InvoiceStatus::Open)
        ->and($issued->payment())->toBeNull()
        ->and($issued->dueOn()->format('Y-m-d'))->toBe('2027-05-06')
        ->and([$issued->reversedPayment()?->reason, $issued->reversedPayment()?->paymentId->value])->toBe(['Pix devolvido', '01936e00-0000-7000-8000-000000000001'])
        ->and($issued->blocksOn($day('2027-05-20')))->toBeTrue();
});

test('RN-ASS-054: only an open invoice is cancelled, and a cancelled one takes nothing else', function () use ($invoice, $payment, $day): void {
    $paid = $invoice();
    $paid->pay($payment(19990, '2027-05-03', '2027-05-03'));
    $cancelled = $invoice();
    $cancelled->cancel('Cortesia', $day('2027-05-04'));
    $note = new FiscalNote(new FreeText('1', 60), $day('2027-05-02'), null, null);

    expect(Violated::error(fn () => $paid->cancel('x', $day('2027-05-04')))->errorCode)->toBe('INVOICE_NOT_OPEN')
        ->and([$cancelled->status(), $cancelled->cancelledOn()?->format('Y-m-d'), $cancelled->cancellationReason()])->toBe([InvoiceStatus::Cancelled, '2027-05-04', 'Cortesia'])
        ->and(Violated::error(fn () => $cancelled->pay($payment(19990, '2027-05-03', '2027-05-03')))->errorCode)->toBe('INVOICE_NOT_OPEN')
        ->and(Violated::error(fn () => $cancelled->registerFiscalNote($note))->errorCode)->toBe('INVOICE_CANCELLED');
});

test('RN-ASS-061: an invoice blocks from the 11th day until the day its payment is recorded', function () use ($invoice, $payment, $day): void {
    $open = $invoice();
    $late = $invoice();
    // Paid on 10/05 at the bank, but recorded only on 20/05.
    $late->pay($payment(19990, '2027-05-10', '2027-05-20'));
    $cancelled = $invoice();
    $cancelled->cancel('x', $day('2027-05-20'));

    expect([$open->blocksOn($day('2027-05-16')), $open->blocksOn($day('2027-05-17'))])->toBe([false, true]);

    foreach ([$late, $cancelled] as $settled) {
        expect([$settled->blocksOn($day('2027-05-16')), $settled->blocksOn($day('2027-05-19')), $settled->blocksOn($day('2027-05-20'))])->toBe([false, true, false]);
    }
});

test('RN-ASS-057: the kind of a fiscal file is known by its first bytes', function (FiscalFileKind $kind, string $head, bool $matches): void {
    expect($kind->matches($head))->toBe($matches);
})->with([
    [FiscalFileKind::Pdf, '%PDF-1.7', true],
    [FiscalFileKind::Pdf, ' %PDF-1.7', false],
    [FiscalFileKind::Pdf, '<?xml version="1.0"?>', false],
    [FiscalFileKind::Xml, '<?xml version="1.0"?>', true],
    [FiscalFileKind::Xml, "\xEF\xBB\xBF<?xml version=\"1.0\"?>", true],
    [FiscalFileKind::Xml, "\n  <CompNfse xmlns=\"x\">", true],
    [FiscalFileKind::Xml, '<html><script>', false],
    [FiscalFileKind::Xml, '<!DOCTYPE html>', false],
    [FiscalFileKind::Xml, '<SVG onload=x>', false],
    [FiscalFileKind::Xml, '%PDF-1.7', false],
    [FiscalFileKind::Xml, 'nota <a>', false],
    [FiscalFileKind::Xml, '', false],
]);

test('RN-ASS-052: the instructions of payment keep their lines, up to 2,000 characters', function (): void {
    $code = fn (string $text): string => Violated::error(fn () => new PaymentInstructions($text))->errorCode;

    expect((new PaymentInstructions("  PIX: financeiro@odontoapp.example\r\nBanco 000 \n"))->text)->toBe("PIX: financeiro@odontoapp.example\nBanco 000")
        ->and(mb_strlen((new PaymentInstructions(str_repeat('é', 2000)))->text))->toBe(2000)
        ->and([$code(" \r\n "), $code(str_repeat('é', 2001))])->toBe(['PAYMENT_INSTRUCTIONS_REQUIRED', 'PAYMENT_INSTRUCTIONS_TOO_LONG']);
});
