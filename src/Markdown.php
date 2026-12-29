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

    /**
     * The words of a Markdown text on one line, without its markup or HTML: for a teaser that the layout cuts.
     */
    public static function plainText(string $text): string
    {
        $html = Str::markdown(trim($text), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        // A space for every tag, so that the words of two blocks or lines do not run together.
        $plain = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace('/\s+/u', ' ', $plain));
    }
}
