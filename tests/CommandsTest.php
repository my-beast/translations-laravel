<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel\Tests;

use Illuminate\Support\Facades\Http;
use MyBeast\Translations\Laravel\Client;

/** The four commands, each as an app runs it. */
class CommandsTest extends TestCase
{
    public function test_a_push_sends_every_file_in_every_locale_and_says_what_it_did(): void
    {
        $this->finish = [
            'check' => false,
            'files' => [['file' => 'lang/{lang}/auth.php', 'format' => 'laravel', 'strings' => 2, 'added' => 2, 'changed' => 0, 'restored' => 0, 'archived' => 0, 'not_in_push' => 0]],
            'languages' => [['language' => 'fi', 'added' => true, 'taken' => 1, 'proposals' => 0, 'missing' => 1, 'needs_person' => 0]],
            'fill' => ['id' => 7, 'state' => 'done', 'total' => 1, 'done' => 1, 'held' => 0, 'message' => null],
        ];

        $this->artisan('translations:push', ['--prune' => true, '--existing' => 'reviewed', '--branch' => 'main'])
            ->expectsOutput('6 files sent.')
            ->expectsOutput('lang/{lang}/auth.php: 2 strings, 2 added')
            ->expectsOutput('fi: 1 taken from lang/, 1 missing - added to the project')
            ->expectsOutput('The machine wrote 1 texts.')
            ->assertExitCode(0);

        // Started with its options, by the project's secret.
        $start = $this->sent('POST', 'strings/pushes')[0];
        $this->assertSame(['prune' => true, 'existing' => 'reviewed', 'branch' => 'main'], $start['body']);
        $this->assertSame('Bearer '.self::SECRET, $start['headers']['authorization']);
        $this->assertStringStartsWith('mybeast-translations-laravel/', $start['headers']['agent']);

        // Every file there is, in every locale that has it: named with {lang}, the locale as the service calls it,
        // the lines as the app's own loader reads them, sent as gzip.
        $files = $this->sent('PUT', 'strings/pushes/'.self::PUSH.'/files');
        $this->assertSame([
            ['lang/{lang}/auth.php', 'en', 'laravel'],
            ['lang/{lang}/auth.php', 'fi', 'laravel'],
            ['lang/{lang}/auth.php', 'pt-BR', 'laravel'],
            ['lang/{lang}/mail/lease.php', 'en', 'laravel'],
            ['lang/{lang}.json', 'en', 'laravel-json'],
            ['lang/{lang}.json', 'fi', 'laravel-json'],
        ], array_map(fn (array $call): array => [$call['query']['file'], $call['query']['language'], $call['query']['format']], $files));
        $this->assertSame(['subject' => 'Your lease', 'lines' => ['hello' => 'Hello :name', 'apples' => ':count apple|:count apples']], $files[3]['body']);
        $this->assertSame(['Pay the rent' => 'Maksa vuokra'], $files[5]['body']);
        $this->assertSame('gzip', $files[0]['headers']['encoding']);
        $this->assertCount(1, $this->sent('POST', 'strings/pushes/'.self::PUSH.'/finish'));
    }

    public function test_a_push_can_wait_for_the_machine(): void
    {
        $this->finish['fill'] = ['id' => 7, 'state' => 'queued', 'total' => 2, 'done' => 0, 'held' => 0, 'message' => null];
        $this->fills = [
            ['id' => 7, 'state' => 'done', 'total' => 2, 'done' => 2, 'held' => 1, 'message' => null],
        ];

        $this->artisan('translations:push', ['--wait' => 30])
            ->expectsOutput('The machine wrote 2 texts, 1 of them held for a person.')
            ->assertExitCode(0);
        $this->assertCount(1, $this->sent('GET', 'strings/fills/7'));

        // Not waited for: it says the machine goes on.
        $this->artisan('translations:push')->expectsOutput('The machine is writing 2 texts in the background.')->assertExitCode(0);
    }

    public function test_a_check_ends_by_what_it_found_and_changes_nothing(): void
    {
        $this->finish = ['check' => true, 'ok' => true, 'strings' => 4, 'missing' => ['fi' => 0], 'failed' => ['fi' => 0], 'problems' => [], 'more' => false];
        $this->artisan('translations:check')->expectsOutput('4 strings checked.')->expectsOutput('fi: whole and sound')->assertExitCode(0);
        $this->assertSame(['check' => true], $this->sent('POST', 'strings/pushes')[0]['body']);

        $this->finish = ['check' => true, 'ok' => false, 'strings' => 4, 'missing' => ['fi' => 2], 'failed' => ['fi' => 1], 'problems' => [
            ['file' => 'lang/{lang}/auth.php', 'language' => 'fi', 'key' => 'throttle', 'problem' => 'missing', 'detail' => 'No words for it.'],
            ['file' => 'lang/{lang}/auth.php', 'language' => 'fi', 'key' => 'failed', 'problem' => 'placeholders', 'detail' => 'missing :seconds'],
            ['file' => 'lang/{lang}/mail/lease.php', 'language' => 'fi', 'key' => null, 'problem' => 'no_file', 'detail' => 'The push has no Finnish file for it.'],
        ], 'more' => true];
        $this->artisan('translations:check')
            ->expectsOutput('fi: 2 missing, 1 fail a check')
            ->expectsOutput('lang/fi/auth.php: throttle - missing')
            ->expectsOutput('lang/fi/auth.php: failed - placeholders: missing :seconds')
            ->expectsOutput('lang/fi/mail/lease.php: The push has no Finnish file for it.')
            ->expectsOutput('There are more: these are the first.')
            ->assertExitCode(1);
    }

    public function test_a_pull_writes_the_other_languages_and_never_the_source(): void
    {
        $english = (string) file_get_contents("{$this->lang}/en/auth.php");
        $this->pulls = [
            'lang/{lang}/auth.php' => [
                'en' => '{"failed": "Should never be asked for"}',
                'fi' => "{\n    \"failed\": \"Tunnukset eivät täsmää.\",\n    \"throttle\": \"Liian monta yritystä. Yritä :seconds sekunnin kuluttua.\"\n}\n",
                'pt-BR' => '{"failed": "Credenciais inválidas."}',
                'sv' => '{"failed": "Uppgifterna stämmer inte."}',
            ],
            'lang/{lang}/mail/lease.php' => ['fi' => '{"subject": "Vuokrasopimuksesi", "lines": {"hello": "Hei :name", "apples": ":count omena|:count omenaa"}}'],
            'lang/{lang}.json' => ['fi' => "{\n    \"Pay the rent\": \"Maksa vuokra\"\n}\n"],
        ];

        $this->artisan('translations:pull')
            ->expectsOutput('Wrote lang/fi/auth.php')
            ->expectsOutput('Wrote lang/pt_BR/auth.php')
            ->expectsOutput('Wrote lang/sv/auth.php')
            ->expectsOutput('Wrote lang/fi/mail/lease.php')
            ->expectsOutput('Wrote lang/fi.json')
            ->assertExitCode(0);

        // A group is a PHP file the app reads; a locale lang/ spells its own way keeps its folder; a new one gets one.
        $this->assertSame(['failed' => 'Tunnukset eivät täsmää.', 'throttle' => 'Liian monta yritystä. Yritä :seconds sekunnin kuluttua.'], require "{$this->lang}/fi/auth.php");
        $this->assertSame("<?php\n\nreturn [\n    'subject' => 'Vuokrasopimuksesi',\n    'lines' => [\n        'hello' => 'Hei :name',\n        'apples' => ':count omena|:count omenaa',\n    ],\n];\n", file_get_contents("{$this->lang}/fi/mail/lease.php"));
        $this->assertSame(['failed' => 'Credenciais inválidas.'], require "{$this->lang}/pt_BR/auth.php");
        $this->assertSame(['failed' => 'Uppgifterna stämmer inte.'], require "{$this->lang}/sv/auth.php");
        $this->assertDirectoryDoesNotExist("{$this->lang}/pt-BR");
        // The JSON file is the service's own writing, as it is.
        $this->assertSame("{\n    \"Pay the rent\": \"Maksa vuokra\"\n}\n", file_get_contents("{$this->lang}/fi.json"));
        // The source language's files are as they were, and were never asked for.
        $this->assertSame($english, file_get_contents("{$this->lang}/en/auth.php"));
        $this->assertSame([], array_filter($this->sent('GET', 'strings/pull'), fn (array $call): bool => $call['query']['language'] === 'en'));
    }

    public function test_a_file_the_service_has_nothing_for_is_left_as_it_is(): void
    {
        // The JSON file is known and has nothing to serve in Finnish or Swedish; the groups are not known at all.
        $this->pulls = ['lang/{lang}.json' => ['fi' => "{}\n", 'sv' => '{}']];

        $this->artisan('translations:pull')
            ->expectsOutputToContain('The service has no lang/{lang}/auth.php yet: push it first.')
            ->expectsOutput('Left lang/fi.json as it is: the service has no words to serve for it yet.')
            ->expectsOutput('Nothing to write: the project has no other language for these files yet.')
            ->assertExitCode(0);

        // Words that are here are never replaced by none, and no empty file is made for a language that has none.
        $this->assertSame("{\"Pay the rent\": \"Maksa vuokra\"}\n", file_get_contents("{$this->lang}/fi.json"));
        $this->assertFileDoesNotExist("{$this->lang}/sv.json");
        $this->assertSame("<?php\n\nreturn ['failed' => 'Tunnukset eivät täsmää.'];\n", file_get_contents("{$this->lang}/fi/auth.php"));
    }

    public function test_status_says_how_the_strings_stand(): void
    {
        $this->artisan('translations:status')
            ->expectsOutput('4 strings, written in en.')
            ->expectsOutput('fi (use at once): 1 reviewed, 2 machine, 0 outdated, 1 missing, 0 held for a person')
            ->assertExitCode(0);
    }

    public function test_what_is_wrong_is_said_in_words_and_nothing_is_written(): void
    {
        // The service refuses: its own words, and the command ends with 3.
        $this->refuse = ['status' => 422, 'body' => ['message' => 'The Starter package has room for 2,000 source keys.', 'type' => 'too_many_source_keys']];
        $this->artisan('translations:push')->expectsOutputToContain('The Starter package has room for 2,000 source keys.')->assertExitCode(3);
        $this->artisan('translations:check')->expectsOutputToContain('Not checked')->assertExitCode(3);
        $this->artisan('translations:pull')->expectsOutputToContain('Not pulled')->assertExitCode(3);

        $this->refuse = ['status' => 401, 'body' => ['message' => 'Unauthenticated.']];
        $this->artisan('translations:status')->expectsOutputToContain('The secret was refused')->assertExitCode(3);
        $this->refuse = ['status' => 429, 'body' => ['message' => 'Too Many Attempts.']];
        $this->artisan('translations:status')->expectsOutputToContain('Too many calls just now')->assertExitCode(3);
        $this->refuse = null;

        // A wrong option, and nothing to send, are the command's own word: 2, and no call is made.
        $calls = count($this->calls);
        $this->artisan('translations:push', ['--existing' => 'perfect'])->expectsOutputToContain('--existing is machine or reviewed.')->assertExitCode(2);
        $this->app['config']->set('mybeast-translations.source', 'de');
        $this->artisan('translations:push')->expectsOutputToContain('nothing to push')->assertExitCode(2);
        $this->artisan('translations:check')->expectsOutputToContain('nothing to check')->assertExitCode(2);
        $this->artisan('translations:pull')->expectsOutputToContain('nothing to pull')->assertExitCode(2);
        $this->assertCount($calls, $this->calls);

        // No address or no secret: said before any call.
        $this->app['config']->set('mybeast-translations.source', 'en');
        $this->app['config']->set('mybeast-translations.secret', null);
        $this->app->forgetInstance(Client::class);
        $this->artisan('translations:push')->expectsOutputToContain('MYBEAST_TRANSLATIONS_SECRET is not set')->assertExitCode(3);
        $this->assertCount($calls, $this->calls);
        Http::assertSentCount($calls);
    }
}
