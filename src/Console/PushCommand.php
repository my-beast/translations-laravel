<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel\Console;

use Illuminate\Console\Command;
use MyBeast\Translations\Laravel\Client;
use MyBeast\Translations\Laravel\LangFiles;
use MyBeast\Translations\Laravel\Refused;

/**
 * `php artisan translations:push`: every file of lang/ in every locale goes to My Beast Translations as the app reads
 * it. New keys are added and translated; what lang/ has in other languages is taken as the machine's words, never
 * over words a person reviewed.
 */
class PushCommand extends Command
{
    use Talks;

    protected $signature = 'translations:push
        {--prune : Archive the keys lang/ no longer has (the main branch\'s push; never a feature branch\'s)}
        {--existing=machine : On a first push, what the other languages in lang/ are: machine or reviewed}
        {--branch= : The branch it comes from (read from git when left out)}
        {--wait=0 : Seconds to wait until the machine has written what was missing}';

    protected $description = 'Send lang/ to My Beast Translations';

    public function handle(Client $client, LangFiles $lang): int
    {
        $existing = (string) $this->option('existing');

        if (! in_array($existing, ['machine', 'reviewed'], true)) {
            $this->components->error('--existing is machine or reviewed.');

            return self::NOTHING_HERE;
        }

        try {
            $sent = $this->send($client, $lang, ['prune' => (bool) $this->option('prune'), 'existing' => $existing, 'branch' => $this->branch()]);
        } catch (Refused $refused) {
            return $this->refused($refused, 'Not pushed, nothing changed');
        }

        if ($sent === null) {
            $this->components->error($lang->shown($this->source(), null).' and '.dirname($lang->shown($this->source(), 'x')).'/ hold no files: nothing to push.');

            return self::NOTHING_HERE;
        }

        [$answer, $files] = $sent;
        $this->line("{$files} files sent.");

        foreach ($answer['files'] ?? [] as $file) {
            $this->line("{$file['file']}: ".number_format((int) $file['strings']).' strings, '.$this->counts(
                ['added' => $file['added'], 'changed' => $file['changed'], 'back' => $file['restored'], 'archived' => $file['archived'], 'not in this push' => $file['not_in_push']],
                'nothing changed',
            ));
        }

        foreach ($answer['languages'] ?? [] as $language) {
            $this->line("{$language['language']}: ".$this->counts(
                ['taken from lang/' => $language['taken'], 'proposed beside reviewed words' => $language['proposals'], 'missing' => $language['missing'] ?? 0, 'held for a person' => $language['needs_person'] ?? 0],
                'nothing new',
            ).(($language['added'] ?? false) ? ' - added to the project' : ''));
        }

        $fill = $answer['fill'] ?? null;
        $wait = max(0, (int) $this->option('wait'));

        try {
            for ($waited = 0; is_array($fill) && in_array($fill['state'], ['queued', 'running'], true) && $waited < $wait; $waited += 3) {
                sleep(3);
                $fill = $client->fill((int) $fill['id']);
            }
        } catch (Refused $refused) {
            return $this->refused($refused, 'The push is in; the machine\'s progress was not read');
        }

        if (($words = $this->machine(is_array($fill) ? $fill : null)) !== null) {
            $this->line($words);
        }

        return self::SUCCESS;
    }

    /** The branch: the option, the CI's own word, or what .git/HEAD says - only a plain name. */
    private function branch(): ?string
    {
        $branch = (string) ($this->option('branch') ?: getenv('GITHUB_REF_NAME') ?: getenv('CI_COMMIT_REF_NAME') ?: '');

        if ($branch === '' && is_file($head = base_path('.git/HEAD')) && preg_match('#^ref: refs/heads/(.+)$#', trim((string) file_get_contents($head)), $found) === 1) {
            $branch = $found[1];
        }

        return preg_match('#^[A-Za-z0-9._/-]{1,190}$#', $branch) === 1 ? $branch : null;
    }
}
