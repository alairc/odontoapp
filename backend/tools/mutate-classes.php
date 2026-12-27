<?php

declare(strict_types=1);

/*
 * Classes for `make mutate-changed` (D-089). Reads changed paths from stdin, one per
 * line and relative to backend/, and prints, separated by commas:
 *   - the changed classes that `make mutate` would mutate (declared in mutates());
 *   - the classes declared in mutates() by the changed tests.
 *
 * Usage: git diff --name-only … | php tools/mutate-classes.php [backend-dir]
 */

require __DIR__.'/../vendor/autoload.php';

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

$root = rtrim($argv[1] ?? dirname(__DIR__), '/');

/** @return list<Node> */
function parsed(string $file): array
{
    $nodes = (new ParserFactory)->createForHostVersion()->parse((string) file_get_contents($file)) ?? [];

    return array_values((new NodeTraverser(new NameResolver))->traverse($nodes));
}

/** @return list<string> the classes of every mutates() call of a test */
function declaredIn(string $file): array
{
    $finder = new NodeFinder;
    $classes = [];

    foreach ($finder->findInstanceOf(parsed($file), Node\Expr\FuncCall::class) as $call) {
        if (! $call->name instanceof Node\Name || $call->name->getLast() !== 'mutates') {
            continue;
        }

        foreach ($finder->findInstanceOf($call->args, Node\Expr\ClassConstFetch::class) as $fetch) {
            if ($fetch->class instanceof Node\Name) {
                $classes[] = $fetch->class->toString();
            }
        }
    }

    return $classes;
}

/** @return list<string> */
function classesOf(string $file): array
{
    $classes = [];

    foreach ((new NodeFinder)->findInstanceOf(parsed($file), Node\Stmt\ClassLike::class) as $node) {
        // The plugin mutates classes and traits; an anonymous class has no name.
        if (($node instanceof Node\Stmt\Class_ || $node instanceof Node\Stmt\Trait_) && $node->namespacedName !== null) {
            $classes[] = $node->namespacedName->toString();
        }
    }

    return $classes;
}

/** The plugin compares prefixes: mutates(Plan::class) also mutates PlanItem, in the same namespace. */
function isMutatedBy(string $class, string $declared): bool
{
    $split = static fn (string $name): array => [substr($name, 0, (int) strrpos($name, '\\')), substr((string) strrchr('\\'.$name, '\\'), 1)];
    [$namespace, $short] = $split($class);
    [$declaredNamespace, $declaredShort] = $split($declared);

    return str_starts_with($namespace, $declaredNamespace) && str_starts_with($short, $declaredShort);
}

$changed = array_values(array_filter(array_map(trim(...), explode("\n", (string) stream_get_contents(STDIN)))));
$declared = [];
$selected = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/tests', FilesystemIterator::SKIP_DOTS)) as $file) {
    if (! str_ends_with($file->getFilename(), 'Test.php')) {
        continue;
    }

    $classes = declaredIn($file->getPathname());
    $declared = [...$declared, ...$classes];

    if (in_array(substr($file->getPathname(), strlen($root) + 1), $changed, true)) {
        $selected = [...$selected, ...$classes];
    }
}

foreach ($changed as $path) {
    // A removed file has nothing left to mutate.
    if (preg_match('#^(src|app)/.+\.php$#D', $path) !== 1 || ! is_file($root.'/'.$path)) {
        continue;
    }

    foreach (classesOf($root.'/'.$path) as $class) {
        if (array_any($declared, static fn (string $name): bool => isMutatedBy($class, $name))) {
            $selected[] = $class;
        }
    }
}

$selected = array_values(array_unique($selected));
sort($selected);
echo implode(',', $selected);
