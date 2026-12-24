<?php

declare(strict_types=1);

namespace Tests\Architecture\Support;

/**
 * Reads the "// ✗ <tags>" markers of tests/Architecture/Fixtures and compares
 * them with what a detector found. Anything in parentheses after the tags is a note.
 */
final class Fixture
{
    public static function path(string $name): string
    {
        return 'tests/Architecture/Fixtures/'.$name.'.php';
    }

    /**
     * Lines marked with the tag.
     *
     * @return list<int>
     */
    public static function markedLines(string $name, string $tag): array
    {
        $lines = file(Codebase::root().'/'.self::path($name)) ?: [];
        $marked = [];

        foreach ($lines as $index => $line) {
            if (preg_match('#// ✗ ([^(]*)#u', $line, $match) === 1
                && in_array($tag, preg_split('/\s+/', trim($match[1])) ?: [], true)) {
                $marked[] = $index + 1;
            }
        }

        return $marked;
    }

    /**
     * Line numbers of "path:line  detail" findings.
     *
     * @param  list<string>  $findings
     * @return list<int>
     */
    public static function foundLines(array $findings): array
    {
        $lines = array_map(static fn (string $finding): int => (int) explode(':', explode('  ', $finding)[0])[1], $findings);
        $lines = array_values(array_unique($lines));
        sort($lines);

        return $lines;
    }
}
