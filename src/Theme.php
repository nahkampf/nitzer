<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Colors for many widgets at once. A theme is a list of color properties: 'selBg' sets selBg on every widget that
 * has one, 'Menu.selBg' only on Menus (the class name without the namespace). The class name wins over the plain
 * one. Widgets inside a widget (a Menu's Scrollbar) get the theme too.
 *
 *   $theme = new Theme([
 *       'selFg' => Color::ansi(Color::BLACK), 'selBg' => Color::ansi(Color::CYAN),
 *       'Prompt.bg' => Color::ansi(Color::BLUE),
 *   ]);
 *   $theme->apply($menu, $prompt, $ok, $cancel);   // after making them: it sets the colors they have now
 *
 * The same name can mean different things in different widgets (fg is the text field in Prompt and the items in
 * Menu), so a theme that sets fg or bg for all usually sets them again for the input fields. Theme::borland() is
 * one to start from: ->with([...]) changes a few colors. A property set to null is the terminal's default color.
 */
final class Theme
{
    /** @var array<string, Color|null> */
    private $colors;

    /** @param array<string, Color|null> $colors property name, or 'Class.property', => color */
    public function __construct(array $colors)
    {
        $this->colors = $colors;
    }

    /** @param array<string, Color|null> $colors added, or in place of the ones with the same name */
    public function with(array $colors): self
    {
        return new self($colors + $this->colors);
    }

    /**
     * The colors these widgets have now, as 'Class.property' (widgets inside them too): keep it before applying
     * another theme to be able to put them back. Widgets of the same class share their entries; the last one wins.
     *
     * @param object ...$widgets
     */
    public static function of(...$widgets): self
    {
        $colors = [];
        foreach ($widgets as $w) {
            $class = (new \ReflectionClass($w))->getShortName();
            foreach (get_object_vars($w) as $name => $value) {
                if ($value instanceof Color || ($value === null && preg_match('/^[fb]g$|[FB]g$/', $name) === 1)) {
                    $colors["$class.$name"] = $value;
                } elseif (is_object($value) && strpos(get_class($value), 'Nitzer\\Widget\\') === 0) {
                    $colors = self::of($value)->colors + $colors;
                }
            }
        }

        return new self($colors);
    }

    /** @return array<string, Color|null> */
    public function colors(): array
    {
        return $this->colors;
    }

    /**
     * Set the colors on these widgets (any object with public color properties).
     *
     * @param object ...$widgets
     */
    public function apply(...$widgets): void
    {
        foreach ($widgets as $w) {
            $class = (new \ReflectionClass($w))->getShortName();
            foreach (get_object_vars($w) as $name => $value) { // from outside the widget: the public ones only
                if (array_key_exists("$class.$name", $this->colors)) {
                    $w->$name = $this->colors["$class.$name"];
                } elseif (array_key_exists($name, $this->colors)) {
                    $w->$name = $this->colors[$name];
                } elseif (is_object($value) && strpos(get_class($value), 'Nitzer\\Widget\\') === 0) {
                    $this->apply($value);
                }
            }
        }
    }

    /**
     * Borland Turbo Vision: black on light gray dialogs, white on blue input fields, green buttons and highlights,
     * cyan on blue scrollbars.
     */
    public static function borland(): self
    {
        $c = function (int $index): Color {
            return Color::ansi($index);
        };
        $colors = [
            'fg' => $c(Color::BLACK), 'bg' => $c(Color::LIGHT_GRAY),
            'selFg' => $c(Color::WHITE), 'selBg' => $c(Color::GREEN),
            'focusFg' => $c(Color::WHITE), 'focusBg' => $c(Color::GREEN),
            'labelFg' => $c(Color::BLACK), 'headingFg' => $c(Color::BLUE), 'hintFg' => $c(Color::DARK_GRAY),
            'separatorFg' => $c(Color::DARK_GRAY), 'borderFg' => $c(Color::WHITE), 'titleFg' => $c(Color::WHITE),
            'Button.fg' => $c(Color::BLACK), 'Button.bg' => $c(Color::GREEN),
            'Choices.leftFg' => $c(Color::BLACK), 'Choices.rightFg' => $c(Color::BLACK),
            'Choices.onFg' => $c(Color::BLACK), 'Choices.offFg' => $c(Color::DARK_GRAY),
            'Slider.trackFg' => $c(Color::DARK_GRAY), 'Slider.knobFg' => $c(Color::BLACK),
            'Scrollbar.trackFg' => $c(Color::CYAN), 'Scrollbar.trackBg' => $c(Color::BLUE),
            'Scrollbar.thumbFg' => $c(Color::CYAN), 'Scrollbar.thumbBg' => $c(Color::BLUE),
            'MenuBar.selFg' => $c(Color::BLACK), 'MenuBar.dropSelFg' => $c(Color::BLACK),
            'Dropdown.focusFg' => $c(Color::BLACK), 'Dropdown.focusBg' => $c(Color::CYAN),
            'Dropdown.listFg' => $c(Color::BLACK), 'Dropdown.listBg' => $c(Color::CYAN),
            'SearchList.queryFg' => $c(Color::WHITE), 'SearchList.queryBg' => $c(Color::BLUE),
            'SearchList.countFg' => $c(Color::LIGHT_CYAN),
        ];
        foreach (['Prompt', 'NumberField', 'MaskedField', 'TextArea', 'Dropdown'] as $field) {
            $colors["$field.fg"] = $c(Color::WHITE);
            $colors["$field.bg"] = $c(Color::BLUE);
        }

        return new self($colors);
    }
}
