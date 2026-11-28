<?php

declare(strict_types=1);

namespace Nitzer\Effect;

/**
 * Text disappears into the background: the text's own color, then $colors in reverse order, then the background.
 * Pass the same $colors you gave FadeIn and it retraces the same steps.
 */
final class FadeOut extends Fade
{
    protected function reversed(): bool
    {
        return true;
    }
}
