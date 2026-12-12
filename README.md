# Jam Engine

Reusable [HydePHP](https://hydephp.com) engine for the websites of the Hagenberg jams. Each jam has its own site repository with its content, configuration and theme, and installs this package through Composer.

**Status:** Early development (`0.x`). The code was extracted from the Hagenberg Game Jam website.

## Install

```json
{
    "repositories": [{ "type": "vcs", "url": "https://github.com/Hagenberg-Jams/jam-engine" }],
    "require": { "hagenberg-jams/jam-engine": "^0.4" }
}
```

The service provider is discovered automatically. It registers the views, build tasks and console commands, and adds the pages generated from `_data/` (home, imprint, 404, rules, years, projects, people, registration) to Hyde's page discovery, so `php hyde serve` and `php hyde build` both have them. A site replaces one of the static pages (`index`, `imprint`, `404`, `rules`) with a page of the same name in its `_pages/`.

## Overriding views

A site can override any engine view by creating a file with the same path in its own `resources/views/`.

## Styles and scripts

Import the engine's assets in the site's `resources/assets/app.css`, and tell Tailwind where the site's templates are:

```css
@import '../../vendor/hagenberg-jams/jam-engine/resources/assets/app.css';
@source '../../_pages';
@source '../views';
```

Do the same for `resources/assets/app.js`.

## Configuration

A site's `config/jam.php` only sets what differs from the defaults (`config/jam.php`) and its preset (`config/presets/`):

```php
return [
    'type' => 'animation',
    'website' => 'https://example.org',
    'latest_jam' => '2026',
    'awards' => ['sound' => 'Best Sound'],
];
```

Content lives in `_data/`: `jams/YYYY.yaml`, `projects/YYYY.yaml`, `homepage.yaml`, `rules.yaml` and `imprint.yaml`.

Brand colours are set in the site's stylesheet by overriding `--jam-primary-50` to `--jam-primary-950` on `:root`.

## Topic release

Set only the time in the jam's YAML file, and never the topic. Quote the values, so that they keep their time zone:

```yaml
startdate: '2026-11-21T09:00:00+01:00'
enddate: '2026-11-22T21:00:00+01:00'
topic_release: '2026-11-20T18:00:00+01:00'
```

Store the topic and what belongs to it as GitHub secrets:

| Secret | Content | YAML field after the jam |
| --- | --- | --- |
| `JAM_TOPIC` | The topic itself | `topic` |
| `JAM_TOPIC_VIDEO` | Optional YouTube ID of a reveal video, not the URL | `topic_video` |
| `JAM_TOPIC_DESCRIPTION` | Optional plain text that explains the topic. Line breaks are kept, Markdown and HTML are not rendered. | `topic_description` |

The next deployment from `main` transfers them to Cloudflare as one secret, `JAM_TOPIC_DATA`, together with the year of the jam. The function ignores a topic for any other year, so a secret left over from an earlier jam never needs to be deleted in Cloudflare. The page shows a countdown, and a Pages Function hands out the topic, video and description from the release time on. If this year's jam has no video or description, delete `JAM_TOPIC_VIDEO` or `JAM_TOPIC_DESCRIPTION` on GitHub, otherwise last year's value is shown with the new topic. After the jam, add the values to the YAML file. The year page shows the topic and the description:

```yaml
topic: 'Hidden Worlds'
topic_description: |
  Everything has a side that nobody sees.

  Show it.
```

To set, change or remove the time later, use the command. It only changes the `topic_release` line:

```bash
php hyde jam:topic-release 2026-11-20 19:00        # newest jam
php hyde jam:topic-release 2026-11-20 19:00 --year=2026
php hyde jam:topic-release --remove
```

The build fails if `topic:`, `topic_video:` or `topic_description:` is in the YAML file before the release time.

## Registration form

With `registration.form.enabled`, a site gets a registration form at `/register`. Teams register, get a mail with a private link to change or cancel, and organisers manage the registrations at `/admin/registrations`.

```php
'registration' => [
    'active' => true,
    'url' => '',                       // empty: use the form
    'deadline' => '2026-12-07 23:59',
    'form' => [
        'enabled' => true,
        'team_size' => [1, 6],
        'onsite_capacity' => 100,      // null: no limit
        'fields' => ['participation' => true, 'discord' => true, 'programs' => true, 'comment' => true],
        'programs' => ['Media Technology and Design (MTD.ba)', '...'],   // each person picks one
        'programs_label' => 'Study programme',
        'nickname_label' => 'Nickname',
        'notify' => ['orga@example.org'],
        'from' => 'noreply@example.org',
        'retention_days' => 90,
        'turnstile_site_key' => '0x...',
        'access' => ['team' => 'my-team', 'aud' => '...'],
        'texts' => ['intro' => '', 'confirmed' => '', 'declined' => ''],
    ],
],
```

- **Names:** Every person gives a real name and optionally a nickname, and chooses which of the two appears on the website. Real names, e-mail addresses and Discord names never leave the database except through the admin page.
- **Seats:** Each person can tick that they take part remotely only. Seats on site go out in the order of registration and count only the people on site. A team that does not fit goes to the waiting list or takes part remotely, as it chose in the form. Organisers can move teams in the admin page.
- **Exports:** The admin page exports a CSV with real names, for example for the security staff, and `teams-YYYY.json` with team names and shown names only. Put that file in `_input/`, and `jam:add-project` offers the teams.
- **Corrections:** The admin page warns about the same team name or contact address twice, people in more than one team, and contact addresses that look like a typo. Organisers can edit the team name and the people of a team, also after the deadline, as lines of `Real name; nickname; Discord; remote; programme` with the programme as its code, for example `MTD.ba`, change a contact address, which mails a new link there, and merge two registrations, for duplicates or teams that join: the merged team keeps the place of the target, people in both stay once, and its seats are checked again if it needs more than both had.
- **Deletion:** Every run of the site workflow deletes registrations whose jam ended more than `retention_days` ago.
- **Organisers:** `notify` lists addresses that get a mail for each new, changed or cancelled registration. To keep private addresses out of the public repository, put them comma-separated in the GitHub secret `JAM_REGISTRATION_NOTIFY` instead.
- **Privacy:** The imprint gets a section on the registration, linked from the form. Check it for your organisation.

### Cloudflare setup

1. Book **Workers Paid**, which the Email Service needs to mail any address.
2. Enable sending for the domain of `from` under **Email Service → Sending**.
3. Create a **Turnstile** widget for the domain and the `pages.dev` host of the project. Put the site key in the config and the secret key in the GitHub secret `TURNSTILE_SECRET`.
4. Create a **Cloudflare Access** self-hosted application for `/admin` and `/api/admin` on the domain, and `/admin` on `<project>.pages.dev` and `*.<project>.pages.dev`. Use One-time PIN and a policy with the organisers' addresses. Put the team name and the AUD tag in the config.
5. Give the deploy token `D1: Edit` in addition to `Cloudflare Pages: Edit`.
6. Create a second token with only `Email Sending: Edit` and store it as the GitHub secret `EMAIL_API_TOKEN`. It is handed to the function, so it should not be able to do anything else.

The workflow then creates one D1 database for production and one for previews, applies the migrations, and sets the bindings and secrets of the Pages project.

To run the functions locally, use a short storage path on Windows, for example `npx wrangler pages dev _site --d1 JAM_DB --persist-to C:/tmp/jam`. Long paths make the local database fail.

## Rooms

With `rooms.enabled` and the registration form, confirmed teams on site choose their room before the jam at `/rooms`, so that everyone knows where to set up. Organisers manage rooms and teams at `/admin/rooms`.

```php
'rooms' => [
    'enabled' => true,
    'closes' => '',                    // empty: the start of the jam; afterwards only organisers move teams
    'max_teams' => 4,                  // for rooms without max_teams
    'list' => [                        // the rooms an empty year starts with
        ['name' => 'GST', 'features' => 'Computers, graphic tablets', 'seats' => 25],
        ['name' => 'DMS', 'features' => 'Computers', 'seats' => 6, 'max_teams' => 1],
    ],
    'texts' => ['intro' => ''],
],
```

- **Rooms:** They live in the database. The first time the page loads, a year without rooms gets the rooms of `list`. After that, organisers add, change and delete rooms on the admin page, and `list` has no effect. Deleting every room fills the year from `list` again.
- **Teams:** The teams of the upload page: `_data/teams/YYYY.yaml` with `people`, the number of people of a team on site, or else the confirmed registrations placed on site. A team in the file without `people` takes the people on site of its registration, a team with `people: 0` takes part remotely and gets no room. Choices are stored by the slug of the team name, so a renamed team chooses again. Only people on site count. A room takes a team while it has fewer teams than `max_teams` and enough free seats. The check and the choice are one statement, so two teams cannot take the last seats at once. Teams that are declined or moved to remote later drop out, and their seats are free again.
- **Choosing:** Like on the upload page, anyone of a team picks the team from the list and books a room, so it does not depend on the contact. The browser remembers the team. Anyone could book for another team, as with uploads; organisers fix that on the admin page.
- **Links (optional):** The private link of a registration opens the page with the team chosen (`/rooms#token`). When rooms are on, confirming a team on site mails it a new link to `/rooms` and to its registration, which replaces the link of the first mail. The admin page mails the link to one team or to every team without a room. A link is only replaced when its mail went out.
- **Organisers:** On the admin page, organisers move any team into any room, also into a full one, and see overbooked rooms. The page prints as a list of the rooms and their teams.
- No setup is needed beyond the registration form: the workflow applies the migration of the rooms.

## Team repositories

With `repos.enabled` and the registration form, a team requests a private GitHub repository at `/repo`, made from the template of its engine in the organisation of the site. Organisers see and correct the requests at `/admin/repos`.

```php
'repos' => [
    'enabled' => true,
    'org' => 'My-Jam-2026',            // GitHub organisation with the templates
    'name' => '{team}',                // name of each repository and team, {year} and {team} (slug); default '{year}-{team}'
    'closes' => '',                    // empty: the end of the jam
    'max_users' => 10,
    'engines' => [                     // key => label and template repository in the organisation
        'unity' => ['label' => 'Unity', 'template' => 'template-unity'],
    ],
    'texts' => ['intro' => ''],        // Markdown above the form
],
```

- **A request:** anyone of a team picks the team from the list of the upload page, the engine and the GitHub usernames, and enters the shared code. The function checks the usernames with GitHub, creates the private repository from the template, a team of the same name in the organisation with admin rights on it, and adds the people as maintainers of that team. GitHub invites who is not in the organisation yet. Each team gets one repository.
- **Wrong team:** the code only keeps out people who do not take part. Every request mails the contact of the chosen team. On the admin page, *Move* gives a repository to the right team (repository and GitHub team are renamed, content and people stay), *Release* renames it to `…-released-N` and frees the team for a new request, *Add people* adds more usernames, and *Remove people* takes a wrong one out of the team: GitHub ends the membership or the invitation, and who is in no other request of the jam leaves the organisation, so the seat is free again (owners stay). The request form refuses the team name as usernames.
- **Incomplete requests:** creating the team is tried again a few times. If GitHub still fails after the repository was created, the request is marked *incomplete* on the admin page with the answer of GitHub, and *Repair* creates the team, gives it the repository and adds the people again.
- **Seats:** on GitHub Team, every person with access to a private repository takes a seat.

### GitHub setup

1. An organisation with three template repositories (*Settings → Template repository*). Base permission *No access*, members may not create repositories.
2. A fine-grained personal access token of an owner: resource owner the organisation, *All repositories*, repository permissions *Administration: Read and write* and *Contents: Read-only*, organisation permission *Members: Read and write*. As the GitHub secret `JAM_GITHUB_TOKEN` of the site.
3. The shared code as the GitHub secret `JAM_REPO_CODE`. The workflow hands both to the Pages project and applies the migration.

## Upload page

With `submission.enabled`, a site gets a page at `/submit`, where teams upload their project at the end of the jam. Teams choose their team, enter the upload code from the announcement and upload:

- **Games:** one ZIP file for each platform. **Animations:** one video file. The preset sets which.
- **README.md:** the template is at `/submit/README.md`, to link in an announcement, and once a team is chosen also with the team filled in. It follows the READMEs of earlier jams: the title as the first heading, then `Team`, `Team Members`, `Description` and, for games, `Controls` and an optional `How to Play`. The function checks that the title is replaced and every required section has text. HTML comments in the template are hints and do not count.
- **Screenshots:** a number of images, checked for their size in the browser.

README and screenshots are needed with the first upload of a team. Later uploads, for example a bugfix, may leave them out. The page suggests the next version (1.0.0, then 1.0.1, …) and builds the file name, for example `TheAwesomes_MostAwesomeGame_Win_1.0.0.zip`. A version must be higher than the last one of the same platform, so nothing is ever overwritten. Uploads after the deadline are marked as late, and organisers get a mail for each upload.

```php
'submission' => [
    'enabled' => true,
    'deadline' => '',                    // empty: the end of the latest jam; later uploads are marked as late
    'closes' => '2027-01-31 23:59',      // empty: open while enabled is true
    'max_size_mb' => 4096,
    'screenshots' => ['min' => 4, 'max' => 8, 'width' => 1920, 'height' => 1080],
    'texts' => ['intro' => ''],
    // turnstile_site_key, notify and from: empty uses the settings of the registration form.
],
```

- **Teams:** `_data/teams/YYYY.yaml` with a list of team names, for example `- The Awesomes`, or entries like `- name: The Awesomes` with `people: 4` for the room choice. A file without names offers no team yet. Without the file, the page offers the confirmed registrations of the registration form. Do not rename a team after its first upload: its folder in the bucket follows the name.
- **Categories:** with `categories` in `_data/jams/YYYY.yaml`, a team chooses one of them with its first upload, and may change it later. The awards are then given in each category: `winner: <key>` on a project shows the name of its category as the award, next to the awards of `config/jam.php`. The year page gets a filter for each category its projects use, and the project page shows it. Names and descriptions can be changed at any time; keep the `key`, because uploads and projects refer to it.

  ```yaml
  categories:
    - key: purists
      name: Purists
      description: No AI at all.
  ```

  `labels.category` names them on the site (default `Category`), `submission.texts.category_label` and `category_hint` on the upload page. The choice of a team is in `YYYY/<team>/category.json`, `jam:add-project --submission` writes it to the project as `category: <key>`.
- **Storage:** the files go to a private R2 bucket `<project>-submissions` in the EU, `<project>-submissions-preview` for previews. Each team has a folder `YYYY/<team>/` with `uploads/`, `README.md`, every earlier README in `readme/`, and the screenshots in `screenshots/`. Large files are uploaded in parts of 50 MB, so there is no limit from the functions.

### Cloudflare setup

1. Give the deploy token `Workers R2 Storage: Edit`. Without it, create the two buckets by hand in the EU jurisdiction.
2. Create a Turnstile widget for the domain and the `pages.dev` host, if the registration form does not have one yet. Put the site key in the config and the secret key in the GitHub secret `TURNSTILE_SECRET`.
3. Store the upload code as the GitHub secret `JAM_SUBMISSION_CODE`, and announce it to the teams, for example on Discord. It is compared without case.

The workflow then creates the buckets and binds them to the Pages project as `JAM_SUBMISSIONS`. To try the page locally, build the site and run `npx wrangler pages dev _site --r2 JAM_SUBMISSIONS --binding JAM_SUBMISSION_CODE=test --binding TURNSTILE_SECRET=1x0000000000000000000000000000000AA` with the Turnstile test key `1x00000000000000000000AA` in the config.

### Adding the submissions to the site

```bash
php hyde jam:fetch-submissions                          # every team, latest file of each platform
php hyde jam:add-project --submission=the-awesomes      # one project from the folder of a team
```

`jam:fetch-submissions` downloads to `submissions/YYYY/<team>/` (add `/submissions` to `.gitignore`): the latest file of each platform, the README.md and the screenshots, and puts the README.md into each ZIP file. `--all` takes every version, `--team=<folder>` only some teams, `--from=<folder>` a local copy of the bucket instead of R2. It needs `R2_ACCOUNT_ID`, `R2_ACCESS_KEY_ID` and `R2_SECRET_ACCESS_KEY` in `.env`, from an R2 token that can read the bucket. The bucket is `<project>-submissions`, or `R2_SUBMISSIONS_BUCKET`. A second run only downloads what changed.

`jam:add-project --submission=<team>` takes name, team, members, description and controls from the README, the first screenshot as header image, all screenshots for the gallery, and the ZIP files with their platform. It only asks for what is not in the README, for example the number of players and the awards.

## Discord

Three commands set up the Discord server of a jam from `_data/teams/YYYY.yaml`, the list of the upload page and the rooms.

```bash
php hyde jam:discord-setup --dry-run      # what would change
php hyde jam:discord-setup                # a role, a text and a voice channel per team
php hyde jam:discord-roles                # gives people their team role, from _input/registrations-YYYY.csv
php hyde jam:discord-archive              # after the jam: archive the team channels
```

- **Setup:** Each team gets a role with its name, `#<slug>` and a voice channel with its name in the category `Teams YYYY` (a second one, `Teams YYYY (2)`, after 25 teams: a category holds 50 channels). Everyone can see, write and talk in every team channel. The team moderates its own: it deletes and pins messages, mutes, deafens and disconnects people in its voice channel, and with Manage Permissions it can shut a single person out of its channels. Each role gets a color: a color of its own per team, or round robin through `discord.role_colors`. A role keeps a color it has, a role without one gets it. The member list shows each team separately (`discord.hoist_roles`, also for roles that exist). A second run only adds what is missing, so run it again when teams are added. Renamed teams get new channels, so do not rename a team once its channels exist. At the end the command lists an emoji per role (🇦, 🇧, …) in blocks of at most 20, the limit of reactions on a message, for reaction roles in a bot such as MEE6.
- **Roles:** Export the CSV on the admin page of the registrations and save it as `_input/registrations-YYYY.csv` (`_input/` stays out of the repo, the file holds real names). The command looks up each Discord name on the server, by username or else by display name or nickname, and gives the person the role of the team, matched by its slug. An entry may hold several names or a user id, such as `Nexilon / nexilon`, `Pete (pixelpete)` or `Pete - 123456789012345678`: the first that fits exactly one member counts, and the table shows who it is. Other files work too, separated by commas, semicolons or tabs, with a column for the team and one with Discord in its name. It skips cancelled registrations. It reports people who are not on the server (yet), names that fit several members, and teams that are not in the list. Run it again once more people have joined. `--csv=<file>` reads another file.
- **Former participants (optional):** With `discord.alumni_role`, for example `Game Jam Alum`, `jam:discord-archive` first gives that role to every member of a team, and `jam:discord-setup` sorts the team roles right above it. For a list of an earlier year, `jam:discord-roles --role="Game Jam Alum" --csv=<file>` gives one role to everyone in a CSV file with the columns Team and Discord.
- **Archive:** It moves the text channels of `Teams YYYY` to the category `Archive YYYY`, synced with its permissions, and deletes the voice channels, the team roles and the empty category. A missing archive category takes the permissions of the newest `Archive …` category there is, so it is hidden the same way; without one, it is hidden from @everyone. A role counts as a team role when its name is the name of one of the channels. Bot roles, roles in the permissions of the categories and `discord.keep_roles` stay. `--category="<name>"` archives other categories, for example of a year before these commands, with `--year` for the archive. It always shows its changes and asks first, unless `--force`.
- `--year` takes another jam than the latest, `--dry-run` only shows the changes.

```php
'discord' => [
    'teams_category' => 'Teams {year}',
    'archive_category' => 'Archive {year}',
    'hoist_roles' => true,             // show each team separately in the member list
    'role_colors' => [],               // round robin, e.g. ['#1ABC9C', '#3498DB']; empty: a color of its own per team
    'keep_roles' => ['Orga'],          // never deleted by jam:discord-archive
    'alumni_role' => 'Game Jam Alum',  // for the members of the teams when archiving, below the team roles
],
```

### Discord setup

1. Create an application in the [Discord Developer Portal](https://discord.com/developers/applications), and under **Bot** turn on **Server Members Intent**: `jam:discord-roles` searches the members with it.
2. Invite the bot with the scope `bot` and the permission Administrator (`https://discord.com/oauth2/authorize?client_id=<application id>&scope=bot&permissions=8`). Discord only lets administrators grant Manage Permissions in a channel, which the teams get, and the bot reads the hidden archive with it.
3. In the server settings, drag the role of the bot above the team roles and the alumni role. A bot for reaction roles needs its role above the team roles as well.
4. Put `DISCORD_BOT_TOKEN` (Bot, Reset Token) and `DISCORD_GUILD_ID` (right click on the server with developer mode on, Copy Server ID) into the `.env` of the site.

## Deployment

Sites use the reusable workflow with a short workflow file of their own:

```yaml
name: Site
on:
  push: { branches: [main] }
  pull_request:
  schedule: [{ cron: '0 4 * * *' }]
  workflow_dispatch:
jobs:
  site:
    permissions:
      contents: read
      pull-requests: write
    uses: Hagenberg-Jams/jam-engine/.github/workflows/site.yml@v0.4.0
    with:
      project-name: my-jam
      site-url: https://example.org
    secrets: inherit
```

The daily run removes past events from the home page and writes a released topic into the HTML.

The workflow is pinned to the same release as the package, so a change to the build or the deployment only reaches a site through a pull request in that site.

## Releases and updates

1. Build a feature on a branch of this repository. New features are off by default and switched on in the `config/jam.php` of a site.
2. To try it on a site before the release, open a branch in the site repository that points to the engine branch, and open a pull request there. Its preview shows the feature:

   ```json
   "hagenberg-jams/jam-engine": "dev-my-feature"
   ```

   ```yaml
   uses: Hagenberg-Jams/jam-engine/.github/workflows/site.yml@my-feature
   ```

3. Merge the feature here and tag a release, for example `git tag -a v0.3.0 -m "..." && git push origin v0.3.0`. The release workflow runs the tests and creates the GitHub release.
4. Once the release exists, open the pull requests in the sites:

   ```bash
   composer update-sites -- v0.3.0                                 # every site of the organisation that uses the engine
   composer update-sites -- v0.3.0 Hagenberg-Jams/<site>           # only this site
   ```

   It needs git and an authenticated `gh`. For each site it updates the package in `composer.lock` and the shared workflow in `.github/workflows` to the release, in one pull request on the branch `engine-<version>`. Sites that are already on the release or have that branch are skipped, so it can run again.
5. Check the preview of each pull request, then merge. To publish a feature on all sites at the same time, merge the pull requests of all sites one after the other.

Dependabot in the sites only updates third-party packages. It ignores the engine and does not watch the workflow, so that a release reaches the sites right away instead of with the weekly update.

Do not merge engine updates into a site from one week before its jam until the end of its voting, unless they fix a problem.

## Commands

`jam:create-jam`, `jam:topic-release`, `jam:add-project`, `jam:fetch-submissions`, `jam:discord-setup`, `jam:discord-roles`, `jam:discord-archive`, `jam:add-sponsor`, `jam:remove-sponsor`, `jam:validate`, `jam:check-links`, `jam:migrate-data`, `jam:print`, `jam:sync-r2`, `jam:update-checksums` and `jam:convert-images`.

## Development

```bash
composer install && npm install
composer test          # Pint, PHPStan and Pest
npm test               # Pages Function
npm run test:browser   # Playwright, needs: npx playwright install chromium
```
