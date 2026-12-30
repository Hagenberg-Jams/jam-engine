<?php

return [
    'labels' => [
        'project' => 'Animation',
        'projects' => 'Animations',
        'project_lower' => 'animation',
        'projects_lower' => 'animations',
        'jam' => 'Animation Jam',
        'jams' => 'Animation Jams',
        'about_project' => 'About the Animation',
        'gallery' => 'Images',
        'image' => 'Image',
        'video' => 'Watch',
        'latest_cta' => 'View the animations of',
        'vote_cta' => 'Vote for the animations of',
        'meta_verb' => 'Watch',
        'not_found' => [
            'title' => 'Cut!',
            'text' => 'This scene is not in the film. The page you are looking for has moved or was never made.',
            'next' => 'Back to the story',
        ],
    ],

    'project' => [
        'sections' => ['video', 'description', 'team', 'gallery'],
    ],

    'submission' => [
        'kind' => 'video',
        'platforms' => [],
        'extensions' => ['mp4', 'mov'],
        'max_size_mb' => 10240,
        'screenshots' => ['min' => 3, 'max' => 8, 'width' => 1920, 'height' => 1080],
        'readme' => [
            'title' => 'Animation title',
            'title_hint' => 'Replace "Animation title" with the title of your animation.',
            'sections' => [
                ['heading' => 'Team', 'required' => true, 'hint' => 'Your team name.'],
                ['heading' => 'Team Members', 'aliases' => ['Members'], 'required' => true, 'hint' => 'One person per line, written as it should appear on the website. Use your nickname if you do not want your real name there.', 'list' => true],
                ['heading' => 'Description', 'required' => true, 'hint' => 'In English: what is your animation about?'],
                ['heading' => 'Award Categories', 'required' => false, 'hint' => 'Optional: one award category per line, for example: - Category 1', 'list' => true],
                ['heading' => 'Credits', 'required' => false, 'hint' => 'Optional: music, sounds or other material you did not make yourselves, with its source and licence.'],
            ],
        ],
    ],
];
