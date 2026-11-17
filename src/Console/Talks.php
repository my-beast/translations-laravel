<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel\Console;

use Illuminate\Http\Client\ConnectionException;
use MyBeast\Translations\Laravel\Client;
use MyBeast\Translations\Laravel\LangFiles;
use MyBeast\Translations\Laravel\Refused;

/**
 * What the commands share: the source language, a push sent file by file, and what the service answers said in
 * lines. They end with 0, 1 (a check found something), 2 (nothing to do here: no files) or 3 (the service did not
 * take it).
 */
trait Talks
{
    protected const NOTHING_HERE = 2;

    protected const NOT_TAKEN = 3;

    /** The language the developers write: the package's own setting, else the app's fallback locale. */
    protected function source(): string
    {
        $source = config('mybeast-translations.source');

        return is_string($source) && $source !== '' ? $source : (string) config('app.fallback_locale', 'en');
    }

    /**
     * Starts a push, sends every file there is in every locale, and finishes it.
     *
     * @param  array<string, mixed>  $options
     * @return array{0: array<string, mixed>, 1: int}|null the answer and how many files went; null: nothing to send
     *
     * @throws Refused
     */
    protected function send(Client $client, LangFiles $lang, array $options): ?array
    {
        $source = $this->source();
        $files = $lang->of($source);

        if ($files === []) {
            return null;
        }

        try {
            $push = $client->start($options);
            $sent = 0;

            foreach ($files as $file) {
                foreach ($lang->locales() as $locale) {
                    if ($lang->has($locale, $file['group'])) {
                        $client->file($push, $file['file'], LangFiles::code($locale), $file['format'], $lang->lines($locale, $file['group']));
                        $sent++;
                    }
                }
            }

            return [$client->finish($push), $sent];
        } catch (ConnectionException $failed) {
            throw new Refused('Could not reach '.config('mybeast-translations.url').': '.$failed->getMessage());
        }
    }

    /** A fill in words. */
    protected function machine(?array $fill): ?string
    {
        if ($fill === null) {
            return null;
        }

        $left = number_format(max(0, (int) $fill['total'] - (int) $fill['done']));

        return match ($fill['state']) {
            'done' => 'The machine wrote '.number_format((int) $fill['done']).' texts'.((int) $fill['held'] > 0 ? ', '.number_format((int) $fill['held']).' of them held for a person' : '').'.',
            'waiting' => "The machine waits with {$left} texts: ".($fill['message'] ?? ''),
            default => "The machine is writing {$left} texts in the background.",
        };
    }

    /**
     * "3 added, 1 changed": the counts that are not nothing.
     *
     * @param  array<string, mixed>  $counts
     */
    protected function counts(array $counts, string $none): string
    {
        $said = [];

        foreach ($counts as $what => $count) {
            if ((int) $count > 0) {
                $said[] = number_format((int) $count).' '.$what;
            }
        }

        return $said === [] ? $none : implode(', ', $said);
    }

    protected function refused(Refused $refused, string $what): int
    {
        $this->components->error("{$what}: ".$refused->getMessage());

        return self::NOT_TAKEN;
    }
}
