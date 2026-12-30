<?php

declare(strict_types=1);

use OdontoApp\Backoffice\Application\Operators\CreateOperator;
use OdontoApp\Backoffice\Application\Operators\DeactivateOperator;
use OdontoApp\Backoffice\Application\Operators\ResetOperatorPassword;
use OdontoApp\Backoffice\Application\Operators\ResetOperatorSecondFactor;
use OdontoApp\Backoffice\Infrastructure\Persistence\BackofficeConnection;
use OdontoApp\Backoffice\Interfaces\Http\Middleware\GuardBackofficeHost;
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

/**
 * What the Backoffice imports from the other modules, as "file → class", outside the allowlist.
 *
 * @param  list<string>  $files
 * @return list<string>
 */
$outsideAllowlist = static function (array $files, string $root): array {
    $allowed = ['OdontoApp\Backoffice\\', 'OdontoApp\Shared\\', 'OdontoApp\Clinics\Contracts\Accounts\\', 'OdontoApp\IdentityAccess\Contracts\Accounts\\', 'OdontoApp\Subscriptions\Contracts\Accounts\\'];
    $found = [];

    foreach ($files as $file) {
        preg_match_all('/^use\s+(OdontoApp\\\\[A-Za-z0-9_\\\\]+)/m', (string) file_get_contents($root.'/'.$file), $matches);

        foreach ($matches[1] as $class) {
            $ok = array_filter($allowed, static fn (string $prefix): bool => str_starts_with($class, $prefix));

            if ($ok === []) {
                $found[] = "{$file} → {$class}";
            }
        }
    }

    return $found;
};

test('CA-BKO-008: the backoffice reaches the other modules only through Contracts\Accounts of Clinics, IdentityAccess and Subscriptions', function () use ($outsideAllowlist): void {
    $files = Codebase::scanner()->files(['src/Backoffice']);

    expect($files)->not->toBe([])
        ->and($outsideAllowlist($files, Codebase::root()))->toBe([]);
});

test('CA-BKO-008: an import of a module outside the allowlist is reported (self-test)', function () use ($outsideAllowlist): void {
    $dir = sys_get_temp_dir().'/bko-allowlist-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir.'/Bad.php', "<?php\nuse OdontoApp\\Clinics\\Domain\\Clinic;\nuse OdontoApp\\Clinics\\Contracts\\Accounts\\ClinicAccounts;\nuse OdontoApp\\IdentityAccess\\Contracts\\Authorization\\Authorizer;\n");

    try {
        expect($outsideAllowlist(['Bad.php'], $dir))->toBe([
            'Bad.php → OdontoApp\Clinics\Domain\Clinic',
            'Bad.php → OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer',
        ]);
    } finally {
        unlink($dir.'/Bad.php');
        rmdir($dir);
    }
});

test('T-099: the host guard switches to the same connection the backoffice persistence uses', function (): void {
    expect(GuardBackofficeHost::CONNECTION)->toBe(BackofficeConnection::NAME);
});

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
