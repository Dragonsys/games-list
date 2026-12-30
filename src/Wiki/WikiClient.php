<?php

declare(strict_types=1);

namespace GamesList\Wiki;

use Closure;

/**
 * Talks to a MediaWiki API as one bot: signs in with a bot password, then reads and writes pages and files. The
 * network is a closure, `fn(string $method, array $fields): string` that returns the answer's body, so the flow can be
 * tried without a wiki. Every error message goes through BotConfig::redact().
 */
final class WikiClient
{
    private const int MAX_TRIES = 5;

    private ?string $csrf = null;

    /** @param Closure(string, array<string, mixed>): string $http */
    public function __construct(
        private readonly BotConfig $config,
        private readonly Closure $http,
        private readonly Closure $sleep,
    ) {
    }

    public function login(): void
    {
        $token = $this->string($this->call('GET', ['action' => 'query', 'meta' => 'tokens', 'type' => 'login']), ['query', 'tokens', 'logintoken']);
        $answer = $this->call('POST', [
            'action' => 'login',
            'lgname' => $this->config->user,
            'lgpassword' => $this->config->password(),
            'lgtoken' => $token,
        ]);
        $login = is_array($answer['login'] ?? null) ? $answer['login'] : [];
        if (($login['result'] ?? '') !== 'Success') {
            $reason = is_string($login['reason'] ?? null) ? ': ' . $login['reason'] : '';
            throw new BotProblem($this->config->redact('Signing in as ' . $this->config->user . ' failed' . $reason . '. Check the user and password in the bot\'s file.'));
        }
    }

    /** @return array<string, mixed> */
    public function userInfo(): array
    {
        $answer = $this->call('GET', ['action' => 'query', 'meta' => 'userinfo', 'uiprop' => 'groups|rights']);
        $query = is_array($answer['query'] ?? null) ? $answer['query'] : [];
        $info = $query['userinfo'] ?? null;
        if (!is_array($info)) {
            throw new BotProblem('The wiki gave no information about the signed-in user.');
        }
        /** @var array<string, mixed> $info */
        return $info;
    }

    /** The page's wikitext, or null when there is no such page. */
    public function read(string $title): ?string
    {
        $answer = $this->call('GET', ['action' => 'query', 'prop' => 'revisions', 'rvprop' => 'content', 'rvslots' => 'main', 'titles' => $title]);
        $page = $this->firstPage($answer);
        if (($page['invalid'] ?? false) === true) {
            throw new BotProblem('"' . $title . '" is not a valid page title.');
        }
        if (($page['missing'] ?? false) === true) {
            return null;
        }
        $text = $this->string($page, ['revisions', 0, 'slots', 'main', 'content']);
        return $text;
    }

    /** @return string the line to print, such as "saved Main Page (changed)" */
    public function write(string $title, string $text, string $summary): string
    {
        $answer = $this->call('POST', [
            'action' => 'edit',
            'title' => $title,
            'text' => $text,
            'summary' => $summary,
            'token' => $this->token(),
        ]);
        $edit = is_array($answer['edit'] ?? null) ? $answer['edit'] : [];
        if (($edit['result'] ?? '') !== 'Success') {
            throw new BotProblem('The wiki did not save "' . $title . '": ' . $this->describe($edit));
        }
        $saved = is_string($edit['title'] ?? null) ? $edit['title'] : $title;
        return BotReport::saved($saved, ($edit['new'] ?? false) === true, ($edit['nochange'] ?? false) === true);
    }

    public function delete(string $title, string $reason): string
    {
        $answer = $this->call('POST', ['action' => 'delete', 'title' => $title, 'reason' => $reason, 'token' => $this->token()]);
        if (!is_array($answer['delete'] ?? null)) {
            throw new BotProblem('The wiki did not confirm deleting "' . $title . '".');
        }
        return 'deleted ' . $title;
    }

    /**
     * The sha1 of a file already on the wiki under that name, or null when there is none.
     *
     * @param string $name the file's name without the File: prefix
     */
    public function fileHash(string $name): ?string
    {
        $answer = $this->call('GET', ['action' => 'query', 'prop' => 'imageinfo', 'iiprop' => 'sha1', 'titles' => 'File:' . $name]);
        $page = $this->firstPage($answer);
        if (($page['missing'] ?? false) === true || !isset($page['imageinfo'])) {
            return null;
        }
        return $this->string($page, ['imageinfo', 0, 'sha1']);
    }

    /** @return string the line to print */
    public function upload(string $path, string $name, string $description, string $summary, bool $replacing): string
    {
        $fields = [
            'action' => 'upload',
            'filename' => $name,
            'file' => new \CURLFile($path, null, $name),
            'comment' => $summary,
            'token' => $this->token(),
        ];
        if ($description !== '') {
            $fields['text'] = $description;
        }
        if ($replacing) {
            $fields['ignorewarnings'] = '1';
        }
        $answer = $this->call('POST', $fields);
        $upload = is_array($answer['upload'] ?? null) ? $answer['upload'] : [];
        if (($upload['result'] ?? '') !== 'Success') {
            $warnings = is_array($upload['warnings'] ?? null) ? ' (warnings: ' . implode(', ', array_map(static fn(mixed $key): string => (string) $key, array_keys($upload['warnings']))) . ')' : '';
            throw new BotProblem('The wiki did not take the file File:' . $name . $warnings . '.');
        }
        return 'uploaded File:' . $name . ($replacing ? ' (replaced)' : ' (new)');
    }

    private function token(): string
    {
        return $this->csrf ??= $this->string($this->call('GET', ['action' => 'query', 'meta' => 'tokens']), ['query', 'tokens', 'csrftoken']);
    }

    /**
     * One API request, repeated a few times while the wiki says its database servers are lagging.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function call(string $method, array $fields): array
    {
        $fields += ['format' => 'json', 'formatversion' => '2', 'maxlag' => '5'];
        for ($try = 1;; $try++) {
            try {
                $body = ($this->http)($method, $fields);
            } catch (BotProblem $e) {
                throw new BotProblem($this->config->redact($e->getMessage()), $e->getCode());
            }
            $answer = json_decode($body, true);
            if (!is_array($answer)) {
                throw new BotProblem('The wiki did not answer with JSON; is the API address right?');
            }
            $error = $answer['error'] ?? null;
            if ($error === null) {
                /** @var array<string, mixed> $answer */
                return $answer;
            }
            $code = is_array($error) && is_string($error['code'] ?? null) ? $error['code'] : 'unknown';
            if ($code === 'maxlag' && $try < self::MAX_TRIES) {
                ($this->sleep)(2 * $try);
                continue;
            }
            throw new BotProblem($this->config->redact('The wiki refused: ' . $code . ' - ' . (is_array($error) && is_string($error['info'] ?? null) ? $error['info'] : 'no details')));
        }
    }

    /**
     * @param array<string, mixed> $answer
     * @return array<string, mixed>
     */
    private function firstPage(array $answer): array
    {
        $query = is_array($answer['query'] ?? null) ? $answer['query'] : [];
        $pages = is_array($query['pages'] ?? null) ? $query['pages'] : [];
        $page = $pages[0] ?? null;
        if (!is_array($page)) {
            throw new BotProblem('The wiki gave no page in its answer.');
        }
        /** @var array<string, mixed> $page */
        return $page;
    }

    /** @param array<mixed> $edit */
    private function describe(array $edit): string
    {
        $parts = [];
        foreach (['result', 'code', 'info'] as $key) {
            if (is_string($edit[$key] ?? null)) {
                $parts[] = $edit[$key];
            }
        }
        return $this->config->redact($parts === [] ? 'no details' : implode(' - ', $parts));
    }

    /**
     * The string at the end of a path of keys, or a problem when the answer does not have one.
     *
     * @param array<string, mixed> $data
     * @param list<int|string> $path
     */
    private function string(array $data, array $path): string
    {
        $value = $data;
        foreach ($path as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                throw new BotProblem('The wiki\'s answer was missing ' . implode('.', array_map('strval', $path)) . '.');
            }
            $value = $value[$key];
        }
        if (!is_string($value)) {
            throw new BotProblem('The wiki\'s answer had an unexpected ' . implode('.', array_map('strval', $path)) . '.');
        }
        return $value;
    }
}
