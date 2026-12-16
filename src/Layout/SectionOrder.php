<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

final class SectionOrder
{
    /**
     * The stored order, with the sections it does not know: one a plugin installed later goes right
     * after the section that precedes it in code, so it lands where its author meant.
     *
     * @param list<string> $code the sections configured in code, in their order
     * @param list<string> $stored
     * @param list<string> $added the sections the merchant added
     *
     * @return list<string>
     */
    public static function merge(array $code, array $stored, array $added): array
    {
        $result = array_values(array_unique(array_filter(
            $stored,
            static fn (string $name): bool => in_array($name, $code, true) || in_array($name, $added, true),
        )));

        foreach ($code as $index => $name) {
            if (in_array($name, $result, true)) {
                continue;
            }

            $position = 0;
            for ($previous = $index - 1; $previous >= 0; --$previous) {
                $found = array_search($code[$previous], $result, true);
                if (false !== $found) {
                    $position = $found + 1;

                    break;
                }
            }
            array_splice($result, $position, 0, [$name]);
        }

        return [...$result, ...array_values(array_diff($added, $result))];
    }
}
