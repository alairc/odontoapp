<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Accounts;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularData;

/**
 * The fields of an account on the backoffice screens (RN-BKO-020, RN-BKO-022)
 * and their translation to the data of the Contracts. The validation is the
 * modules' own, every broken field at once (RN-GER-008): the screen only marks
 * the required fields and maps each violation to its field.
 *
 * The state, under "data": contractor_type, legal_name, document,
 * municipal_registration; trade_name, commercial_phone, invoice_email,
 * time_zone, fiscal_address.*, same_address, commercial_address.*; titular.*.
 */
final class AccountForm
{
    public const array CONTRACTOR_TYPES = ['company' => 'Pessoa jurídica (CNPJ)', 'individual' => 'Pessoa física (CPF)'];

    public const array KINDS = ['professional' => 'Profissional', 'collaborator' => 'Colaborador'];

    public const array AGENDA_COLORS = [
        'dark_green' => 'Verde-escuro',
        'green' => 'Verde',
        'blue' => 'Azul',
        'yellow' => 'Amarelo',
        'red' => 'Vermelho',
        'gray' => 'Cinza',
    ];

    public const array TIME_ZONES = [
        'America/Sao_Paulo' => 'Brasília (America/Sao_Paulo)',
        'America/Noronha' => 'Fernando de Noronha (America/Noronha)',
        'America/Manaus' => 'Amazonas (America/Manaus)',
        'America/Cuiaba' => 'Mato Grosso (America/Cuiaba)',
        'America/Campo_Grande' => 'Mato Grosso do Sul (America/Campo_Grande)',
        'America/Porto_Velho' => 'Rondônia (America/Porto_Velho)',
        'America/Boa_Vista' => 'Roraima (America/Boa_Vista)',
        'America/Rio_Branco' => 'Acre (America/Rio_Branco)',
        'America/Belem' => 'Pará e Amapá (America/Belem)',
        'America/Fortaleza' => 'Nordeste (America/Fortaleza)',
        'America/Recife' => 'Pernambuco (America/Recife)',
        'America/Bahia' => 'Bahia (America/Bahia)',
        'America/Araguaina' => 'Tocantins (America/Araguaina)',
        'America/Maceio' => 'Alagoas e Sergipe (America/Maceio)',
    ];

    private const array ADDRESS_FIELDS = ['cep', 'street', 'number', 'complement', 'district', 'city', 'state'];

    public static function contractorSection(): Section
    {
        return Section::make('Contratante')
            ->description('Quem assina a assinatura e recebe a nota fiscal.')
            ->columns(2)
            ->schema([
                Select::make('contractor_type')->label('Tipo')->options(self::CONTRACTOR_TYPES)->markAsRequired()->live(),
                TextInput::make('document')
                    ->label(static fn (Get $get): string => $get('contractor_type') === 'individual' ? 'CPF' : 'CNPJ')
                    ->markAsRequired(),
                TextInput::make('legal_name')
                    ->label(static fn (Get $get): string => $get('contractor_type') === 'individual' ? 'Nome completo' : 'Razão social')
                    ->markAsRequired()->columnSpanFull(),
                TextInput::make('municipal_registration')->label('Inscrição municipal')
                    ->helperText('Obrigatória para pessoa jurídica.'),
            ]);
    }

    /** @return list<Section> */
    public static function profileSections(): array
    {
        return [
            Section::make('Perfil')
                ->columns(2)
                ->schema([
                    TextInput::make('trade_name')->label('Nome fantasia')->markAsRequired()
                        ->helperText('O nome que a clínica e os pacientes veem.'),
                    TextInput::make('commercial_phone')->label('Telefone comercial')->type('tel')->markAsRequired(),
                    TextInput::make('invoice_email')->label('E-mail para nota fiscal')->type('email')->markAsRequired()
                        ->helperText('Na conta nova, em branco usa o e-mail do titular.'),
                    Select::make('time_zone')->label('Fuso horário')->options(self::TIME_ZONES)->markAsRequired(),
                ]),
            Section::make('Endereço fiscal')->columns(3)->schema(self::addressFields('fiscal_address')),
            Section::make('Endereço comercial')
                ->columns(3)
                ->schema([
                    Toggle::make('same_address')->label('Igual ao endereço fiscal')->live()->columnSpanFull(),
                    Grid::make(3)
                        ->schema(self::addressFields('commercial_address'))
                        ->columnSpanFull()
                        ->hidden(static fn (Get $get): bool => (bool) $get('same_address')),
                ]),
        ];
    }

    public static function titularSection(string $statePath = 'titular'): Section
    {
        return Section::make('Titular')
            ->description('Recebe por e-mail o convite para criar a senha. O link vale 72 horas.')
            ->statePath($statePath)
            ->columns(2)
            ->schema(self::titularFields());
    }

    /** @return list<TextInput|Select> */
    public static function titularFields(): array
    {
        return [
            TextInput::make('name')->label('Nome')->markAsRequired(),
            TextInput::make('email')->label('E-mail')->type('email')->markAsRequired(),
            ...self::titularProfileFields(),
        ];
    }

    /** @return list<TextInput|Select> what the site does not ask about the titular */
    public static function titularProfileFields(): array
    {
        return [
            Select::make('kind')->label('Tipo')->options(self::KINDS)->markAsRequired()->live(),
            Select::make('agenda_color')->label('Cor da agenda')->options(self::AGENDA_COLORS)
                ->visible(static fn (Get $get): bool => $get('kind') === 'professional'),
            TextInput::make('cro_number')->label('Número do CRO')
                ->visible(static fn (Get $get): bool => $get('kind') === 'professional'),
            TextInput::make('cro_state')->label('UF do CRO')
                ->visible(static fn (Get $get): bool => $get('kind') === 'professional'),
        ];
    }

    /** @return list<TextInput> */
    private static function addressFields(string $prefix): array
    {
        return [
            TextInput::make("{$prefix}.cep")->label('CEP')->markAsRequired(),
            TextInput::make("{$prefix}.street")->label('Logradouro')->markAsRequired()->columnSpan(2),
            TextInput::make("{$prefix}.number")->label('Número')->markAsRequired(),
            TextInput::make("{$prefix}.complement")->label('Complemento'),
            TextInput::make("{$prefix}.district")->label('Bairro')->markAsRequired(),
            TextInput::make("{$prefix}.city")->label('Cidade')->markAsRequired()->columnSpan(2),
            TextInput::make("{$prefix}.state")->label('UF')->markAsRequired(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function contractor(array $data): ContractorData
    {
        return new ContractorData(
            self::text($data, 'contractor_type'),
            self::text($data, 'legal_name'),
            self::text($data, 'document'),
            self::nullable($data, 'municipal_registration'),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function profile(array $data): ProfileData
    {
        $fiscal = self::address($data, 'fiscal_address');

        return new ProfileData(
            self::text($data, 'trade_name'),
            self::text($data, 'commercial_phone'),
            $fiscal,
            ($data['same_address'] ?? false) ? $fiscal : self::address($data, 'commercial_address'),
            self::text($data, 'invoice_email'),
            self::nullable($data, 'time_zone'),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function titular(array $data): TitularData
    {
        $professional = ($data['kind'] ?? null) === 'professional';

        return new TitularData(
            self::text($data, 'email'),
            self::text($data, 'name'),
            self::text($data, 'kind'),
            $professional ? self::nullable($data, 'agenda_color') : null,
            $professional ? self::nullable($data, 'cro_number') : null,
            $professional ? self::nullable($data, 'cro_state') : null,
        );
    }

    /**
     * The state of the form for an account that exists.
     *
     * @return array<string, mixed>
     */
    public static function fill(ContractorData $contractor, ProfileData $profile): array
    {
        return [
            'contractor_type' => $contractor->type,
            'legal_name' => $contractor->legalName,
            'document' => $contractor->document,
            'municipal_registration' => $contractor->municipalRegistration,
            'trade_name' => $profile->tradeName,
            'commercial_phone' => $profile->commercialPhone,
            'invoice_email' => $profile->invoiceEmail,
            'time_zone' => $profile->timeZone,
            'fiscal_address' => $profile->fiscalAddress,
            'same_address' => $profile->fiscalAddress === $profile->commercialAddress,
            'commercial_address' => $profile->commercialAddress,
        ];
    }

    /**
     * Field of the violation => field of the form, for ShowsDomainErrors.
     *
     * @return array<string, string>
     */
    public static function errorFields(string $statePath = 'data', bool $sameAddress = false, string $titularPath = 'titular'): array
    {
        $fields = [];

        foreach (['contractor_type', 'legal_name', 'document', 'municipal_registration', 'trade_name', 'commercial_phone', 'invoice_email', 'time_zone'] as $field) {
            $fields[$field] = "{$statePath}.{$field}";
        }

        foreach (['fiscal_address', 'commercial_address'] as $address) {
            $target = $address === 'commercial_address' && $sameAddress ? 'fiscal_address' : $address;
            $fields[$address] = "{$statePath}.{$target}.cep";

            foreach (self::ADDRESS_FIELDS as $part) {
                $fields["{$address}.{$part}"] = "{$statePath}.{$target}.{$part}";
            }
        }

        foreach (['name', 'email', 'kind', 'agenda_color', 'cro_number', 'cro_state'] as $field) {
            $fields[$field] = $titularPath === '' ? "{$statePath}.{$field}" : "{$statePath}.{$titularPath}.{$field}";
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}
     */
    private static function address(array $data, string $key): array
    {
        $address = is_array($data[$key] ?? null) ? $data[$key] : [];

        return [
            'cep' => self::text($address, 'cep'),
            'street' => self::text($address, 'street'),
            'number' => self::text($address, 'number'),
            'complement' => self::nullable($address, 'complement'),
            'district' => self::text($address, 'district'),
            'city' => self::text($address, 'city'),
            'state' => self::text($address, 'state'),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function text(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function nullable(array $data, string $key): ?string
    {
        $value = trim(self::text($data, $key));

        return $value === '' ? null : $value;
    }
}
