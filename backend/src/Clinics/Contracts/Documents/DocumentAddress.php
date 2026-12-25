<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Documents;

/** The commercial address of the clinic, as a document prints it (RN-PRO-044). */
final readonly class DocumentAddress
{
    public function __construct(
        public string $street,
        public string $number,
        public ?string $complement,
        public string $district,
        public string $city,
        public string $state,
        public string $cep,
    ) {}

    /** "Rua das Flores, 120, sala 3 - Centro - Curitiba/PR - CEP 80010-000". */
    public function line(): string
    {
        $street = $this->street.', '.$this->number.($this->complement === null ? '' : ', '.$this->complement);

        return "{$street} - {$this->district} - {$this->city}/{$this->state} - CEP {$this->cep}";
    }
}
