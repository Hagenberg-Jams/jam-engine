<?php

return [
    'labels' => [
        'project' => 'Game',
        'projects' => 'Games',
        'project_lower' => 'game',
        'projects_lower' => 'games',
        'jam' => 'Game Jam',
        'jams' => 'Game Jams',
        'about_project' => 'About the Game',
        'gallery' => 'Screenshots',
        'image' => 'Screenshot',
        'latest_cta' => 'View the games of',
        'vote_cta' => 'Vote for the games of',
        'meta_verb' => 'Play',
        'not_found' => [
            'title' => 'Game over',
            'text' => 'This level does not exist. The page you are looking for has moved or was never built.',
            'next' => 'Continue?',
        ],
        'search_placeholder' => 'Search games or teams…',
    ],

    'project' => [
        'sections' => ['info', 'header-image', 'description', 'controls', 'team', 'gallery', 'downloads'],
        'card_meta' => ['players', 'controls', 'platforms'],
        'filters' => [
            ['label' => 'Singleplayer', 'selector' => '.singleplayer', 'group' => 'Players'],
            ['label' => 'Multiplayer', 'selector' => '.multiplayer', 'group' => 'Players'],
            ['label' => 'Keyboard', 'selector' => '.keyboard', 'group' => 'Controls'],
            ['label' => 'Mouse', 'selector' => '.mouse', 'group' => 'Controls'],
            ['label' => 'Gamepad', 'selector' => '.gamepad', 'group' => 'Controls'],
            ['label' => 'Experimental', 'selector' => '.experimental', 'group' => 'Controls'],
        ],
    ],

    'awards' => [
        'overall' => 'Overall Winner',
        'jury' => 'Jury Award',
        'people' => "People's Choice",
        'youngblood' => 'Young Blood',
        'risingstars' => 'Rising Stars',
        'masterminds' => 'Masterminds',
    ],

    'features' => [
        'print_sheets' => true,
        'downloads' => true,
    ],

    'submission' => [
        'kind' => 'game',
        'platforms' => ['Win', 'Mac', 'Linux', 'Web'],
        'extensions' => ['zip'],
        'screenshots' => ['min' => 4, 'max' => 8, 'width' => 1920, 'height' => 1080],
        'readme' => [
            'title' => 'Game name',
            'title_hint' => 'Replace "Game name" with the name of your game.',
            'sections' => [
                ['heading' => 'Team', 'required' => true, 'hint' => 'Your team name.'],
                ['heading' => 'Team Members', 'aliases' => ['Members'], 'required' => true, 'hint' => 'One person per line, written as it should appear on the website. Use your nickname if you do not want your real name there.', 'list' => true],
                ['heading' => 'Description', 'required' => true, 'hint' => 'In English: what is the setting or story, and what must the player do to win?'],
                ['heading' => 'Controls', 'required' => true, 'hint' => 'One control per line, for example: - **Movement:** WASD', 'list' => true],
                ['heading' => 'How to Play', 'required' => false, 'hint' => 'Optional: anything else players need to know, for example how to start the game or play it in the browser. Delete this section if you do not need it.'],
            ],
        ],
    ],
];
