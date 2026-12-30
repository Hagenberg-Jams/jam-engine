<?php

/*
|--------------------------------------------------------------------------
| Jam Engine defaults
|--------------------------------------------------------------------------
|
| The final configuration is merged in this order: these defaults, the preset
| named by `type` (config/presets/), then the site's config/jam.php. Associative
| arrays are merged, and lists replace each other. `awards` is replaced as a whole.
|
*/

return [
    'type' => 'generic',

    'website' => '',
    'email' => '',
    'phone_number' => '',
    'timezone' => 'Europe/Vienna',

    'company' => [
        'name' => '',
        'url' => '',
        'address' => '',
    ],

    // Media file names (stored under _media/). Without a logo, the site name is shown as text.
    'branding' => [
        'logo_dark' => '',
        'logo_light' => '',
    ],

    'social' => [
        'instagram' => '',
        'discord' => '',
        'youtube' => '',
        'github' => '',
    ],

    'latest_jam' => '',

    'voting' => [
        'active' => false,
        'url' => '',
        'deadline' => '',
    ],

    'registration' => [
        'next_jam' => '',
        'active' => false,
        // An external registration page. Leave it empty to use the form on this site.
        'url' => '',
        'deadline' => '',

        // The registration form on this site at /register, see the README of the engine.
        // It needs Cloudflare D1, Turnstile, Access and the Email Service.
        'form' => [
            'enabled' => false,
            'team_size' => [1, 6],
            // Seats on site. null means no limit.
            'onsite_capacity' => null,
            'fields' => [
                // With onsite_capacity: asks what happens if the team does not fit. Everyone can always choose to take part remotely.
                'participation' => true,
                'discord' => false,
                'programs' => false,
                'comment' => true,
            ],
            'programs' => [],
            // Each person chooses one entry, for example the study programme.
            'programs_label' => 'Study programme',
            'nickname_label' => 'Nickname',
            // Organisers who get a mail for each new or changed registration.
            'notify' => [],
            // Sender address, for example noreply@example.org. Its domain needs the Cloudflare Email Service.
            'from' => '',
            // Days after the end of the jam until the registrations are deleted.
            'retention_days' => 90,
            'turnstile_site_key' => '',
            'access' => [
                'team' => '',
                'aud' => '',
            ],
            'texts' => [
                'intro' => '',
                'confirmed' => '',
                'declined' => '',
            ],
        ],
    ],

    // Uploads at the end of a jam at /submit, see the README of the engine.
    // It needs a Cloudflare R2 bucket, Turnstile and the secret JAM_SUBMISSION_CODE.
    'submission' => [
        'enabled' => false,
        // Uploads after this time are marked as late. Empty: the end of the latest jam.
        'deadline' => '',
        // From this time on, nothing can be uploaded any more. Empty: open while enabled is true.
        'closes' => '',
        // 'game': a ZIP file for each platform. 'video': one video file. Set by the preset.
        'kind' => 'game',
        'platforms' => ['Win', 'Mac', 'Linux', 'Web'],
        'extensions' => ['zip'],
        'max_size_mb' => 4096,
        // Needed with the first upload of a team. Later uploads may leave them out.
        'screenshots' => ['min' => 4, 'max' => 8, 'width' => 1920, 'height' => 1080],
        // The README.md: a title as the first heading, then the sections. Hints in the template are HTML comments.
        'readme' => [
            'title' => 'Project name',
            'title_hint' => 'Replace "Project name" with the name of your project.',
            'sections' => [
                ['heading' => 'Team', 'required' => true, 'hint' => 'Your team name.'],
                ['heading' => 'Team Members', 'aliases' => ['Members'], 'required' => true, 'hint' => 'One person per line, written as it should appear on the website. Use your nickname if you do not want your real name there.', 'list' => true],
                ['heading' => 'Description', 'required' => true, 'hint' => 'A short description in English.'],
            ],
        ],
        // Empty: the settings of the registration form.
        'turnstile_site_key' => '',
        'notify' => [],
        'from' => '',
        // Cloudflare Access for /admin/submissions, like the admin page of the registration form.
        'access' => [
            'team' => '',
            'aud' => '',
        ],
        'texts' => [
            'intro' => '',
            // Above the choice of the categories from `categories` in _data/jams/YYYY.yaml. Empty: labels.category.
            'category_label' => '',
            'category_hint' => 'The awards are given in each category.',
        ],
    ],

    // Rooms on site at /rooms, where confirmed teams on site choose their room before the jam, see the README of the engine.
    // It needs the registration form. Organisers manage the rooms and teams at /admin/rooms.
    'rooms' => [
        'enabled' => false,
        // From this time on, only organisers can move teams. Empty: the start of the jam.
        'closes' => '',
        // Teams per room for rooms that do not set max_teams.
        'max_teams' => 4,
        // The rooms an empty year starts with, each with name, features, seats and optionally max_teams.
        // Afterwards, the rooms are managed on the admin page, and changes here have no effect.
        'list' => [],
        'texts' => [
            'intro' => '',
        ],
    ],

    // Team repositories at /repo: a team requests a private GitHub repository from the template of its engine, see the
    // README of the engine. It needs the registration form. Organisers move or release repositories at /admin/repos.
    // The shared code is the GitHub secret JAM_REPO_CODE, the token for GitHub the secret JAM_GITHUB_TOKEN.
    'repos' => [
        'enabled' => false,
        // The GitHub organisation that holds the templates and gets the repositories.
        'org' => '',
        // Name of each repository and of its team in the organisation. {year} and {team}, the slug of the team name.
        'name' => '{year}-{team}',
        // From this time on, no team can request a repository. Empty: the end of the jam.
        'closes' => '',
        // Most GitHub usernames in one request.
        'max_users' => 10,
        // The engines to choose from, each with the template repository in the organisation.
        'engines' => [
            'unity' => ['label' => 'Unity', 'template' => 'template-unity'],
            'unreal' => ['label' => 'Unreal Engine', 'template' => 'template-unreal'],
            'godot' => ['label' => 'Godot', 'template' => 'template-godot'],
        ],
        'texts' => [
            'intro' => '',
        ],
    ],

    // The Discord server of the jam, for jam:discord-setup, jam:discord-roles and jam:discord-archive, see the README of the engine.
    // The bot token and the server id go into .env: DISCORD_BOT_TOKEN and DISCORD_GUILD_ID.
    'discord' => [
        // The category of the team channels, and the hidden one they are archived to after the jam.
        'teams_category' => 'Teams {year}',
        'archive_category' => 'Archive {year}',
        // Whether the member list shows each team separately ("Display role members separately from online members").
        // jam:discord-setup also changes roles that exist to match.
        'hoist_roles' => true,
        // Colors of the team roles, round robin, for example ['#1ABC9C', '#3498DB']. Empty: a color of its own for each team.
        // Roles keep a color they have, only roles without one get it.
        'role_colors' => [],
        // Role names that jam:discord-archive never deletes, even when a team channel has the same name.
        'keep_roles' => [],
        // A role for former participants: jam:discord-archive gives it to the members of the teams before it deletes
        // their roles, and jam:discord-setup sorts the team roles right above it. Empty: none.
        'alumni_role' => '',
    ],

    'downloads' => [
        // When set, download links use {base_url}/{path}/{year}/{file}.
        'base_url' => null,
        'path' => 'games',
    ],

    'labels' => [
        'project' => 'Project',
        'projects' => 'Projects',
        'project_lower' => 'project',
        'projects_lower' => 'projects',
        'jam' => 'Jam',
        'jams' => 'Jams',
        'about_project' => 'About the Project',
        'gallery' => 'Images',
        'image' => 'Image',
        'video' => 'Video',
        // The categories of a jam from `categories` in _data/jams/YYYY.yaml.
        'category' => 'Category',
        'latest_cta' => 'View the projects of',
        'vote_cta' => 'Vote for the projects of',
        'meta_verb' => 'See',
        'search_placeholder' => 'Search name or team…',
        // The words of the 404 page: `title`, `text` and `next`, the heading above its links.
        'not_found' => [],
    ],

    'project' => [
        // Rendered in this order. Available: info, header-image, video, description, controls, team, gallery, downloads
        'sections' => ['header-image', 'description', 'team', 'gallery'],
        // Badges on project cards. Available: players, controls, platforms
        'card_meta' => [],
        // Each filter has a `label` and a CSS `selector` matched against the project cards. Filters with the same
        // `group` stand together under that name, and one filter of each group can be active at a time.
        'filters' => [],
    ],

    // Keys as used by `winner:` in the project data, in display order.
    'awards' => [],

    'features' => [
        'people' => true,
        'rules' => true,
        'print_sheets' => false,
        'downloads' => false,
        'upcoming_jam' => true,
        'topic_release' => true,
    ],
];
