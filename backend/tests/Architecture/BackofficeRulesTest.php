<?php

declare(strict_types=1);

use OdontoApp\Backoffice\Application\Operators\CreateOperator;
use OdontoApp\Backoffice\Application\Operators\DeactivateOperator;
use OdontoApp\Backoffice\Application\Operators\ResetOperatorPassword;
use OdontoApp\Backoffice\Application\Operators\ResetOperatorSecondFactor;
use Tests\Architecture\Support\Codebase;

/*
 * ADR-0016, Conformidade: the screens of the backoffice are thin (no Eloquent,
 * no DB, no persistence), the module never touches the modules with patient
 * data, and operators are managed only by command (CA-BKO-007).
 */

arch('ADR-0016: the Filament screens use no Eloquent, no DB and no persistence')
    ->expect('OdontoApp\Backoffice\Interfaces\Filament')
    ->not->toUse([
        'Illuminate\Database',
        'Illuminate\Support\Facades\DB',
        'Filament\Resources',
        'OdontoApp\Backoffice\Infrastructure\Persistence',
    ]);

arch('ADR-0016, CA-BKO-008: the backoffice never reaches the modules with patient data, not even their Contracts')
    ->expect('OdontoApp\Backoffice')
    ->not->toUse([
        'OdontoApp\Patients',
        'OdontoApp\ClinicalRecords',
        'OdontoApp\Scheduling',
        'OdontoApp\TreatmentPlans',
        'OdontoApp\Receivables',
    ]);

test('RN-BKO-008: operators are created, deactivated and reset only by the console commands (CA-BKO-007)', function (): void {
    $useCases = [CreateOperator::class, DeactivateOperator::class, ResetOperatorPassword::class, ResetOperatorSecondFactor::class];
    $callers = [];

    foreach (Codebase::applicationCode() as $file) {
        $source = (string) file_get_contents(Codebase::root().'/'.$file);

        foreach ($useCases as $useCase) {
            $short = substr($useCase, strrpos($useCase, '\\') + 1);

            if (str_contains($source, $useCase) && ! str_contains($file, '/Application/Operators/')) {
                $callers[] = "{$file} → {$short}";
            }
        }
    }

    expect($callers)->toEqualCanonicalizing([
        'src/Backoffice/Interfaces/Console/OperatorCommand.php → CreateOperator',
        'src/Backoffice/Interfaces/Console/OperatorCommand.php → DeactivateOperator',
        'src/Backoffice/Interfaces/Console/OperatorCommand.php → ResetOperatorPassword',
        'src/Backoffice/Interfaces/Console/ResetSecondFactorCommand.php → ResetOperatorSecondFactor',
    ]);
});
