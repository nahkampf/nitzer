<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * Browse directories and pick a file. The top row shows where you are, the rows under it list '../',
 * the directories (ending in /) and the files.
 *
 *   $files = new FilePicker(2, 3, 40, 15, '/srv/bbs/files');
 *   $files->pattern = '*.{ans,asc}';         // only these files
 *   if ($files->handle($key)) { send($files->path()); }
 *
 * It never goes above $root (default: the directory it starts in), not by '..' and not through a symlink, so a
 * caller on the other end of a connection only sees what you meant to show.
 *
 * Mouse (Config mouse): a click highlights a name and a second click opens or picks it, a click on the path
 * at the top goes up, the wheel scrolls, the scrollbar can be dragged.
 *
 * Keys: up/down, pageup/pagedown, home/end move, a letter goes to the next name starting with it; enter or
 * right opens a directory, enter on a file picks it (handle() returns true); left or backspace goes up.
 */
final class FilePicker
{
    /** @var string|null only files matching this (fnmatch, braces allowed: '*.{ans,txt}'); directories always show */
    public $pattern;
    /** @var bool show names starting with a dot */
    public $hidden = false;
    /** @var Color|null the list */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null the highlighted name */
    public $selFg;
    /** @var Color|null */
    public $selBg;
    /** @var Color|null the top row */
    public $pathFg;
    /** @var Scrollbar|null in the last column, when there are more names than rows */
    public $scrollbar;
    /** @var bool */
    public $active = true;

    private $x;
    private $y;
    /** @var int */
    private $width;
    /** @var int */
    private $height;
    private $root;
    private $dir;
    /** @var string[] the names listed, directories ending in / */
    private $names = [];
    /** @var Menu|null null for an empty directory */
    private $list;
    /** @var string|null */
    private $picked;
    /** @var array|null [pattern, hidden] the list was made with */
    private $listed;

    public function __construct(int $x, int $y, int $width, int $height, string $dir, ?string $root = null)
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(4, $width);
        $this->height = max(2, $height);
        $real = realpath($dir);
        $this->root = realpath($root ?? $dir);
        if ($real === false || !is_dir($real) || $this->root === false || !$this->inside($real)) {
            throw new \InvalidArgumentException("Not a directory inside the root: $dir");
        }
        $this->fg = Color::ansi(Color::LIGHT_GRAY);
        $this->selFg = Color::ansi(Color::WHITE);
        $this->selBg = Color::ansi(Color::BLUE);
        $this->pathFg = Color::ansi(Color::YELLOW);
        $this->scrollbar = new Scrollbar();
        $this->go($real);
    }

    /** The directory shown, as a full path. */
    public function dir(): string
    {
        return $this->dir;
    }

    /** @return string|null the file picked last, as a full path */
    public function path(): ?string
    {
        return $this->picked;
    }

    /** @return bool true when a file was picked */
    public function handle(string $key): bool
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            [$button, $x, $y, $action] = $mouse;
            if ($button === 'left' && $action === 'press' && $y === $this->y && $this->contains($x, $y)) {
                return $this->handle('left'); // the path at the top: up a directory
            }
            if (
                $button === 'left' && $this->list && ($action === 'drag' || $this->list->contains($x, $y))
                && $this->list->handle($key) !== null
            ) {
                return $this->handle('enter'); // a second click on a name: open it, or pick it
            }

            return false;
        }
        if ($this->listed !== [$this->pattern, $this->hidden]) {
            $this->go($this->dir);
        }
        $name = $this->list ? $this->names[$this->list->selected()] : null;
        if ($key === 'left' || $key === 'backspace' || ($name === '../' && ($key === 'enter' || $key === 'right'))) {
            $this->go(dirname($this->dir), basename($this->dir) . '/');
        } elseif ($name !== null && substr($name, -1) === '/' && ($key === 'enter' || $key === 'right')) {
            $this->go($this->dir . '/' . substr($name, 0, -1));
        } elseif ($name !== null && $key === 'enter') {
            $this->picked = $this->dir . '/' . $name;

            return true;
        } elseif ($this->list) {
            $this->list->handle($key);
        }

        return false;
    }

    /**
     * Put it somewhere else (a Layout rectangle: ->move(...$rect)): x, y, width and height; null keeps them.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(4, $width ?? $this->width);
        $this->height = max(2, $height ?? $this->height);
        $this->go($this->dir, $this->list ? $this->names[$this->list->selected()] : '');
    }

    /** Is the cell at x, y part of it (for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        return $x >= $this->x && $x < $this->x + $this->width && $y >= $this->y && $y < $this->y + $this->height;
    }

    public function draw(Canvas $c): void
    {
        if ($this->listed !== [$this->pattern, $this->hidden]) {
            $this->go($this->dir);
        }
        $shown = substr($this->dir, strlen(rtrim($this->root, '/'))) ?: '/';
        if (Text::width($shown) > $this->width) { // the end of a long path, which says where you are
            $shown = '…' . Text::tail($shown, $this->width - 1);
        }
        $c->fill($this->x, $this->y, $this->width, $this->height, ' ', $this->fg, $this->bg);
        $c->text($this->x, $this->y, $shown, $this->pathFg, $this->bg);
        if (!$this->list) {
            $c->text($this->x + 1, $this->y + 1, '(empty)', $this->fg, $this->bg);

            return;
        }
        $this->list->fg = $this->fg;
        $this->list->bg = $this->bg;
        $this->list->selFg = $this->selFg;
        $this->list->selBg = $this->selBg;
        $this->list->active = $this->active;
        $this->list->scrollbar = count($this->names) > $this->height - 1 ? $this->scrollbar : null;
        $this->list->draw($c);
    }

    /** List a directory (one inside the root; anything else is ignored), with $select highlighted. */
    private function go(string $dir, string $select = ''): void
    {
        $real = realpath($dir);
        if ($real === false || !is_dir($real) || !$this->inside($real)) {
            return;
        }
        $dirs = $files = [];
        foreach (@scandir($real) ?: [] as $name) {
            $path = realpath($real . '/' . $name);
            if (
                $name === '.' || $name === '..' || ($name[0] === '.' && !$this->hidden) || $path === false
                || !$this->inside($path)
            ) {
                continue;
            }
            if (is_dir($path)) {
                $dirs[] = $name . '/';
            } elseif ($this->pattern === null || self::matches($this->pattern, $name)) {
                $files[] = $name;
            }
        }
        natcasesort($dirs);
        natcasesort($files);
        $this->dir = $real;
        $this->listed = [$this->pattern, $this->hidden];
        $this->names = array_merge($real === $this->root ? [] : ['../'], $dirs, $files);
        $this->list = null;
        if ($this->names !== []) {
            $rows = $this->height - 1;
            $bar = count($this->names) > $rows && $this->scrollbar ? 1 : 0;
            $this->list = new Menu($this->x, $this->y + 1, $this->names, $rows, $this->width - $bar);
            $this->list->hotkeys = false;
            $at = array_search($select, $this->names, true);
            $this->list->select($at === false ? 0 : $at);
        }
    }

    private function inside(string $path): bool
    {
        return $path === $this->root || strpos($path, rtrim($this->root, '/') . '/') === 0;
    }

    /** fnmatch, plus {a,b} alternatives (fnmatch has no braces). */
    private static function matches(string $pattern, string $name): bool
    {
        if (preg_match('/\{([^}]*)\}/', $pattern, $m, PREG_OFFSET_CAPTURE) === 1) {
            foreach (explode(',', $m[1][0]) as $alt) {
                $one = substr_replace($pattern, $alt, $m[0][1], strlen($m[0][0]));
                if (self::matches($one, $name)) {
                    return true;
                }
            }

            return false;
        }

        return fnmatch($pattern, $name, FNM_CASEFOLD);
    }
}
