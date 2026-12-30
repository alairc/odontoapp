<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Plans;

use OdontoApp\Backoffice\Application\Plans\PlanChangeReview;
use OdontoApp\Subscriptions\Contracts\Accounts\ExceededLimit;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChangeSide;

/** How the backoffice shows a request to change plans, in pt-BR. */
final class PlanChangeView
{
    public const array STATUSES = ['open' => 'Em aberto', 'confirmed' => 'Confirmado', 'rejected' => 'Recusado', 'replaced' => 'Trocado por outro'];

    private const array COLORS = ['open' => 'warning', 'confirmed' => 'success', 'rejected' => 'danger', 'replaced' => 'gray'];

    public static function status(string $status): string
    {
        return self::STATUSES[$status] ?? $status;
    }

    public static function color(string $status): string
    {
        return self::COLORS[$status] ?? 'gray';
    }

    /** "Essencial, versão 1 · R$ 199,90 por mês · Dentistas: 2 · Usuários: 5 · Exames: 20 GB" */
    public static function side(PlanChangeSide $side): string
    {
        return "{$side->planName}, versão {$side->planVersion} · ".PlanView::price($side->priceCents, $side->billingPeriod).' · '.PlanView::limits($side->maxProfessionals, $side->maxUsers, $side->maxExamStorageGb);
    }

    /** @return list<string> one line for each limit below the use (RN-ASS-011) */
    public static function warnings(PlanChangeReview $review): array
    {
        return array_map(static function (ExceededLimit $exceeded) use ($review): string {
            if ($exceeded->limit === ExceededLimit::EXAM_STORAGE) {
                return 'Exames: usa '.self::gigabytes($exceeded->used).' e o plano pedido permite '.self::gigabytes($exceeded->max).' (uso em '.$review->request->requestedAt->format('d/m/Y').', dia do pedido).';
            }

            return ($exceeded->limit === ExceededLimit::PROFESSIONALS ? 'Dentistas' : 'Usuários').": usa {$exceeded->used} e o plano pedido permite {$exceeded->max}.";
        }, $review->exceeded);
    }

    /** One decimal, rounded up so a use above the limit never reads as equal to it. */
    private static function gigabytes(int $bytes): string
    {
        $tenths = intdiv($bytes * 10 + 1024 ** 3 - 1, 1024 ** 3);

        return number_format(intdiv($tenths, 10), 0, ',', '.').($tenths % 10 === 0 ? '' : ','.$tenths % 10).' GB';
    }
}
