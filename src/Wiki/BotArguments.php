<?php

declare(strict_types=1);

namespace GamesList\Wiki;

/** The command line of scripts/wiki_bot.php, split into the command, its positional values and its options. */
final class BotArguments
{
    public const string USAGE = "Usage: php scripts/wiki_bot.php --bot NAME [--config-dir DIR] [--api URL] COMMAND ...\n"
        . "\n"
        . "Commands:\n"
        . "  whoami                                  show who the bot is signed in as, its groups and editing rights\n"
        . "  get TITLE                               print a page's wikitext (exit 3 if the page does not exist)\n"
        . "  put TITLE FILE [--summary TEXT]         save a file's text as a page, new or replacing\n"
        . "  upload FILE NAME [--description-file F] [--summary TEXT] [--replace]\n"
        . "                                          upload FILE as File:NAME; --replace allows overwriting different content\n"
        . "  delete TITLE --reason TEXT              delete a page (the account must be allowed to)\n"
        . "\n"
        . "The bot's sign-in is read from DIR/NAME.ini with the keys user and password. DIR is --config-dir, else the\n"
        . "environment variable WIKI_BOTS_DIR, else ~/.wiki. The API address is --api, else WIKI_API, else\n"
        . "https://games.dragonsys.org/wiki/api.php.";

    /** How many positional values each command takes, and the options it accepts besides the shared ones. */
    private const array COMMANDS = [
        'whoami' => ['count' => 0, 'options' => []],
        'get' => ['count' => 1, 'options' => []],
        'put' => ['count' => 2, 'options' => ['summary']],
        'upload' => ['count' => 2, 'options' => ['summary', 'description-file', 'replace']],
        'delete' => ['count' => 1, 'options' => ['reason']],
    ];

    private const array SHARED = ['bot', 'config-dir', 'api'];
    private const array FLAGS = ['replace'];

    /**
     * @param list<string> $positional
     * @param array<string, string> $options
     */
    private function __construct(
        public readonly string $command,
        public readonly array $positional,
        public readonly array $options,
    ) {
    }

    public function option(string $name): ?string
    {
        return $this->options[$name] ?? null;
    }

    public function flag(string $name): bool
    {
        return isset($this->options[$name]);
    }

    /** @param list<string> $arguments the command line without the script's own name */
    public static function parse(array $arguments): self
    {
        $options = [];
        $words = [];
        $count = count($arguments);
        for ($i = 0; $i < $count; $i++) {
            $argument = $arguments[$i];
            if ($argument === '--') {
                array_push($words, ...array_slice($arguments, $i + 1));
                break;
            }
            if (!str_starts_with($argument, '--')) {
                $words[] = $argument;
                continue;
            }
            $name = substr($argument, 2);
            $value = null;
            if (($equals = strpos($name, '=')) !== false) {
                $value = substr($name, $equals + 1);
                $name = substr($name, 0, $equals);
            }
            if (in_array($name, self::FLAGS, true)) {
                if ($value !== null) {
                    throw BotProblem::usage('--' . $name . ' takes no value.');
                }
                $options[$name] = '1';
                continue;
            }
            if ($value === null) {
                if (!array_key_exists($i + 1, $arguments)) {
                    throw BotProblem::usage('--' . $name . ' needs a value.');
                }
                $value = $arguments[++$i];
            }
            $options[$name] = $value;
        }

        $command = array_shift($words);
        if ($command === null) {
            throw BotProblem::usage('Give a command: whoami, get, put, upload or delete.');
        }
        if (!isset(self::COMMANDS[$command])) {
            throw BotProblem::usage('Unknown command "' . $command . '".');
        }
        $spec = self::COMMANDS[$command];
        foreach (array_keys($options) as $name) {
            if (!in_array($name, [...self::SHARED, ...$spec['options']], true)) {
                throw BotProblem::usage('--' . $name . ' is not an option of "' . $command . '".');
            }
        }
        if (count($words) !== $spec['count']) {
            throw BotProblem::usage('"' . $command . '" takes ' . $spec['count'] . ' value' . ($spec['count'] === 1 ? '' : 's') . ', and ' . count($words) . ' ' . (count($words) === 1 ? 'was' : 'were') . ' given.');
        }
        if (($options['bot'] ?? '') === '') {
            throw BotProblem::usage('--bot NAME is required.');
        }
        if ($command === 'delete' && ($options['reason'] ?? '') === '') {
            throw BotProblem::usage('"delete" needs --reason.');
        }
        return new self($command, $words, $options);
    }
}
