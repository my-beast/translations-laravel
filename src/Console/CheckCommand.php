<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel\Console;

use Illuminate\Console\Command;
use MyBeast\Translations\Laravel\Client;
use MyBeast\Translations\Laravel\LangFiles;
use MyBeast\Translations\Laravel\Refused;

/**
 * `php artisan translations:check`, for CI: sends lang/ and changes nothing. It ends with 1 when a language misses
 * keys or a text fails a check (a placeholder lost, a tag broken, a plural form missing). Words a person approved as
 * they are pass.
 */
class CheckCommand extends Command
{
    use Talks;

    protected $signature = 'translations:check';

    protected $description = 'Check lang/ with My Beast Translations: every language whole, every text sound';

    public function handle(Client $client, LangFiles $lang): int
    {
        try {
            $sent = $this->send($client, $lang, ['check' => true]);
        } catch (Refused $refused) {
            return $this->refused($refused, 'Not checked');
        }

        if ($sent === null) {
            $this->components->error('lang/ holds no files in '.$this->source().': nothing to check.');

            return self::NOTHING_HERE;
        }

        [$answer] = $sent;
        $this->line(number_format((int) ($answer['strings'] ?? 0)).' strings checked.');

        foreach ($answer['missing'] ?? [] as $language => $missing) {
            $this->line("{$language}: ".$this->counts(['missing' => $missing, 'fail a check' => $answer['failed'][$language] ?? 0], 'whole and sound'));
        }

        foreach ($answer['problems'] ?? [] as $problem) {
            $path = str_replace('{lang}', (string) $problem['language'], (string) $problem['file']);
            $this->line($problem['key'] === null
                ? "{$path}: {$problem['detail']}"
                : "{$path}: {$problem['key']} - ".($problem['problem'] === 'missing' ? 'missing' : str_replace(',', ', ', (string) $problem['problem']).': '.$problem['detail']));
        }

        if ($answer['more'] ?? false) {
            $this->line('There are more: these are the first.');
        }

        return ($answer['ok'] ?? false) === true ? self::SUCCESS : self::FAILURE;
    }
}
