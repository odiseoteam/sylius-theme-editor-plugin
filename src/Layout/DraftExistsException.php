<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/** Restoring a version would replace changes nobody published. */
final class DraftExistsException extends \RuntimeException
{
}
