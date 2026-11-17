<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Finder\SplFileInfo;

/**
 * The app's own words in lang/: its groups (lang/{locale}/*.php, read through the app's own loader - the PHP files
 * are read by the app, never sent as code) and its JSON file (lang/{locale}.json). Each is named to the service by
 * its path with {lang} where the locale goes; a locale spelled pt_BR on disk is pt-BR there and keeps its folder.
 * Packages' own words (lang/vendor) are not the app's and are left alone.
 */
class LangFiles
{
    private const LOCALE = '/^[A-Za-z]{2,3}([-_][A-Za-z0-9]{2,8})*$/';

    /**
     * @param  list<string>  $except  groups left out, by their file: 'validation', 'admin/users'
     */
    public function __construct(
        private readonly Loader $loader,
        private readonly Filesystem $files,
        private readonly string $path,
        private readonly string $name = 'lang',
        private readonly bool $groups = true,
        private readonly bool $json = true,
        private readonly array $except = [],
    ) {}

    /**
     * The files the source language has: what is pushed, pulled and checked.
     *
     * @return list<array{file: string, format: string, group: ?string}> `group` null: the JSON file
     */
    public function of(string $source): array
    {
        $found = [];
        $folder = $this->path.'/'.$source;

        if ($this->groups && $this->files->isDirectory($folder)) {
            $groups = array_map(static fn (SplFileInfo $file): string => str_replace('\\', '/', substr($file->getRelativePathname(), 0, -4)), array_filter(
                $this->files->allFiles($folder),
                static fn (SplFileInfo $file): bool => $file->getExtension() === 'php',
            ));
            sort($groups);

            foreach ($groups as $group) {
                if (! in_array($group, $this->except, true)) {
                    $found[] = ['file' => "{$this->name}/{lang}/{$group}.php", 'format' => 'laravel', 'group' => $group];
                }
            }
        }

        if ($this->json && $this->files->exists("{$this->path}/{$source}.json")) {
            $found[] = ['file' => "{$this->name}/{lang}.json", 'format' => 'laravel-json', 'group' => null];
        }

        return $found;
    }

    /**
     * The locales lang/ has, as they are spelled there: its folders and its JSON files.
     *
     * @return list<string>
     */
    public function locales(): array
    {
        $found = [];

        if ($this->files->isDirectory($this->path)) {
            foreach ($this->files->directories($this->path) as $folder) {
                $found[] = basename($folder);
            }

            foreach ($this->files->files($this->path) as $file) {
                if ($file->getExtension() === 'json') {
                    $found[] = $file->getBasename('.json');
                }
            }
        }

        $found = array_values(array_unique(array_filter($found, static fn (string $name): bool => $name !== 'vendor' && preg_match(self::LOCALE, $name) === 1)));
        sort($found);

        return $found;
    }

    public function has(string $locale, ?string $group): bool
    {
        return $this->files->exists($this->pathOf($locale, $group));
    }

    /**
     * A file's lines as the app reads them: a group's nested as written, the JSON file's by their sentence.
     *
     * @return array<array-key, mixed>
     */
    public function lines(string $locale, ?string $group): array
    {
        if ($group !== null) {
            return $this->loader->load($locale, $group);
        }

        // The app's own JSON file alone: the loader would add the sentences packages bring.
        $lines = json_decode($this->files->get($this->pathOf($locale, null)), true);

        return is_array($lines) ? $lines : [];
    }

    /** Writes a file whole: beside its place first, then moved there. */
    public function write(string $locale, ?string $group, string $content): string
    {
        $path = $this->pathOf($locale, $group);
        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->replace($path, $content);

        return $path;
    }

    public function pathOf(string $locale, ?string $group): string
    {
        return $group === null ? "{$this->path}/{$locale}.json" : "{$this->path}/{$locale}/{$group}.php";
    }

    /** The path as a person reads it: lang/fi/auth.php. */
    public function shown(string $locale, ?string $group): string
    {
        return $group === null ? "{$this->name}/{$locale}.json" : "{$this->name}/{$locale}/{$group}.php";
    }

    /** A locale as the service calls it: pt_BR is pt-BR. */
    public static function code(string $locale): string
    {
        return str_replace('_', '-', $locale);
    }

    /**
     * A language of the service as lang/ spells it: its own folder or file when there is one (pt_BR), else as it is.
     *
     * @param  list<string>  $locales  the ones lang/ has
     */
    public static function spelled(string $language, array $locales): string
    {
        foreach ($locales as $locale) {
            if (self::code($locale) === $language) {
                return $locale;
            }
        }

        return $language;
    }
}
