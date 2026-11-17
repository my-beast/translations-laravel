<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel\Tests;

use MyBeast\Translations\Laravel\LangFiles;
use MyBeast\Translations\Laravel\PhpFile;

/** lang/ as the package reads it, and a group written back as a PHP file. */
class FilesTest extends TestCase
{
    public function test_the_apps_own_files_are_its_groups_and_its_json_file(): void
    {
        $lang = $this->app->make(LangFiles::class);

        $this->assertSame([
            ['file' => 'lang/{lang}/auth.php', 'format' => 'laravel', 'group' => 'auth'],
            ['file' => 'lang/{lang}/mail/lease.php', 'format' => 'laravel', 'group' => 'mail/lease'],
            ['file' => 'lang/{lang}.json', 'format' => 'laravel-json', 'group' => null],
        ], $lang->of('en'));

        // The locales as lang/ spells them; a package's own folder is not one.
        $this->assertSame(['en', 'fi', 'pt_BR'], $lang->locales());
        $this->assertTrue($lang->has('fi', 'auth'));
        $this->assertFalse($lang->has('fi', 'mail/lease'));
        $this->assertTrue($lang->has('fi', null));
        $this->assertFalse($lang->has('pt_BR', null));

        // A group is read by the app's own loader, nested as it is written; the JSON file by its sentences.
        $this->assertSame(['subject' => 'Your lease', 'lines' => ['hello' => 'Hello :name', 'apples' => ':count apple|:count apples']], $lang->lines('en', 'mail/lease'));
        $this->assertSame(['Pay the rent' => 'Maksa vuokra'], $lang->lines('fi', null));

        $this->assertSame('pt-BR', LangFiles::code('pt_BR'));
        $this->assertSame('pt_BR', LangFiles::spelled('pt-BR', ['en', 'pt_BR']));
        $this->assertSame('sv', LangFiles::spelled('sv', ['en', 'pt_BR']));
        $this->assertSame('lang/fi/mail/lease.php', $lang->shown('fi', 'mail/lease'));
    }

    public function test_groups_or_the_json_file_can_be_left_out(): void
    {
        $this->app['config']->set('mybeast-translations.except', ['auth']);
        $this->app['config']->set('mybeast-translations.json', false);
        $this->app->forgetInstance(LangFiles::class);

        $this->assertSame([['file' => 'lang/{lang}/mail/lease.php', 'format' => 'laravel', 'group' => 'mail/lease']], $this->app->make(LangFiles::class)->of('en'));
        $this->assertSame([], $this->app->make(LangFiles::class)->of('de'));
    }

    public function test_a_group_is_written_as_a_php_file_that_reads_back_the_same(): void
    {
        $lines = [
            'title' => 'It\'s here',
            'path' => 'C:\\rent\\',
            'two lines' => "One\nTwo",
            'nested' => ['deep' => ['er' => ':count apple|:count apples']],
            'days' => ['Monday', 'Tuesday'],
            'empty' => [],
        ];
        $php = PhpFile::render($lines);

        $this->assertStringStartsWith("<?php\n\nreturn [\n    'title' => 'It\\'s here',\n    'path' => 'C:\\\\rent\\\\',\n", $php);
        $this->assertStringContainsString("    'nested' => [\n        'deep' => [\n            'er' => ':count apple|:count apples',\n        ],\n    ],\n    'days' => [\n        'Monday',\n        'Tuesday',\n    ],\n    'empty' => [],\n];\n", $php);

        $this->file('sv/roundtrip.php', $php);
        $this->assertSame($lines, require "{$this->lang}/sv/roundtrip.php");
        $this->assertSame("<?php\n\nreturn [];\n", PhpFile::render([]));
    }
}
