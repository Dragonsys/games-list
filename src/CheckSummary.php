<?php

declare(strict_types=1);

namespace GamesList;

/** What one run of the check job did. */
final class CheckSummary
{
    public int $checked = 0;
    public int $updated = 0;
    public int $notAnswering = 0;
    public int $removed = 0;
    public int $left = 0;

    /** @var list<string> One line for each game that was removed or failed. */
    public array $notes = [];

    public function line(): string
    {
        return "checked {$this->checked}, updated {$this->updated}, marked not answering {$this->notAnswering}, "
            . "removed {$this->removed}, left for next run {$this->left}";
    }
}
