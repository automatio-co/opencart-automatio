<?php

declare(strict_types=1);

namespace Automatio;

/**
 * Calls the Automatio API (https://automatio.ai/api-docs).
 *
 * No method except waitForTask() and runTask() waits longer than one request, so the
 * others are safe to call while a page is built.
 */
class Client
{
    public const VERSION = '1.1.1';
    public const BASE_URL = 'https://automatio.ai/api/v1';
    public const KEYS_URL = 'https://automatio.ai/integrations?tab=api-keys';

    /** @var string */
    private $key;

    /** @var string */
    private $userAgent;

    /** @var callable(string, string, array<string, string>, string|null, int): array{0: int, 1: string} */
    private $transport;

    /**
     * @param string        $key       An Automatio API key.
     * @param callable|null $transport Sends one request with your own HTTP client. It gets the method, the
     *                                 address, the headers (name => value), the body or null and the time
     *                                 limit in seconds, and returns [HTTP status, body]. It must not follow
     *                                 redirects, because the key goes to automatio.ai only.
     * @param string        $app       Names your program in the User-Agent, for example "my-plugin/1.2".
     */
    public function __construct(string $key, ?callable $transport = null, string $app = '')
    {
        $this->key = trim($key);
        $this->transport = $transport ?? [self::class, 'curl'];
        $this->userAgent = trim('automatio-php/' . self::VERSION . ' ' . $app);
    }

    /**
     * What the key may do and its limits. Free, so it is the call that tests a key.
     *
     * @return array<string, mixed>
     */
    public function key(): array
    {
        return $this->request('GET', '/me', null, 20);
    }

    /**
     * Starts a task and returns at once. The same $idempotencyKey always means the same task, so
     * after a broken connection call it again with the same value: a second task is never started.
     *
     * @param string $goal            What the agent should do, in plain words.
     * @param string $idempotencyKey  Your own value for this task; see newIdempotencyKey().
     * @param array{conversationId?: string, model?: string} $options
     */
    public function startTask(string $goal, string $idempotencyKey, array $options = []): Task
    {
        if (trim($goal) === '' || trim($idempotencyKey) === '') {
            throw new AutomatioException('A task needs a goal and an idempotency key.', 400);
        }
        $body = ['goal' => $goal, 'idempotencyKey' => $idempotencyKey];
        foreach (['conversationId', 'model'] as $name) {
            if (!empty($options[$name])) {
                $body[$name] = $options[$name];
            }
        }
        return new Task($this->request('POST', '/agent', $body, 30));
    }

    public function getTask(string $id): Task
    {
        if ($id === '') {
            throw new AutomatioException('A task id is missing.', 400);
        }
        return new Task(['jobId' => $id] + $this->request('GET', '/agent/' . rawurlencode($id), null, 20));
    }

    /**
     * Looks at a task until it ends or $maxSeconds have passed. The task itself keeps running after that:
     * check hasEnded(). For a console command or a queue worker, not for a page.
     */
    public function waitForTask(string $id, int $maxSeconds = 600, int $pollSeconds = 5): Task
    {
        $deadline = time() + $maxSeconds;
        $failures = 0;
        for (;;) {
            try {
                $task = $this->getTask($id);
                $failures = 0;
                if ($task->hasEnded() || time() + $pollSeconds > $deadline) {
                    return $task;
                }
            } catch (AutomatioException $e) {
                $passes = !$e->wasRefused() || $e->getStatus() === 429;
                if (!$passes || ++$failures > 5 || time() + $pollSeconds > $deadline) {
                    throw $e;
                }
            }
            sleep(max(1, $pollSeconds));
        }
    }

    /** Starts a task and waits for it. For a console command or a queue worker, not for a page. */
    public function runTask(string $goal, int $maxSeconds = 600, ?string $idempotencyKey = null): Task
    {
        $idempotencyKey = $idempotencyKey ?? self::newIdempotencyKey();
        try {
            $task = $this->startTask($goal, $idempotencyKey);
        } catch (AutomatioException $e) {
            if ($e->wasRefused()) {
                throw $e;
            }
            sleep(2);
            $task = $this->startTask($goal, $idempotencyKey);
        }
        return $task->hasEnded() ? $this->getTask($task->id) : $this->waitForTask($task->id, $maxSeconds);
    }

    /**
     * Searches the web. Each result has `title`, `url`, `description` and sometimes `date`.
     *
     * @param array{country?: string, language?: string, location?: string} $options
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $query, array $options = []): array
    {
        $data = $this->tool('web_search', ['query' => $query] + $options);
        return isset($data['results']) && is_array($data['results']) ? array_values($data['results']) : [];
    }

    /**
     * Reads one page. Returns `url`, `title` and `content`, the main text as Markdown.
     *
     * @return array<string, mixed>
     */
    public function readPage(string $url): array
    {
        return $this->tool('web_read_url', ['url' => $url]);
    }

    /**
     * Takes a picture of a page. Returns `screenshotUrl`, `title` and `expiresAt`: the link stops working then.
     *
     * @param array<string, mixed> $options For example ['fullPage' => true, 'device' => 'mobile'].
     *
     * @return array<string, mixed>
     */
    public function screenshot(string $url, array $options = []): array
    {
        return $this->tool('web_screenshot', ['url' => $url] + $options);
    }

    public static function newIdempotencyKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function tool(string $name, array $params): array
    {
        $answer = $this->request('POST', '/tools/' . $name, $params, 90);
        if (!isset($answer['data']) || !is_array($answer['data'])) {
            throw new AutomatioException('Automatio returned an answer without data.');
        }
        return $answer['data'];
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body, int $timeout): array
    {
        if ($this->key === '') {
            throw new AutomatioException('No Automatio API key is set. Make one at ' . self::KEYS_URL . '.', 401);
        }
        $headers = [
            'Authorization' => 'Bearer ' . $this->key,
            'Accept' => 'application/json',
            'User-Agent' => $this->userAgent,
        ];
        $json = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json === false) {
                throw new AutomatioException('The request could not be written as JSON.', 400);
            }
        }
        [$status, $text] = ($this->transport)($method, self::baseUrl() . $path, $headers, $json, $timeout);
        $answer = json_decode($text, true);
        if ($status >= 200 && $status < 300 && is_array($answer) && ($answer['success'] ?? true) !== false) {
            return $answer;
        }
        throw new AutomatioException(
            self::sentence($status, $answer),
            $status,
            is_array($answer) && isset($answer['code']) && is_string($answer['code']) ? $answer['code'] : ''
        );
    }

    /** The API's address. A test server can take its place through the environment variable AUTOMATIO_BASE_URL. */
    private static function baseUrl(): string
    {
        $url = getenv('AUTOMATIO_BASE_URL');
        return is_string($url) && $url !== '' ? rtrim($url, '/') : self::BASE_URL;
    }

    /**
     * Automatio says what was refused (`error`) and what fixes it (`remedy.action`).
     *
     * @param mixed $answer
     */
    private static function sentence(int $status, $answer): string
    {
        if (is_array($answer) && !empty($answer['error']) && is_string($answer['error'])) {
            $action = $answer['remedy']['action'] ?? '';
            return rtrim($answer['error'], '. ') . '.' . (is_string($action) && $action !== '' ? ' ' . $action : '');
        }
        switch ($status) {
            case 401:
                return 'Automatio does not accept this API key.';
            case 402:
                return 'The Automatio account or the key has no credits left.';
            case 403:
                return 'This API key may not do that.';
            case 429:
                return 'Too many requests. Wait a minute and try again.';
            default:
                return 'Automatio could not answer (code ' . $status . '). Try again in a moment.';
        }
    }

    /**
     * @param non-empty-string      $method
     * @param non-empty-string      $url
     * @param array<string, string> $headers
     *
     * @return array{0: int, 1: string}
     */
    private static function curl(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $handle = curl_init();
        curl_setopt_array($handle, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => strncmp($url, 'https://', 8) === 0 ? CURLPROTO_HTTPS : CURLPROTO_HTTP,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }
        $text = curl_exec($handle);
        if (!is_string($text)) {
            throw new AutomatioException('Automatio could not be reached: ' . curl_error($handle) . '.');
        }
        return [(int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $text];
    }
}
