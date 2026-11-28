<?php

declare(strict_types=1);

namespace Nitzer\Effect;

/** Text appears out of the background: background color, then $colors in order, then the text's own color. */
final class FadeIn extends Fade
{
    protected function reversed(): bool
    {
        return false;
    }
}
