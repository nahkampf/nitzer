<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * No key (or click) for the Config idle time: Input::poll() throws it, which also ends a Loop. Catch it to say
 * goodbye before hanging up; Terminal::leave() still runs at exit either way.
 */
final class IdleTimeout extends \RuntimeException
{
}
