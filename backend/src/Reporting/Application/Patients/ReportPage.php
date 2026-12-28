<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Patients;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A page of a report on screen: 50 lines (RN-REL-010).
 *
 * @phpstan-type PageMeta array{page: int, per_page: int, pages: int}
 */
final readonly class ReportPage
{
    public const int SIZE = 50;

    public int $offset;

    /**
     * @throws DomainException PAGE_INVALID
     */
    public function __construct(public int $number)
    {
        if ($number < 1) {
            throw DomainException::businessRule('PAGE_INVALID', 'Página inválida.');
        }

        $this->offset = ($number - 1) * self::SIZE;
    }

    /**
     * @template T
     *
     * @param  list<T>  $lines
     * @return list<T>
     */
    public function of(array $lines): array
    {
        return array_slice($lines, $this->offset, self::SIZE);
    }

    /**
     * @return PageMeta
     */
    public function meta(int $lines): array
    {
        return ['page' => $this->number, 'per_page' => self::SIZE, 'pages' => (int) ceil($lines / self::SIZE)];
    }
}
