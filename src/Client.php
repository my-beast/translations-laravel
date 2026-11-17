<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * My Beast Translations' strings API, as the three commands call it (my-beast.com/docs/translations): a push started,
 * each file sent as its lines, then finished; a file pulled in one language; how the strings stand. Every refusal is
 * a Refused with the service's own words.
 */
class Client
{
    public const VERSION = '0.1.0';

    public function __construct(
        private readonly Factory $http,
        private readonly ?string $url,
        private readonly ?string $secret,
        private readonly int $timeout = 300,
    ) {}

    /**
     * @param  array{check?: bool, prune?: bool, existing?: string, branch?: ?string}  $options
     * @return string the push's id
     */
    public function start(array $options): string
    {
        return (string) $this->took($this->request()->post('strings/pushes', array_filter($options, static fn (mixed $value): bool => $value !== null)), 201)->json('id');
    }

    /**
     * One file of the push in one language: its lines, as JSON, sent as gzip.
     *
     * @param  array<array-key, mixed>  $lines  as the app's loader read them (a group's may be nested)
     * @return int how many strings the service read in it
     */
    public function file(string $push, string $file, string $language, string $format, array $lines): int
    {
        $body = (string) json_encode((object) $lines, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $query = http_build_query(['file' => $file, 'language' => $language, 'format' => $format]);
        $request = $this->request();

        if (function_exists('gzencode')) {
            $body = (string) gzencode($body, 6);
            $request = $request->withHeaders(['Content-Encoding' => 'gzip']);
        }

        return (int) $this->took($request->withBody($body, 'application/json')->put("strings/pushes/{$push}/files?{$query}"), 200)->json('strings');
    }

    /** @return array<string, mixed> what the push did - or, for a check, what it found */
    public function finish(string $push): array
    {
        return (array) $this->took($this->request()->post("strings/pushes/{$push}/finish"), 200)->json();
    }

    /** @return list<array{file: string, format: string, languages: list<string>, strings: int}> */
    public function files(): array
    {
        return array_values((array) $this->took($this->request()->get('strings/files'), 200)->json('files'));
    }

    /** One file in one language, as the service writes it: JSON. */
    public function pull(string $file, string $language): string
    {
        return $this->took($this->request()->get('strings/pull', ['file' => $file, 'language' => $language]), 200)->body();
    }

    /** @return array<string, mixed> */
    public function standing(): array
    {
        return (array) $this->took($this->request()->get('strings'), 200)->json();
    }

    /** @return array<string, mixed> */
    public function fill(int $id): array
    {
        return (array) $this->took($this->request()->get("strings/fills/{$id}"), 200)->json();
    }

    private function request(): PendingRequest
    {
        if (! is_string($this->url) || trim($this->url) === '') {
            throw new Refused('MYBEAST_TRANSLATIONS_URL is not set (e.g. https://services.my-beast.com/translations).');
        }

        if (! is_string($this->secret) || trim($this->secret) === '') {
            throw new Refused('MYBEAST_TRANSLATIONS_SECRET is not set (a server key: the project\'s Settings → Keys).');
        }

        return $this->http->baseUrl(rtrim($this->url, '/').'/api/v1')
            ->withToken($this->secret)
            ->acceptJson()
            ->withUserAgent('mybeast-translations-laravel/'.self::VERSION)
            ->timeout(max(5, $this->timeout))
            ->connectTimeout(10);
    }

    private function took(Response $response, int $status): Response
    {
        if ($response->status() === $status) {
            return $response;
        }

        $message = $response->json('message');

        throw new Refused(match (true) {
            $response->status() === 401 => 'The secret was refused: revoked, mistyped, or not a Translations key of '.$this->url.'.',
            $response->status() === 413 => 'A file is larger than '.$this->url.' takes.',
            $response->status() === 429 => 'Too many calls just now. Try again in a minute.',
            is_string($message) && $message !== '' => $message,
            default => $this->url.' answered '.$response->status().'.',
        }, $response->status(), is_string($response->json('type')) ? $response->json('type') : null);
    }
}
