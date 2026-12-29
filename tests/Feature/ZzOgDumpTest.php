<?php

it('dumps', function (): void {
    $site = buildSite('game', prepare: function ($s) {
        withRooms()($s);
        withSubmission()($s);
    });
    $out = '';
    foreach (['index', 'rooms', 'register', 'register/edit', 'submit', 'admin/rooms', 'admin/registrations', 'people', '2025', 'rules', 'imprint', '404'] as $p) {
        $f = "{$site}/_site/{$p}.html";
        if (!is_file($f)) {
            $out .= "== {$p} missing\n";
            continue;
        }
        $h = file_get_contents($f);
        $out .= "== {$p} canon=" . substr_count($h, 'rel="canonical"') . ' og=' . substr_count($h, 'og:title') . ' tw=' . substr_count($h, 'twitter:title') . "\n";
        preg_match_all('#<meta property="og:(title|description|url)" content="([^"]{0,100})#', $h, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            $out .= "  {$x[1]}: {$x[2]}\n";
        }
    }
    foreach (glob("{$site}/_site/*/*.html") as $f) {
        if (preg_match('#/(20\d\d)/[^/]+\.html$#', $f)) {
            $h = file_get_contents($f);
            preg_match_all('#<meta property="og:(title|url)" content="([^"]*)#', $h, $m, PREG_SET_ORDER);
            $out .= '== ' . basename(dirname($f)) . '/' . basename($f) . ' canon=' . substr_count($h, 'rel="canonical"') . "\n";
            foreach ($m as $x) {
                $out .= "  {$x[1]}: {$x[2]}\n";
            } break;
        }
    }
    foreach (glob("{$site}/_site/*.html") as $f) {
        $out .= basename($f) . ' ';
    }
    file_put_contents('C:/Users/Wolfgang/AppData/Local/Temp/claude/s/930581663890/scratchpad/og.txt', $out);
    expect(true)->toBeTrue();
});
