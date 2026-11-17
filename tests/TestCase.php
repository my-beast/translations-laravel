<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel\Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MyBeast\Translations\Laravel\TranslationsServiceProvider;
use Orchestra\Testbench\TestCase as Testbench;

/**
 * The commands in a tiny Laravel app whose lang/ is a throwaway folder, against a stand-in of the service's strings
 * API (Http::fake) that answers as App\Translations' controllers do and keeps what it was sent.
 */
abstract class TestCase extends Testbench
{
    protected const SECRET = 'sk_abcdefghijklmnop.0123456789abcdefghijABCDEFGHIJ0123456789abc';

    protected const PUSH = '0b7d6a1c-6f0e-4a0b-9d6e-2f8a5c3e1b47';

    protected string $lang;

    /** @var list<array{method: string, path: string, query: array<string, string>, body: mixed, headers: array<string, string>}> */
    protected array $calls = [];

    /** @var array<string, mixed> what a finish answers */
    protected array $finish = ['check' => false, 'files' => [], 'languages' => [], 'fill' => null];

    /** @var list<array<string, mixed>> what fills answer, one a call (the last one stays) */
    protected array $fills = [];

    /** @var array<string, array<string, string>> what a pull answers: file => language => the body */
    protected array $pulls = [];

    /** @var array{status: int, body: array<string, mixed>}|null answers every call with this instead */
    protected ?array $refuse = null;

    protected function getPackageProviders($app): array
    {
        return [TranslationsServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->lang = sys_get_temp_dir().'/mybeast-translations-lang-'.bin2hex(random_bytes(4));
        $app->useLangPath($this->lang);
        $app['config']->set('app.fallback_locale', 'en');
        $app['config']->set('mybeast-translations.url', 'https://services.example.test/translations/');
        $app['config']->set('mybeast-translations.secret', self::SECRET);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->file('en/auth.php', "<?php\n\nreturn [\n    'failed' => 'These credentials do not match.',\n    'throttle' => 'Too many attempts. Try again in :seconds seconds.',\n];\n");
        $this->file('en/mail/lease.php', "<?php\n\nreturn ['subject' => 'Your lease', 'lines' => ['hello' => 'Hello :name', 'apples' => ':count apple|:count apples']];\n");
        $this->file('en.json', "{\n    \"Pay the rent\": \"Pay the rent\"\n}\n");
        $this->file('fi/auth.php', "<?php\n\nreturn ['failed' => 'Tunnukset eivät täsmää.'];\n");
        $this->file('fi.json', "{\"Pay the rent\": \"Maksa vuokra\"}\n");
        $this->file('pt_BR/auth.php', "<?php\n\nreturn ['failed' => 'Credenciais inválidas.'];\n");
        $this->file('vendor/pkg/en/words.php', "<?php\n\nreturn ['a' => 'A package\\'s own'];\n");

        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->answer($request));
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->lang);
        parent::tearDown();
    }

    protected function file(string $path, string $content): void
    {
        $files = new Filesystem;
        $files->ensureDirectoryExists(dirname("{$this->lang}/{$path}"));
        $files->put("{$this->lang}/{$path}", $content);
    }

    /** @return list<array{method: string, path: string, query: array<string, string>, body: mixed, headers: array<string, string>}> */
    protected function sent(string $method, string $path): array
    {
        return array_values(array_filter($this->calls, static fn (array $call): bool => $call['method'] === $method && $call['path'] === $path));
    }

    private function answer(Request $request): mixed
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $path = (string) preg_replace('#^/translations/api/v1/#', '', (string) parse_url($request->url(), PHP_URL_PATH));
        $body = $request->body();

        if (str_contains(strtolower($request->header('Content-Encoding')[0] ?? ''), 'gzip')) {
            $body = (string) gzdecode($body);
        }

        $this->calls[] = [
            'method' => $request->method(),
            'path' => $path,
            'query' => $query,
            'body' => json_decode($body, true),
            'headers' => ['authorization' => $request->header('Authorization')[0] ?? '', 'encoding' => $request->header('Content-Encoding')[0] ?? '', 'agent' => $request->header('User-Agent')[0] ?? ''],
        ];

        if ($this->refuse !== null) {
            return Http::response($this->refuse['body'], $this->refuse['status']);
        }

        return match (true) {
            $request->method() === 'POST' && $path === 'strings/pushes' => Http::response(['id' => self::PUSH, 'check' => (bool) (json_decode($body, true)['check'] ?? false)], 201),
            $request->method() === 'PUT' && $path === 'strings/pushes/'.self::PUSH.'/files' => Http::response(['file' => $query['file'], 'language' => $query['language'], 'strings' => count((array) json_decode($body, true))]),
            $request->method() === 'POST' && $path === 'strings/pushes/'.self::PUSH.'/finish' => Http::response($this->finish),
            $request->method() === 'GET' && $path === 'strings/files' => Http::response(['files' => array_map(fn (string $file): array => ['file' => $file, 'format' => str_ends_with($file, '.json') ? 'laravel-json' : 'laravel', 'languages' => array_keys($this->pulls[$file]), 'strings' => 1], array_keys($this->pulls))]),
            $request->method() === 'GET' && $path === 'strings/pull' => isset($this->pulls[$query['file']][$query['language']])
                ? Http::response($this->pulls[$query['file']][$query['language']], 200, ['Content-Type' => 'application/json'])
                : Http::response(['message' => 'The project has no file called '.$query['file'].'.', 'type' => 'file_not_found'], 404),
            $request->method() === 'GET' && preg_match('#^strings/fills/\d+$#', $path) === 1 => Http::response(count($this->fills) > 1 ? array_shift($this->fills) : $this->fills[0]),
            $request->method() === 'GET' && $path === 'strings' => Http::response(['source' => 'en', 'strings' => 4, 'languages' => [['language' => 'fi', 'mode' => 'use-at-once', 'missing' => 1, 'machine' => 2, 'reviewed' => 1, 'outdated' => 0, 'needs_person' => 0]], 'fill' => null]),
            default => Http::response(['message' => 'no such route in the stand-in'], 404),
        };
    }
}
