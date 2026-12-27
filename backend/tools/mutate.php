<?php

declare(strict_types=1);

/*
 * Parallel mutation run (D-089): `pest --mutate --parallel` on N processes, each with
 * its own database (scripts/test-databases.sh).
 *
 * Two traps of the plugin are closed here:
 *   - `--processes=N` reaches the mutant processes, which do not know it. They die at
 *     once and count as killed mutants. The run is pinned to N CPUs instead: ParaTest
 *     and the plugin use as many processes as the CPUs they may use.
 *   - any other failure of a mutant process that is not the mutation (an unknown option, a
 *     missing database) also counts as a kill. So, before the run, a probe starts one
 *     mutant that changes nothing in each process, with the same options. It has to pass.
 *
 * Usage: php tools/mutate.php <processes> [pest options]
 */

require __DIR__.'/../vendor/autoload.php';

use Pest\Mutate\Support\Configuration\CliConfiguration;
use Symfony\Component\Process\Process;

const PROBE_TEST = 'tests/Integration/Shared/SharedSchemaTest.php';
const PROBE_SOURCE = 'src/Shared/Domain/ValueObject/Cnpj.php';

chdir(dirname(__DIR__));

/** @var list<string> $arguments */
$arguments = array_slice($_SERVER['argv'], 1);
$processes = (int) ($arguments[0] ?? 0);
$options = array_slice($arguments, 1);

if ($processes < 1) {
    fwrite(STDERR, "uso: php tools/mutate.php <processos> [opções do pest]\n");
    exit(2);
}

$cpus = pcntl_getcpuaffinity();

if ($cpus === false || ! pcntl_setcpuaffinity(null, array_slice($cpus, 0, $processes))) {
    fwrite(STDERR, "mutate: não consegui limitar a rodada a {$processes} processadores\n");
    exit(1);
}

$processes = min($processes, count($cpus));

// What the plugin hands to each mutant: the options it does not take for itself.
$mutantOptions = (new CliConfiguration)->fromArguments(['vendor/bin/pest', '--parallel', ...$options]);
$source = (string) realpath(PROBE_SOURCE);
$probes = [];

foreach (range(1, $processes) as $token) {
    $probes[$token] = new Process(
        [...$mutantOptions, PROBE_TEST, '--bail', '--filter=SharedSchemaTest'],
        env: [
            'PEST_MUTATION_TESTING' => $source,
            'PEST_MUTATION_FILE' => $source,
            'PARATEST' => '1',
            'TEST_TOKEN' => (string) $token,
            'UNIQUE_TEST_TOKEN' => $token.'_probe',
            'LARAVEL_PARALLEL_TESTING' => '1',
        ],
        timeout: 300,
    );
    $probes[$token]->start();
}

$broken = false;

foreach ($probes as $token => $probe) {
    if ($probe->wait() !== 0) {
        $broken = true;
        fwrite(STDERR, "mutate: o processo {$token} falha sem mutação nenhuma:\n".$probe->getOutput().$probe->getErrorOutput()."\n");
    }
}

if ($broken) {
    fwrite(STDERR, "mutate: rodada cancelada, porque todo mutante contaria como morto\n");
    exit(1);
}

echo "mutate: {$processes} processos conferidos\n";

// Read by tests/Pest.php, for the time limit of each mutant.
putenv("MUTATE_PROCESSES={$processes}");

pcntl_exec(PHP_BINARY, ['-d', 'memory_limit=1G', 'vendor/bin/pest', '--mutate', '--parallel', ...$options]);
fwrite(STDERR, "mutate: não consegui iniciar o Pest\n");
exit(1);
