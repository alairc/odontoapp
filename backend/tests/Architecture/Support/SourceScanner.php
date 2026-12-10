<?php

declare(strict_types=1);

namespace Tests\Architecture\Support;

use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Token-based search over PHP sources, for rules that Pest's arch() cannot express:
 * function calls in files without classes (routes, config, migrations), raw SQL
 * arguments, string literals. Uses PHP's own tokenizer, so comments and strings
 * never produce false calls.
 *
 * Every finder returns "path:line  detail" strings: an empty list means no violation.
 */
final class SourceScanner
{
    private const array SKIPPED = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG, T_INLINE_HTML];

    private const array NAME_TOKENS = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];

    /** @var array<string, list<PhpToken>> */
    private array $cache = [];

    public function __construct(private readonly string $root) {}

    /**
     * PHP files under the given paths (relative to the backend root), recursively.
     *
     * @param  list<string>  $paths  directories or files
     * @param  list<string>  $exclude  path prefixes to leave out
     * @return list<string> relative paths, sorted
     */
    public function files(array $paths, array $exclude = []): array
    {
        $files = [];

        foreach ($paths as $path) {
            $absolute = $this->root.'/'.$path;

            if (is_file($absolute)) {
                $files[] = $path;

                continue;
            }

            if (! is_dir($absolute)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, RecursiveDirectoryIterator::SKIP_DOTS));

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = substr($file->getPathname(), strlen($this->root) + 1);
                }
            }
        }

        $files = array_filter($files, static function (string $file) use ($exclude): bool {
            foreach ($exclude as $prefix) {
                if (str_starts_with($file, $prefix)) {
                    return false;
                }
            }

            return true;
        });

        $files = array_values(array_unique($files));
        sort($files);

        return $files;
    }

    /**
     * Calls to global functions, e.g. env(), now(), public_path(). Declarations,
     * methods and static calls with the same name do not count.
     *
     * @param  list<string>  $files
     * @param  list<string>  $names  case-insensitive
     * @return list<string>
     */
    public function functionCalls(array $files, array $names): array
    {
        $names = array_map(strtolower(...), $names);
        $found = [];

        foreach ($files as $file) {
            $tokens = $this->tokens($file);

            foreach ($tokens as $i => $token) {
                if (! $token->is(self::NAME_TOKENS) || ! $this->isText($tokens, $i + 1, '(')) {
                    continue;
                }

                $previous = $tokens[$i - 1] ?? null;
                if ($previous !== null && $previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST])) {
                    continue;
                }

                $name = strtolower(self::lastSegment($token->text));
                if (in_array($name, $names, true)) {
                    $found[] = "{$file}:{$token->line}  {$name}()";
                }
            }
        }

        return $found;
    }

    /**
     * Method calls by name, through ->, ?-> or ::. With $classes, only static
     * calls on those classes (short or qualified names) count; ['*'] means any
     * static call.
     *
     * @param  list<string>  $files
     * @param  list<string>  $methods  case-insensitive
     * @param  list<string>|null  $classes
     * @return list<string>
     */
    public function methodCalls(array $files, array $methods, ?array $classes = null): array
    {
        $found = [];

        foreach ($files as $file) {
            foreach ($this->methodCallIndexes($file, $methods, $classes) as $i) {
                $tokens = $this->tokens($file);
                $found[] = "{$file}:{$tokens[$i]->line}  {$this->callLabel($tokens, $i)}";
            }
        }

        return $found;
    }

    /**
     * Raw SQL whose first argument is not a constant string (S-03): a variable,
     * an interpolated string, a concatenation with a variable, sprintf()...
     * Constant strings, nowdoc/heredoc without variables and class constants are fine.
     *
     * @param  list<string>  $files
     * @param  list<string>  $rawMethods  raw on any receiver (whereRaw, statement...)
     * @param  list<string>  $facadeMethods  raw only as a DB:: static call (select, insert...)
     * @return list<string>
     */
    public function rawSqlWithNonConstantArgument(array $files, array $rawMethods, array $facadeMethods): array
    {
        $found = [];

        foreach ($files as $file) {
            $tokens = $this->tokens($file);
            $indexes = [
                ...$this->methodCallIndexes($file, $rawMethods, null),
                ...$this->methodCallIndexes($file, $facadeMethods, ['DB']),
            ];
            sort($indexes);

            foreach (array_unique($indexes) as $i) {
                $argument = $this->firstArgument($tokens, $i + 1);

                if ($argument !== [] && ! self::isConstantString($argument)) {
                    $found[] = "{$file}:{$tokens[$i]->line}  {$this->callLabel($tokens, $i)} com argumento não constante";
                }
            }
        }

        return $found;
    }

    /**
     * `new Class()` with no argument or with a relative time literal ("now", "today").
     *
     * @param  list<string>  $files
     * @param  list<string>  $classes  short names, case-insensitive
     * @return list<string>
     */
    public function currentTimeInstances(array $files, array $classes): array
    {
        $classes = array_map(strtolower(...), $classes);
        $found = [];

        foreach ($files as $file) {
            $tokens = $this->tokens($file);

            foreach ($tokens as $i => $token) {
                $class = $tokens[$i + 1] ?? null;
                if (! $token->is(T_NEW) || $class === null || ! $class->is(self::NAME_TOKENS)) {
                    continue;
                }

                if (! in_array(strtolower(self::lastSegment($class->text)), $classes, true)) {
                    continue;
                }

                $argument = $this->isText($tokens, $i + 2, '(') ? $this->firstArgument($tokens, $i + 2) : [];
                $literal = count($argument) === 1 && $argument[0]->is(T_CONSTANT_ENCAPSED_STRING)
                    ? strtolower(trim(self::unquote($argument[0]->text)))
                    : null;

                if ($argument === [] || in_array($literal, ['now', 'today', 'tomorrow', 'yesterday'], true)) {
                    $found[] = "{$file}:{$token->line}  new {$class->text}(".($literal === null ? '' : "'{$literal}'").')';
                }
            }
        }

        return $found;
    }

    /**
     * Tokens of the given kinds, e.g. T_EXIT, T_DOUBLE_CAST, or names such as `float`.
     *
     * @param  list<string>  $files
     * @param  list<int>  $kinds
     * @param  list<string>  $names  T_STRING texts, case-insensitive
     * @return list<string>
     */
    public function tokensOf(array $files, array $kinds, array $names = []): array
    {
        $names = array_map(strtolower(...), $names);
        $found = [];

        foreach ($files as $file) {
            foreach ($this->tokens($file) as $token) {
                if ($token->is($kinds) || ($token->is(T_STRING) && in_array(strtolower($token->text), $names, true))) {
                    $found[] = "{$file}:{$token->line}  {$token->text}";
                }
            }
        }

        return $found;
    }

    /**
     * Reads of superglobals such as $_ENV.
     *
     * @param  list<string>  $files
     * @param  list<string>  $variables  with the dollar sign
     * @return list<string>
     */
    public function variables(array $files, array $variables): array
    {
        $found = [];

        foreach ($files as $file) {
            foreach ($this->tokens($file) as $token) {
                if ($token->is(T_VARIABLE) && in_array($token->text, $variables, true)) {
                    $found[] = "{$file}:{$token->line}  {$token->text}";
                }
            }
        }

        return $found;
    }

    /**
     * String literals (and the constant parts of interpolated strings) matching a regex.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public function stringsMatching(array $files, string $regex): array
    {
        $found = [];

        foreach ($files as $file) {
            foreach ($this->strings($file) as [$line, $value]) {
                if (preg_match($regex, $value, $match) === 1) {
                    $found[] = "{$file}:{$line}  \"{$match[0]}\"";
                }
            }
        }

        return $found;
    }

    /**
     * First argument of calls to the given methods, when it is a constant string.
     *
     * @param  list<string>  $methods
     * @param  list<string>|null  $classes  as in methodCalls()
     * @return list<array{file: string, line: int, call: string, value: string}>
     */
    public function constantFirstArguments(array $files, array $methods, ?array $classes = null): array
    {
        $found = [];

        foreach ($files as $file) {
            $tokens = $this->tokens($file);

            foreach ($this->methodCallIndexes($file, $methods, $classes) as $i) {
                $argument = $this->firstArgument($tokens, $i + 1);

                if (count($argument) === 1 && $argument[0]->is(T_CONSTANT_ENCAPSED_STRING)) {
                    $found[] = [
                        'file' => $file,
                        'line' => $tokens[$i]->line,
                        'call' => $this->callLabel($tokens, $i),
                        'value' => self::unquote($argument[0]->text),
                    ];
                }
            }
        }

        return $found;
    }

    /**
     * env('NAME', 'default') where NAME matches $secretName and the default is a
     * non-empty constant string (S-05: a secret never has a value in the code).
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public function secretEnvDefaults(array $files, string $secretName): array
    {
        $found = [];

        foreach ($files as $file) {
            $tokens = $this->tokens($file);

            foreach ($tokens as $i => $token) {
                if (! $token->is(self::NAME_TOKENS) || strtolower(self::lastSegment($token->text)) !== 'env' || ! $this->isText($tokens, $i + 1, '(')) {
                    continue;
                }

                $arguments = $this->arguments($tokens, $i + 1);
                $name = $arguments[0] ?? [];
                $default = $arguments[1] ?? [];

                if (count($name) !== 1 || ! $name[0]->is(T_CONSTANT_ENCAPSED_STRING) || count($default) !== 1 || ! $default[0]->is(T_CONSTANT_ENCAPSED_STRING)) {
                    continue;
                }

                $variable = self::unquote($name[0]->text);
                if (preg_match($secretName, $variable) === 1 && self::unquote($default[0]->text) !== '') {
                    $found[] = "{$file}:{$token->line}  env('{$variable}', <valor>)";
                }
            }
        }

        return $found;
    }

    /**
     * Tokens of each argument of the call whose "(" is at $open.
     *
     * @param  list<PhpToken>  $tokens
     * @return list<list<PhpToken>>
     */
    private function arguments(array $tokens, int $open): array
    {
        $arguments = [];
        $current = [];
        $depth = 0;

        for ($i = $open + 1, $count = count($tokens); $i < $count; $i++) {
            $text = $tokens[$i]->text;

            if ($depth === 0 && ($text === ',' || $text === ')')) {
                if ($current !== []) {
                    $arguments[] = $current;
                }
                $current = [];

                if ($text === ')') {
                    break;
                }

                continue;
            }

            if (in_array($text, ['(', '[', '{'], true) || $tokens[$i]->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
            } elseif (in_array($text, [')', ']', '}'], true)) {
                $depth--;
            }

            $current[] = $tokens[$i];
        }

        return $arguments;
    }

    /**
     * @param  list<string>  $methods
     * @param  list<string>|null  $classes
     * @return list<int> indexes of the method-name tokens
     */
    private function methodCallIndexes(string $file, array $methods, ?array $classes): array
    {
        $methods = array_map(strtolower(...), $methods);
        $classes = $classes === null ? null : array_map(strtolower(...), $classes);
        $tokens = $this->tokens($file);
        $found = [];

        foreach ($tokens as $i => $token) {
            if (! $token->is(T_STRING) || ! $this->isText($tokens, $i + 1, '(')) {
                continue;
            }

            $operator = $tokens[$i - 1] ?? null;
            if ($operator === null || ! in_array(strtolower($token->text), $methods, true)) {
                continue;
            }

            if ($classes === null && $operator->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])) {
                $found[] = $i;

                continue;
            }

            $class = $tokens[$i - 2] ?? null;
            if ($classes !== null && $operator->is(T_DOUBLE_COLON) && $class !== null
                && ($classes === ['*'] || in_array(strtolower(self::lastSegment($class->text)), $classes, true))) {
                $found[] = $i;
            }
        }

        return $found;
    }

    /**
     * Tokens of the first argument of the call whose "(" is at $open; [] if none.
     *
     * @param  list<PhpToken>  $tokens
     * @return list<PhpToken>
     */
    private function firstArgument(array $tokens, int $open): array
    {
        return $this->arguments($tokens, $open)[0] ?? [];
    }

    /**
     * @param  list<PhpToken>  $argument
     */
    private static function isConstantString(array $argument): bool
    {
        $count = count($argument);

        for ($i = 0; $i < $count; $i++) {
            $token = $argument[$i];

            if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_START_HEREDOC, T_END_HEREDOC, T_ENCAPSED_AND_WHITESPACE]) || $token->text === '.') {
                continue;
            }

            // Class constant: Name::CONSTANT (not a method call).
            $next = $argument[$i + 1] ?? null;
            $constant = $argument[$i + 2] ?? null;
            if ($token->is([...self::NAME_TOKENS, T_STATIC]) && $next !== null && $next->is(T_DOUBLE_COLON)
                && $constant !== null && $constant->is(T_STRING) && ($argument[$i + 3] ?? null)?->text !== '(') {
                $i += 2;

                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private function callLabel(array $tokens, int $i): string
    {
        $operator = $tokens[$i - 1]->text;
        $receiver = $operator === '::' ? self::lastSegment($tokens[$i - 2]->text) : '';

        return "{$receiver}{$operator}{$tokens[$i]->text}()";
    }

    /**
     * @return list<array{0: int, 1: string}>
     */
    private function strings(string $file): array
    {
        $strings = [];

        foreach ($this->tokens($file) as $token) {
            if ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
                $strings[] = [$token->line, self::unquote($token->text)];
            } elseif ($token->is(T_ENCAPSED_AND_WHITESPACE)) {
                $strings[] = [$token->line, $token->text];
            }
        }

        return $strings;
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private function isText(array $tokens, int $i, string $text): bool
    {
        return isset($tokens[$i]) && $tokens[$i]->text === $text;
    }

    /**
     * Significant tokens of a file (no whitespace, comments or inline HTML).
     *
     * @return list<PhpToken>
     */
    private function tokens(string $file): array
    {
        if (! isset($this->cache[$file])) {
            $source = (string) file_get_contents($this->root.'/'.$file);
            $tokens = array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => ! $token->is(self::SKIPPED));
            $this->cache[$file] = array_values($tokens);
        }

        return $this->cache[$file];
    }

    private static function lastSegment(string $name): string
    {
        $position = strrpos($name, '\\');

        return $position === false ? $name : substr($name, $position + 1);
    }

    private static function unquote(string $literal): string
    {
        return stripcslashes(substr($literal, 1, -1));
    }
}
