<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\TreatmentPlans\Domain\Plans\Face;
use OdontoApp\TreatmentPlans\Domain\Plans\Region;

/**
 * Where a plan item is done, optional and structured (RN-PLA-013, D-023):
 * teeth by the FDI numbering (11–18, 21–28, 31–38, 41–48 permanent; 51–55,
 * 61–65, 71–75, 81–85 deciduous), each with optional faces, or one region.
 * Teeth and a region do not go together, and faces need a tooth. Anything
 * else is TOOTH_INVALID, under the field it came in.
 */
final readonly class ToothSelection
{
    /**
     * @param  list<int>  $teeth  ascending, without repeats
     * @param  list<Face>  $faces  in the order of the Face cases, without repeats
     */
    private function __construct(
        public array $teeth,
        public ?Region $region,
        public array $faces,
    ) {}

    public static function none(): self
    {
        return new self([], null, []);
    }

    /**
     * @param  list<mixed>  $teeth
     * @param  list<mixed>  $faces
     *
     * @throws DomainException TOOTH_INVALID, with every broken field
     */
    public static function of(array $teeth, ?string $region, array $faces): self
    {
        $violations = [];
        $numbers = [];

        foreach ($teeth as $tooth) {
            if (! is_int($tooth) || ! self::isTooth($tooth)) {
                $violations[] = new Violation('TOOTH_INVALID', 'Dente inválido: use a numeração FDI (11 a 48 ou 51 a 85).', 'teeth');

                break;
            }

            $numbers[$tooth] = $tooth;
        }

        $place = $region === null ? null : Region::tryFrom($region);

        if ($region !== null && $place === null) {
            $violations[] = new Violation('TOOTH_INVALID', 'Região inválida.', 'region');
        }

        if ($teeth !== [] && $region !== null) {
            $violations[] = new Violation('TOOTH_INVALID', 'Escolha dentes ou uma região, não os dois.', 'region');
        }

        $chosen = [];

        foreach ($faces as $face) {
            $value = is_string($face) ? Face::fromInput($face) : null;

            if ($value === null) {
                $violations[] = new Violation('TOOTH_INVALID', 'Face inválida: use M, D, O/I, V ou L/P.', 'faces');

                break;
            }

            $chosen[$value->value] = $value;
        }

        if ($faces !== [] && $teeth === []) {
            $violations[] = new Violation('TOOTH_INVALID', 'Face só se marca com dente.', 'faces');
        }

        if ($violations !== []) {
            throw DomainException::businessRule('TOOTH_INVALID', 'Dente, região ou face inválidos.', ...$violations);
        }

        ksort($numbers);

        return new self(
            array_values($numbers),
            $place,
            array_values(array_filter(Face::cases(), static fn (Face $face): bool => isset($chosen[$face->value]))),
        );
    }

    public static function isTooth(int $tooth): bool
    {
        $quadrant = intdiv($tooth, 10);
        $position = $tooth % 10;

        return ($quadrant >= 1 && $quadrant <= 4 && $position >= 1 && $position <= 8)
            || ($quadrant >= 5 && $quadrant <= 8 && $position >= 1 && $position <= 5);
    }

    public function isNone(): bool
    {
        return $this->teeth === [] && $this->region === null;
    }

    /** @return list<string> */
    public function faceCodes(): array
    {
        return array_map(static fn (Face $face): string => $face->value, $this->faces);
    }
}
