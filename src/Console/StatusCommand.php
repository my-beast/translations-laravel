<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use MyBeast\Translations\Laravel\Client;
use MyBeast\Translations\Laravel\Refused;

/** `php artisan translations:status`: how the project's strings stand - each language's by state, and the machine. */
class StatusCommand extends Command
{
    use Talks;

    protected $signature = 'translations:status';

    protected $description = 'How the app\'s strings stand in My Beast Translations';

    public function handle(Client $client): int
    {
        try {
            $standing = $client->standing();
        } catch (Refused $refused) {
            return $this->refused($refused, 'Not read');
        } catch (ConnectionException $failed) {
            return $this->refused(new Refused('Could not reach '.config('mybeast-translations.url').': '.$failed->getMessage()), 'Not read');
        }

        $this->line(number_format((int) ($standing['strings'] ?? 0)).' strings, written in '.($standing['source'] ?? '?').'.');

        foreach ($standing['languages'] ?? [] as $language) {
            $this->line("{$language['language']} (".str_replace('-', ' ', (string) $language['mode']).'): '
                .number_format((int) $language['reviewed']).' reviewed, '.number_format((int) $language['machine']).' machine, '
                .number_format((int) $language['outdated']).' outdated, '.number_format((int) $language['missing']).' missing, '
                .number_format((int) $language['needs_person']).' held for a person');
        }

        if (($words = $this->machine(is_array($standing['fill'] ?? null) ? $standing['fill'] : null)) !== null) {
            $this->line($words);
        }

        return self::SUCCESS;
    }
}
