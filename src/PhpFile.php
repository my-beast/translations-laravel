<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel;

/**
 * A group of lines written as a lang/ file: `<?php return [...]` with short arrays, four spaces a level and
 * single-quoted words, the keys in the order given - so the same lines are always the same file, and a pull's diff is
 * only what changed.
 */
final class PhpFile
{
    /** @param  array<array-key, mixed>  $lines */
    public static function render(array $lines): string
    {
        return "<?php\n\nreturn ".self::value($lines, 0).";\n";
    }

    private static function value(mixed $value, int $depth): string
    {
        if (! is_array($value)) {
            return self::quoted(is_scalar($value) ? (string) $value : '');
        }

        if ($value === []) {
            return '[]';
        }

        $pad = str_repeat('    ', $depth + 1);
        $list = array_is_list($value);
        $out = "[\n";

        foreach ($value as $key => $item) {
            $out .= $pad.($list ? '' : self::quoted((string) $key).' => ').self::value($item, $depth + 1).",\n";
        }

        return $out.str_repeat('    ', $depth).']';
    }

    private static function quoted(string $text): string
    {
        return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $text)."'";
    }
}
