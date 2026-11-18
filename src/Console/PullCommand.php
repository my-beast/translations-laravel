<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use MyBeast\Translations\Laravel\Client;
use MyBeast\Translations\Laravel\LangFiles;
use MyBeast\Translations\Laravel\PhpFile;
use MyBeast\Translations\Laravel\Refused;

/**
 * `php artisan translations:pull`: writes lang/'s files in every other language of the project - the reviewed words,
 * and the machine's where the language uses them at once -, each group as a PHP file, the JSON file as it is. The
 * source language's files are never touched, and a file the service has no words for yet is left as it is. Each file
 * is written as it comes: a pull that fails partway keeps the files it wrote, and the others stay as the repo has them.
 */
class PullCommand extends Command
{
    use Talks;

    protected $signature = 'translations:pull';

    protected $description = 'Write lang/ in the other languages from My Beast Translations';

    public function handle(Client $client, LangFiles $lang): int
    {
        $source = $this->source();
        $files = $lang->of($source);

        if ($files === []) {
            $this->components->error("lang/ holds no files in {$source}: nothing to pull.");

            return self::NOTHING_HERE;
        }

        try {
            $known = [];

            foreach ($client->files() as $file) {
                $known[$file['file']] = $file['languages'];
            }

            $locales = $lang->locales();
            $wrote = 0;

            foreach ($files as $file) {
                if (! isset($known[$file['file']])) {
                    $this->components->warn("The service has no {$file['file']} yet: push it first.");

                    continue;
                }

                foreach ($known[$file['file']] as $language) {
                    $locale = LangFiles::spelled((string) $language, $locales);

                    if ($locale === $source || LangFiles::code($locale) === LangFiles::code($source)) {
                        continue;
                    }

                    $content = $client->pull($file['file'], (string) $language);
                    $lines = json_decode($content, true);

                    if (! is_array($lines)) {
                        throw new Refused("The service's {$file['file']} in {$language} could not be read.");
                    }

                    // Nothing to serve yet: no empty file is made, and words that are here are never replaced by none.
                    if ($lines === []) {
                        if ($lang->has($locale, $file['group'])) {
                            $this->line('Left '.$lang->shown($locale, $file['group']).' as it is: the service has no words to serve for it yet.');
                        }

                        continue;
                    }

                    if ($file['group'] !== null) {
                        $content = PhpFile::render($lines);
                    }

                    $lang->write($locale, $file['group'], $content);
                    $this->line('Wrote '.$lang->shown($locale, $file['group']));
                    $wrote++;
                }
            }
        } catch (Refused $refused) {
            return $this->refused($refused, 'Not pulled');
        } catch (ConnectionException $failed) {
            return $this->refused(new Refused('Could not reach '.config('mybeast-translations.url').': '.$failed->getMessage()), 'Not pulled');
        }

        if ($wrote === 0) {
            $this->line('Nothing to write: the project has no other language for these files yet.');
        }

        return self::SUCCESS;
    }
}
