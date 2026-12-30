<?php

declare(strict_types=1);

namespace Tests\Support\Reporting;

use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use Tests\Support\Catalog\CatalogInput;
use Tests\TestCase;

/**
 * Plans and payments of Clínica Sorriso Vivo for the financial numbers, made
 * through the API by who the test acts as, seen on 2026-12-27.
 *
 * Five plans approved on 2026-11-25. Maria's: A, Mariana, R$ 300,00 on 11-27,
 * 12-27 and 01-27, with R$ 60,00 of the first paid; C, Mariana, R$ 300,00 on
 * 12-20 and 01-20, with a reversed payment; E, Juliana, R$ 300,00 on 12-15,
 * paid, then cancelled with R$ 100,00 given back on 12-26. Rui's, of Juliana:
 * B, R$ 150,00 as a down payment; D, R$ 150,00 on 01-03 and 02-03, with
 * R$ 10,00 of the second paid.
 */
final class FinancialScenario
{
    /**
     * @return array<string, string> letter of the plan => id
     */
    public static function run(TestCase $test, FrozenClock $clock, Uuid $clinic, Uuid $maria, Uuid $rui, Uuid $mariana, Uuid $juliana): array
    {
        $clock->setTo('2026-11-25 09:00:00');
        $group = CatalogInput::group($clinic, 'Dentística');
        $particular = CatalogInput::particular($clinic);
        $procedures = [];

        foreach (['Clareamento' => 30000, 'Restauração em resina' => 15000] as $name => $cents) {
            $procedures[$cents] = CatalogInput::procedure($clinic, $group, $name);
            CatalogInput::price($clinic, $particular, $procedures[$cents], $cents);
        }

        $approve = function (Uuid $patient, Uuid $responsible, int $cents, array $approval) use ($procedures, $test): array {
            $plan = $test->postJson("/api/v1/patients/{$patient->value}/treatment-plans", ['items' => [['procedure_id' => $procedures[$cents]->value]], 'responsible_id' => $responsible->value])->assertCreated()->json('data');

            return $test->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => $plan['version'], 'payment_method' => 'pix', ...$approval])->assertOk()->json('data');
        };
        $a = $approve($mariana, $maria, 30000, ['installments_count' => 3, 'first_due_date' => '2026-11-27']);
        $b = $approve($juliana, $rui, 15000, ['installments_count' => 1, 'down_payment' => true]);
        $c = $approve($mariana, $maria, 30000, ['installments_count' => 2, 'first_due_date' => '2026-12-20']);
        $d = $approve($juliana, $rui, 15000, ['installments_count' => 2, 'first_due_date' => '2027-01-03']);
        $e = $approve($juliana, $maria, 30000, ['installments_count' => 1, 'first_due_date' => '2026-12-15']);
        app(OutboxRelay::class)->relay(100);
        $clock->setTo('2026-12-27 10:00:00');

        $installments = static fn (array $plan): array => $test->getJson("/api/v1/treatment-plans/{$plan['id']}/installments")->assertOk()->json('data.installments');
        $pay = static fn (array $plan, int $number, int $cents, string $on) => $test->postJson(
            "/api/v1/treatment-plans/{$plan['id']}/installments/{$installments($plan)[$number - 1]['id']}/payments",
            ['paid_on' => $on, 'payment_method' => 'pix', 'amount_cents' => $cents],
        )->assertCreated();
        $pay($a, 1, 4000, '2026-11-28');
        $pay($a, 1, 2000, '2026-12-01');
        $pay($c, 1, 5000, '2026-12-21');
        $test->postJson("/api/v1/treatment-plans/{$c['id']}/payments/{$installments($c)[0]['payments'][0]['id']}/reversal", ['reason' => 'Pix devolvido.'])->assertOk();
        $pay($d, 2, 1000, '2026-12-27');
        $pay($e, 1, 30000, '2026-12-15');
        $test->postJson("/api/v1/treatment-plans/{$e['id']}/cancellation", [
            'version' => $e['version'], 'reason' => 'Paciente desistiu.', 'refund_cents' => 10000, 'refunded_on' => '2026-12-26',
            'refund_method' => 'pix', 'retained_cents' => 20000, 'retention_reason' => 'Material já comprado.',
        ])->assertOk();
        app(OutboxRelay::class)->relay(100);

        return ['A' => $a['id'], 'B' => $b['id'], 'C' => $c['id'], 'D' => $d['id'], 'E' => $e['id']];
    }
}
