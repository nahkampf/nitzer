<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * A date field that opens a month calendar to pick from.
 *
 *   $born = new DatePicker(4, 5);                                   // today, shown 2026-11-28
 *   $born = new DatePicker(4, 5, new DateTime('1999-12-31'), 'd.m.Y');
 *   $born = new DatePicker(4, 5, null, null, 'sv_SE');             // Swedish names, Monday first, 2026-11-28
 *   if ($born->handle($key)) { $date = $born->value(); }           // a DateTimeImmutable
 *
 * $format is a date() format; without one it is the locale's short date (with ext-intl), else Y-m-d.
 * $locale (with ext-intl) names the months and days and says which day starts the week. Without ext-intl the
 * names are English and weeks start on Monday; set $months, $days and $firstDay to change them either way.
 *
 * Keys, closed: enter, space or down open the calendar. Open: left/right a day, up/down a week, pageup/pagedown
 * a month, home/end the first/last day of the month; enter picks (handle() returns true), esc closes. Like
 * Dropdown, the calendar is drawn over what is under it: draw it last, or let a Focus do it. Near the right edge
 * it slides left to stay on the canvas.
 *
 * Mouse (Config mouse): a click on the field opens or closes the calendar, a click on a day picks it, < and >
 * beside the month go a month back or on, a click elsewhere closes it.
 */
final class DatePicker
{
    /** @var string[] January first */
    public $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September',
        'October', 'November', 'December'];
    /** @var string[] Monday first, two cells shown */
    public $days = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
    /** @var int the day weeks start on: 1 Monday ... 7 Sunday */
    public $firstDay = 1;
    /** @var Color|null the field */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null the field while it has the focus */
    public $focusFg;
    /** @var Color|null */
    public $focusBg;
    /** @var string drawn at the right end of the field */
    public $arrow = '▼';
    /** @var Color|null the calendar */
    public $calFg;
    /** @var Color|null */
    public $calBg;
    /** @var Color|null the month and the day names */
    public $headFg;
    /** @var Color|null today's date */
    public $todayFg;
    /** @var Color|null the highlighted day */
    public $selFg;
    /** @var Color|null */
    public $selBg;
    /** @var bool show the focus; when another widget gets it, the calendar closes */
    public $active = true;

    private $x;
    private $y;
    private $format;
    private $locale;
    /** @var \DateTimeImmutable */
    private $value;
    /** @var \DateTimeImmutable|null the highlighted day while open */
    private $cursor;
    /** @var int[]|null [x, y] of the open calendar as last drawn */
    private $cal;

    public function __construct(
        int $x,
        int $y,
        ?\DateTimeInterface $date = null,
        ?string $format = null,
        ?string $locale = null
    ) {
        $this->x = $x;
        $this->y = $y;
        $this->value = self::day($date ?? new \DateTimeImmutable('today'));
        $this->format = $format;
        $this->locale = $locale;
        if ($locale !== null && class_exists(\IntlDateFormatter::class)) {
            $this->localize($locale);
        }
        $this->fg = Color::ansi(Color::WHITE);
        $this->bg = Color::ansi(Color::BLUE);
        $this->focusFg = Color::ansi(Color::BLACK);
        $this->focusBg = Color::ansi(Color::CYAN);
        $this->calFg = Color::ansi(Color::BLACK);
        $this->calBg = Color::ansi(Color::LIGHT_GRAY);
        $this->headFg = Color::ansi(Color::BLUE);
        $this->todayFg = Color::ansi(Color::RED);
        $this->selFg = Color::ansi(Color::WHITE);
        $this->selBg = Color::ansi(Color::BLUE);
    }

    public function value(): \DateTimeImmutable
    {
        return $this->value;
    }

    public function set(\DateTimeInterface $date): void
    {
        $this->value = self::day($date);
    }

    /** The date as shown in the field. */
    public function text(): string
    {
        if ($this->format === null && $this->locale !== null && class_exists(\IntlDateFormatter::class)) {
            $f = new \IntlDateFormatter(
                $this->locale,
                \IntlDateFormatter::SHORT,
                \IntlDateFormatter::NONE,
                $this->value->getTimezone()
            );

            return (string) $f->format($this->value);
        }

        return $this->value->format($this->format ?? 'Y-m-d');
    }

    public function isOpen(): bool
    {
        return $this->cursor !== null;
    }

    /** @return bool true when a date was picked */
    public function handle(string $key): bool
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            return $this->click(...$mouse);
        }
        if ($this->cursor === null) {
            if (in_array($key, ['enter', 'space', 'down'], true)) {
                $this->cursor = $this->value;
            }

            return false;
        }
        $moves = ['left' => '-1 day', 'right' => '+1 day', 'up' => '-7 days', 'down' => '+7 days',
            'home' => 'first day of this month', 'end' => 'last day of this month'];
        if ($key === 'pageup' || $key === 'pagedown') { // Jan 31 + 1 month: the end of February, not March 3
            $to = $this->cursor->modify('first day of this month')->modify($key === 'pageup' ? '-1 month' : '+1 month');
            $day = min((int) $this->cursor->format('j'), (int) $to->format('t'));
            $this->cursor = $to->setDate((int) $to->format('Y'), (int) $to->format('n'), $day);
        } elseif (isset($moves[$key])) {
            $this->cursor = $this->cursor->modify($moves[$key]);
        } elseif ($key === 'enter') {
            $this->value = $this->cursor;
            $this->cursor = null;

            return true;
        } elseif ($key === 'esc') {
            $this->cursor = null;
        }

        return false;
    }

    /**
     * Put it somewhere else: at x, y. Its size comes from what it shows, so a width and height (from a
     * Layout rectangle: ->move(...$rect)) are ignored.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
    }

    /** Is the cell at x, y part of it: the field, or the open calendar (for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        if (
            $this->cal !== null && $x >= $this->cal[0] && $x < $this->cal[0] + 22 && $y >= $this->cal[1]
            && $y < $this->cal[1] + 10
        ) {
            return true;
        }

        return $y === $this->y && $x >= $this->x && $x < $this->x + Text::width($this->text()) + 2;
    }

    private function click(string $button, int $x, int $y, string $action): bool
    {
        if ($button !== 'left' || $action !== 'press') {
            return false;
        }
        if ($this->cursor !== null && $this->cal !== null && $this->contains($x, $y) && $y > $this->y) {
            [$cx, $cy] = $this->cal;
            if ($y === $cy + 1 && ($x === $cx + 1 || $x === $cx + 20)) {
                return $this->handle($x === $cx + 1 ? 'pageup' : 'pagedown');
            }
            $col = intdiv($x - $cx - 1, 3);
            $day = ($y - $cy - 3) * 7 + $col - $this->skip($this->cursor) + 1;
            $at = $this->cursor;
            if ($y >= $cy + 3 && ($x - $cx - 1) % 3 < 2 && $col < 7 && $day >= 1 && $day <= (int) $at->format('t')) {
                $this->cursor = $at->setDate((int) $at->format('Y'), (int) $at->format('n'), $day);

                return $this->handle('enter');
            }

            return false;
        }
        if ($this->contains($x, $y)) { // the field
            $this->cursor = $this->cursor === null ? $this->value : null;
        } else {
            $this->cursor = null; // a click somewhere else
        }

        return false;
    }

    /** Blank cells before the 1st in the month around $at. */
    private function skip(\DateTimeImmutable $at): int
    {
        return ((int) $at->modify('first day of this month')->format('N') - $this->firstDay + 7) % 7;
    }

    public function draw(Canvas $c): void
    {
        if (!$this->active) {
            $this->cursor = null;
        }
        $text = $this->text();
        $fg = $this->active ? $this->focusFg : $this->fg;
        $bg = $this->active ? $this->focusBg : $this->bg;
        $c->text($this->x, $this->y, $text . ' ' . $this->arrow, $fg, $bg);
        $this->cal = null;
        if ($this->cursor !== null) {
            $this->cal = [max(0, min($this->x, $c->width() - 22)), $this->y + 1]; // slid left to stay on the canvas
            $this->calendar($c, $this->cal[0], $this->cal[1], $this->cursor);
        }
    }

    /** The month around $at: a frame, the month and year, the day names, then up to six weeks. */
    private function calendar(Canvas $c, int $x, int $y, \DateTimeImmutable $at): void
    {
        $c->fill($x, $y, 22, 10, ' ', $this->calFg, $this->calBg);
        $c->box($x, $y, 22, 10, 'single', $this->calFg, $this->calBg);
        $title = $this->months[(int) $at->format('n') - 1] . ' ' . $at->format('Y');
        $c->text($x + 1 + intdiv(20 - Text::width($title), 2), $y + 1, $title, $this->headFg, $this->calBg);
        $c->put($x + 1, $y + 1, '<', $this->headFg, $this->calBg); // to click: the month before and after
        $c->put($x + 20, $y + 1, '>', $this->headFg, $this->calBg);
        for ($col = 0; $col < 7; $col++) {
            $name = Text::cut($this->days[($this->firstDay - 1 + $col) % 7], 2);
            $c->text($x + 1 + $col * 3, $y + 2, $name, $this->headFg, $this->calBg);
        }
        $first = $at->modify('first day of this month');
        $skip = $this->skip($at);
        $today = (new \DateTimeImmutable('today', $at->getTimezone()))->format('Y-m-d');
        for ($d = 1; $d <= (int) $at->format('t'); $d++) {
            $cell = $skip + $d - 1;
            $day = $first->setDate((int) $at->format('Y'), (int) $at->format('n'), $d);
            $on = $d === (int) $at->format('j');
            $c->text(
                $x + 1 + ($cell % 7) * 3,
                $y + 3 + intdiv($cell, 7),
                str_pad((string) $d, 2, ' ', STR_PAD_LEFT),
                $on ? $this->selFg : ($day->format('Y-m-d') === $today ? $this->todayFg : $this->calFg),
                $on ? $this->selBg : $this->calBg
            );
        }
    }

    /** Month and day names and the first day of the week, from ext-intl. */
    private function localize(string $locale): void
    {
        $utc = new \DateTimeZone('UTC');
        $f = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $utc, null, 'LLLL');
        $d = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $utc, null, 'EEEEEE');
        for ($i = 0; $i < 12; $i++) {
            $name = (string) $f->format(new \DateTimeImmutable(sprintf('2000-%02d-01', $i + 1), $utc));
            $this->months[$i] = function_exists('mb_strtoupper')
                ? mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1) : $name; // "november": a heading
        }
        for ($i = 0; $i < 7; $i++) {
            $this->days[$i] = (string) $d->format(new \DateTimeImmutable('2000-01-0' . ($i + 3), $utc)); // a Monday
        }
        $first = \IntlCalendar::createInstance(null, $locale)->getFirstDayOfWeek(); // 1 Sunday ... 7 Saturday
        if (is_int($first)) {
            $this->firstDay = $first === 1 ? 7 : $first - 1;
        }
    }

    private static function day(\DateTimeInterface $date): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($date->format('Y-m-d'), $date->getTimezone()));
    }
}
