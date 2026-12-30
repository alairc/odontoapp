<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use OdontoApp\Backoffice\Application\Session\GetCurrentOperator;

/** Home of the backoffice: who is logged in, and the way to the accounts and the plans. */
final class Home extends Page
{
    protected static ?string $slug = '/';

    protected static ?string $navigationLabel = 'Início';

    public string $operatorName = '';

    public int $recoveryCodesLeft = 0;

    public function mount(GetCurrentOperator $current): void
    {
        $operator = $current->handle();
        $this->operatorName = $operator === null ? '' : $operator->name;
        $this->recoveryCodesLeft = $operator === null ? 0 : $operator->recoveryCodesLeft;
    }

    public function getTitle(): string
    {
        return 'Início';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Text::make("Olá, {$this->operatorName}."),
            Text::make("Códigos de recuperação ainda não usados: {$this->recoveryCodesLeft}."),
            Text::make('Para criar, buscar e editar contas, use o menu Contas.'),
            Text::make('Preços e limites ficam no menu Planos.'),
        ]);
    }
}
