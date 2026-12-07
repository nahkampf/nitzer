# 0.4.0 (2026-12-07)
- `Pager` scrolls sideways (left/right) when the source is wider than its window; `left()`, `maxLeft()`, `scrollLeftTo()`.
- `Art::fit($bytes, $width, false)`: plain text without word wrap. `examples/view.php wrap=0`, and `w` in the showcase text file screen.

# 0.3.1 (2026-12-02)
- Fixed: typed `å`, `ä`, `ö` and other non-ASCII characters were dropped for CP437 callers (input was only read as UTF-8). `Terminal::input()` now follows the charset.

# 0.3.0 (2026-11-30)
- `LogView`: Basically `tail`. New lines add to the bottom, autoscroll. Scrolling up pauses the autoscroller. Wraps at spaces, keeps the last 1000 lines, lines in several colors.
- `Json`: pretty printed JSON in colors, themable (`'Json.keyFg'`). `Console::json()`, `draw()` on a Canvas, or `lines()` into a LogView.
- Synchronized output (DEC mode 2026): each `Screen::flush()` drawn in one go, no tearing. xterm profile only, not with `baud`. Raw screen output now starts with `ESC[?2026h` and ends with `ESC[?2026l`.
- Window title (OSC 2): `Terminal::title()`, `Console::title()`. Old title saved and put back by `title(null)` or `leave()`. xterm profile only.
- Attributes `Ansi::DIM`, `Ansi::ITALIC`, `Ansi::STRIKE`, Markup `@@dim@@`, `@@italic@@`, `@@strike@@`. xterm profile only; left out on ansi.
- Loop timers: `after()`, `every()` (return false to stop), `cancel()`, `fire($now)` for tests.
- Showcase: JSON and a log screen (under Viewer), new attributes on the Attributes page, titles in the showcase and `bbs.php`.

# 0.2.0 (2026-11-29)
- Telnet and raw connections: `input=telnet` negotiates with the client, reads window size (NAWS) and terminal type (TTYPE), picks profile, charset and colors from it. `input=raw` for BBSes that do the protocol themselves.
- `examples/serve.php`: small telnet server that runs a script per "caller". Try the showcase from SyncTERM or `telnet`.
- CP437 output: `charset=cp437` sends CP437 bytes, for BBS clients.
- Config `baud`: output trickles out at modem speed.
- Config `idle`: `IdleTimeout` thrown after N seconds without input, like a BBS door logging you off.
- Terminal size fixed (`[80, 25]`, `Config::bbs()`) or dynamic (default): canvas fills the window, `Loop` captures resizing.
- Mouse: clicks, drags and wheel as keys (`mouse-left:12,5`), `Input::mouse()` to take them apart, `Terminal::mouse()` to switch it at runtime. Every widget takes clicks.
- Bracketed paste. Text fields type out the paste. Pasted enters do not submit.
- ANSI-BBS keys (`ESC[V`, `ESC[U`, `ESC[K`) for page up/down and end.
- Wide characters: CJK and emoji take two cells, accents none. `Text::chars()`, `width()`, `cut()`, `pad()` count cells; boxes, menus and tables stay lined up.
- Links (OSC 8) and clipboard (OSC 52): `Canvas::text(..., $link)`, `Console::link()`, `Console::copy()`. xterm profile only; BBS clients get plain text.
- `Chart`: sparklines, bars and column charts in eighths of a cell. UTF-8 only.
- `Layout`: split the screen into rows and columns (cells, percentages, shares). Widgets get `move()` to follow a resize.
- `Theme`: colors for many widgets at once, by property or `Class.property`. `Theme::borland()` ready-made, `Theme::of()` saves current colors.
- `Headless`: run a tick with chosen keys and no terminal, then read the screen. For tests.
- `Screen::save()` / `restore()`, `invalidate()`, `sync()`.
- New widgets: `Focus` (tab order, groups, disabled widgets), `Button`, `Dropdown` (and combo box), `DatePicker`, `FilePicker`, `NumberField`, `Slider`, `Tabs`, `Scrollbar`, `SearchList` (fuzzy, best match first).
- Scrollbars on `Menu`, `Tree`, `Pager` and lists, draggable.
- `TextArea` undo and redo: ctrl-z or ctrl-/, ctrl-y. A word at a time, 100 steps.
- Existing widgets get `move()` and `contains()`. `MessageBox` buttons take clicks.
- Showcase: screens for all of the above, mouse hints on each, Boxes takes clicks, new Newer terminals and Themes screens.
