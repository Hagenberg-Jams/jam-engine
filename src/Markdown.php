<?php

declare(strict_types=1);

namespace HagenbergJams\JamEngine;

use Illuminate\Support\Str;

/**
 * Renders text that teams wrote, for example the controls from the README of a submission.
 */
class Markdown
{
    /**
     * Markdown to HTML with lists, emphasis, links and tables. A single line break stays a line break, so that
     * plain text with one control per line keeps its lines. HTML in the text is shown as text, not run.
     */
    public static function render(string $text): string
    {
        return trim(Str::markdown(trim($text), [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]));
    }
}
