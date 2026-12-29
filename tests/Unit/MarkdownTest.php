<?php

declare(strict_types=1);

use HagenbergJams\JamEngine\Markdown;

it('renders lists, emphasis and tables', function (): void {
    expect(Markdown::render("- **Movement:** WASD\n- **Jump:** Space"))
        ->toContain('<ul>')
        ->toContain('<li><strong>Movement:</strong> WASD</li>')
        ->and(Markdown::render("| Action | Key |\n| --- | --- |\n| Jump | Space |"))
        ->toContain('<table>')
        ->toContain('<td>Space</td>');
});

it('keeps the line breaks of plain text', function (): void {
    expect(Markdown::render("Movement: W, A, S, D\nInteraction: E"))
        ->toBe("<p>Movement: W, A, S, D<br>\nInteraction: E</p>");
});

it('shows HTML as text and drops unsafe links', function (): void {
    expect(Markdown::render('<script>alert(1)</script> [x](javascript:alert)'))
        ->not->toContain('<script>')
        ->not->toContain('href="javascript:');
});

it('gives the words of a text without markup for a teaser', function (): void {
    expect(Markdown::plainText("Idea:\n\nA **bold** [link](https://example.com) and\na second line.\n\n- One\n- Two"))
        ->toBe('Idea: A bold link and a second line. One Two')
        ->and(Markdown::plainText('Tom & Jerry <br> 2 < 3'))
        ->toBe('Tom & Jerry 2 < 3');
});
