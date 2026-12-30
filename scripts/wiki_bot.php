<?php

declare(strict_types=1);

/*
 * Lets a session on my PC look after its own pages on the site's wiki, through its game family's bot account
 * (docs/WIKI.md, "Bot accounts for the sessions"). It runs on my PC only; the deploy leaves it out.
 *
 *   php scripts/wiki_bot.php --bot NAME whoami
 *   php scripts/wiki_bot.php --bot NAME get "LoGD:Forest"
 *   php scripts/wiki_bot.php --bot NAME put "LoGD:Forest" forest.wiki --summary "Add the monster table"
 *   php scripts/wiki_bot.php --bot NAME upload dragon.webp "Green dragon.webp" --description-file dragon.txt
 *   php scripts/wiki_bot.php --bot NAME delete "LoGD:Old page" --reason "Moved"
 *
 * Exit status: 0 done, 1 the wiki or the setup refused, 2 wrong use, 3 the page does not exist (get).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use GamesList\Wiki\BotArguments;
use GamesList\Wiki\BotConfig;
use GamesList\Wiki\BotProblem;
use GamesList\Wiki\BotReport;
use GamesList\Wiki\CurlHttp;
use GamesList\Wiki\WikiClient;

require dirname(__DIR__) . '/src/autoload.php';

/** The text of a local file, which has to be readable and valid UTF-8. */
function readTextFile(string $path): string
{
    if (!is_file($path) || !is_readable($path)) {
        throw new BotProblem('The file ' . $path . ' cannot be read.');
    }
    $text = file_get_contents($path);
    if ($text === false) {
        throw new BotProblem('The file ' . $path . ' cannot be read.');
    }
    if (!mb_check_encoding($text, 'UTF-8')) {
        throw new BotProblem('The file ' . $path . ' is not UTF-8 text.');
    }
    return $text;
}

/** The value of an environment variable, or null when it is not set or empty. */
function envValue(string $name): ?string
{
    $value = getenv($name);
    return $value === false || $value === '' ? null : $value;
}

/**
 * @param list<string> $arguments
 * @return int the exit status
 */
function runBot(array $arguments): int
{
    if ($arguments === [] || in_array($arguments[0], ['--help', '-h', 'help'], true)) {
        echo BotArguments::USAGE, "\n";
        return $arguments === [] ? BotProblem::USAGE : 0;
    }
    $args = BotArguments::parse($arguments);
    $dir = BotConfig::resolveDir($args->option('config-dir'), envValue('WIKI_BOTS_DIR'), envValue('HOME') ?? envValue('USERPROFILE'));
    $api = BotConfig::resolveApi($args->option('api'), envValue('WIKI_API'));
    $config = BotConfig::load($dir, (string) $args->option('bot'), $api);

    try {
        $client = new WikiClient(
            $config,
            (new CurlHttp($api))(...),
            static function (int $seconds): void {
                sleep($seconds);
            },
        );
        $client->login();
        return executeCommand($client, $args);
    } catch (BotProblem $e) {
        throw new BotProblem($config->redact($e->getMessage()), $e->getCode());
    } catch (Throwable $e) {
        throw new BotProblem($config->redact('Unexpected ' . $e::class . ': ' . $e->getMessage()));
    }
}

function executeCommand(WikiClient $client, BotArguments $args): int
{
    [$first, $second] = [$args->positional[0] ?? '', $args->positional[1] ?? ''];
    switch ($args->command) {
        case 'whoami':
            echo implode("\n", BotReport::whoami($client->userInfo())), "\n";
            return 0;

        case 'get':
            $text = $client->read($first);
            if ($text === null) {
                throw new BotProblem('There is no page called "' . $first . '".', BotProblem::MISSING);
            }
            echo $text;
            return 0;

        case 'put':
            echo $client->write($first, readTextFile($second), $args->option('summary') ?? ''), "\n";
            return 0;

        case 'upload':
            return uploadFile($client, $args, $first, $second);

        default:   // delete: BotArguments allows nothing else
            echo $client->delete($first, (string) $args->option('reason')), "\n";
            return 0;
    }
}

function uploadFile(WikiClient $client, BotArguments $args, string $path, string $given): int
{
    $name = str_replace('_', ' ', (string) preg_replace('/^\s*File:/i', '', $given));
    if ($name === '' || preg_match('~[/\\\\#<>\[\]|{}:]~', $name) === 1) {
        throw new BotProblem('"' . $given . '" is not a usable file name.', BotProblem::USAGE);
    }
    if (!is_file($path) || !is_readable($path)) {
        throw new BotProblem('The file ' . $path . ' cannot be read.');
    }
    $description = $args->option('description-file');
    $existing = $client->fileHash($name);
    $replacing = false;
    if ($existing !== null) {
        if (hash_equals($existing, (string) sha1_file($path))) {
            echo 'File:' . $name . ' is already on the wiki with the same content; nothing to do.' . "\n";
            return 0;
        }
        if (!$args->flag('replace')) {
            throw new BotProblem('File:' . $name . ' already exists with different content. Add --replace to overwrite it.');
        }
        $replacing = true;
    }
    echo $client->upload($path, $name, $description === null ? '' : readTextFile($description), $args->option('summary') ?? '', $replacing), "\n";
    return 0;
}

try {
    /** @var list<string> $argv */
    $argv = $_SERVER['argv'] ?? [];
    exit(runBot(array_slice($argv, 1)));
} catch (BotProblem $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    if ($e->getCode() === BotProblem::USAGE) {
        fwrite(STDERR, "Run the script with --help for the usage.\n");
    }
    exit($e->getCode() > 0 ? $e->getCode() : BotProblem::FAILED);
}
