<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/** What an assistant changed in the draft, one change after another, that can still be undone. */
final readonly class AssistantRun
{
    /**
     * @param bool $editedSince whether a person changed the draft afterwards: undoing takes that away too
     * @param string $revision identifies the draft as it is now
     */
    public function __construct(
        public \DateTimeImmutable $changedAt,
        public bool $editedSince,
        public string $revision,
    ) {
    }
}
