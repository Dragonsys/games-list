<?php

declare(strict_types=1);

namespace GamesList\Wiki;

/** The lines the wiki bot tool prints, kept apart from the network code so they can be tested. */
final class BotReport
{
    /** The rights that matter to a bot that edits and uploads; edit-* are the namespace rights of docs/WIKI.md. */
    private const array RIGHTS = [
        'edit', 'createpage', 'createtalk', 'minoredit', 'move', 'movefile', 'delete', 'undelete', 'upload', 'reupload',
        'reupload-own', 'reupload-shared', 'upload_by_url', 'writeapi', 'apihighlimits', 'bot', 'autopatrol',
        'suppressredirect', 'editprotected', 'purge',
    ];

    public static function saved(string $title, bool $new, bool $unchanged): string
    {
        return 'saved ' . $title . ' (' . ($new ? 'new' : ($unchanged ? 'no change' : 'changed')) . ')';
    }

    /**
     * @param array<string, mixed> $info the `userinfo` part of an API answer
     * @return list<string>
     */
    public static function whoami(array $info): array
    {
        $name = is_string($info['name'] ?? null) ? $info['name'] : '(unknown)';
        $groups = self::strings($info['groups'] ?? []);
        $rights = array_values(array_filter(
            self::strings($info['rights'] ?? []),
            static fn(string $right): bool => in_array($right, self::RIGHTS, true) || str_starts_with($right, 'edit-'),
        ));
        sort($rights);
        $lines = ['user: ' . $name];
        if (($info['anon'] ?? false) === true) {
            $lines[] = 'warning: the wiki sees this session as not signed in';
        }
        $lines[] = 'groups: ' . ($groups === [] ? '(none)' : implode(', ', $groups));
        $lines[] = 'rights: ' . ($rights === [] ? '(none of the editing rights)' : implode(', ', $rights));
        return $lines;
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }
}
