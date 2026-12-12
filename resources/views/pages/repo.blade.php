@extends('layouts.app')

@push('meta')
<meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
@php
    use HagenbergJams\JamEngine\Repos;

    $closes = Repos::closes();
    $intro = (string) config('jam.repos.texts.intro', '');
    $max = max(1, (int) config('jam.repos.max_users', 10));
    $button = 'px-4 py-2 rounded-lg font-semibold cursor-pointer transition-colors disabled:cursor-not-allowed disabled:opacity-50';
    $field = 'w-full max-w-xl rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2';
@endphp

<section class="bg-primary-600 text-white py-16">
    <div class="container mx-auto px-4">
        <h1 class="text-4xl md:text-5xl font-bold mb-2">Request a team repository</h1>
        <p class="text-xl text-primary-200">A private GitHub repository for your team at the {{ config('hyde.name') }} {{ $year }}, set up for your engine with Git LFS.@if($closes) Open until {{ $closes->format('l, j F, H:i') }}.@endif</p>
    </div>
</section>

<section class="py-12">
    <div class="container mx-auto px-4">
        @if($intro !== '')
            <div class="prose dark:prose-invert max-w-none mb-8">{!! \Illuminate\Support\Str::markdown($intro) !!}</div>
        @endif

        <div id="repo-message" class="hidden rounded-lg p-6 text-lg mb-8" role="status" aria-live="polite"></div>

        <form id="repo-form" class="hidden rounded-lg bg-gray-100 dark:bg-gray-800 p-6 mb-8 space-y-6" novalidate>
            <div>
                <label for="repo-team" class="block font-semibold mb-2">Your team</label>
                <select id="repo-team" name="team" required class="{{ $field }}">
                    <option value="">Choose your team…</option>
                </select>
                <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">Each team gets one repository. Please check that you choose your own team: its contact gets a mail about the request.
                    Your team is missing? Write to <a class="text-primary-600 dark:text-primary-400 underline" href="mailto:{{ config('jam.email') }}">{{ config('jam.email') }}</a>.</p>
            </div>

            <fieldset>
                <legend class="font-semibold mb-2">Engine</legend>
                <div id="repo-engines" class="flex flex-wrap gap-4"></div>
                <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">The repository starts with the <code>.gitignore</code>, <code>.gitattributes</code> (Git LFS) and a README for this engine.</p>
            </fieldset>

            <div>
                <label for="repo-users" class="block font-semibold mb-2">GitHub usernames of your team</label>
                <textarea id="repo-users" name="users" rows="4" required class="{{ $field }} font-mono" placeholder="octocat&#10;monalisa" autocomplete="off" spellcheck="false"></textarea>
                <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">One per line, at most {{ $max }}. Everyone gets an invitation to the GitHub organisation by mail and joins your team on accepting it. Your team gets admin rights on its repository.</p>
            </div>

            <div>
                <label for="repo-code" class="block font-semibold mb-2">Code</label>
                <input id="repo-code" name="code" required autocomplete="off" class="{{ $field }}">
                <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">The code was posted on Discord.</p>
            </div>

            <button type="submit" id="repo-submit" class="{{ $button }} bg-primary-600 text-white hover:bg-primary-700">Request the repository</button>
        </form>

        <div id="repo-done" class="hidden rounded-lg border-2 border-primary-600 p-6 mb-8 space-y-3">
            <p class="text-sm uppercase tracking-wide text-gray-600 dark:text-gray-400">Your repository</p>
            <p><a id="repo-link" class="text-2xl font-bold text-primary-600 dark:text-primary-400 underline break-all" href="#"></a></p>
            <p id="repo-invited"></p>
            <p>Next steps: accept the invitation (by mail, or at <a id="repo-invitation" class="underline" href="#"></a>), then run <code>git lfs install</code> once and clone the repository. The README in the repository explains the rest.</p>
        </div>

        <div id="repo-list-box" class="hidden">
            <h2 class="text-2xl font-bold mb-3">Teams with a repository</h2>
            <ul id="repo-list" class="flex flex-wrap gap-2"></ul>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('repo-form');
    var message = document.getElementById('repo-message');
    var picker = document.getElementById('repo-team');
    var submit = document.getElementById('repo-submit');
    var state = null;
    var done = false;

    function element(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    function show(text, kind) {
        message.textContent = text;
        message.className = 'rounded-lg p-6 text-lg mb-8 ' + (kind === 'error'
            ? 'bg-red-100 dark:bg-red-900 text-red-900 dark:text-red-100'
            : 'bg-green-100 dark:bg-green-900 text-green-900 dark:text-green-100');
    }

    function hide() { message.className = 'hidden'; }

    function render() {
        var chosen = picker.value;
        picker.length = 1;
        state.teams.forEach(function (team) {
            var option = element('option', '', team.request ? team.name + ' (has a repository)' : team.name);
            option.value = team.slug;
            option.disabled = Boolean(team.request);
            picker.appendChild(option);
        });
        picker.value = chosen;

        var engines = document.getElementById('repo-engines');
        if (!engines.childElementCount) {
            state.engines.forEach(function (engine, index) {
                var label = element('label', 'flex items-center gap-2 cursor-pointer');
                var input = element('input');
                input.type = 'radio';
                input.name = 'engine';
                input.value = engine.key;
                input.required = true;
                if (index === 0) { input.checked = true; }
                label.appendChild(input);
                label.appendChild(element('span', '', engine.label));
                engines.appendChild(label);
            });
        }

        var list = document.getElementById('repo-list');
        var withRepo = state.teams.filter(function (team) { return team.request; });
        list.textContent = '';
        withRepo.forEach(function (team) {
            var engine = state.engines.filter(function (item) { return item.key === team.request.engine; })[0];
            list.appendChild(element('li', 'rounded-full bg-gray-100 dark:bg-gray-800 px-3 py-1', team.name + (engine ? ' · ' + engine.label : '')));
        });
        document.getElementById('repo-list-box').classList.toggle('hidden', withRepo.length === 0);
        form.classList.toggle('hidden', !state.open || done);
        if (!state.open) {
            show('Requests for team repositories are closed. Please write to {{ config('jam.email') }} if your team still needs one.', 'ok');
        }
    }

    function load() {
        return fetch('/api/repos', { cache: 'no-store' }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) { return { status: response.status, data: data }; });
        }).then(function (result) {
            if (result.status >= 300) {
                show('Team repositories are not available right now. Please try again later.', 'error');
                return;
            }
            state = result.data;
            render();
        }).catch(function () { show('The page could not be loaded. Please reload it.', 'error'); });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        hide();
        var engine = form.querySelector('input[name="engine"]:checked');
        if (!picker.value) { show('Please choose your team.', 'error'); picker.focus(); return; }
        var users = document.getElementById('repo-users').value.split(/[\s,;]+/).filter(Boolean);
        if (users.length === 0) { show('Please enter the GitHub usernames of your team.', 'error'); return; }
        submit.disabled = true;
        submit.textContent = 'Creating the repository…';
        fetch('/api/repos', {
            method: 'POST',
            cache: 'no-store',
            headers: { 'content-type': 'application/json' },
            body: JSON.stringify({ team: picker.value, engine: engine ? engine.value : '', users: users, code: document.getElementById('repo-code').value }),
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) { return { status: response.status, data: data }; });
        }).then(function (result) {
            submit.disabled = false;
            submit.textContent = 'Request the repository';
            var data = result.data;
            if (result.status >= 300) {
                var problems = {
                    code: 'The code is not right. You find it on Discord.',
                    closed: 'Requests for team repositories are closed.',
                    not_found: 'Your team is not in the list anymore. Please reload the page.',
                    engine: 'Please choose your engine.',
                    no_users: 'Please enter the GitHub usernames of your team.',
                    team_name: 'Please enter the GitHub usernames of the people in your team, not the name of the team.',
                    too_many_users: 'Please enter at most ' + data.max + ' usernames.',
                    invalid_users: 'These are not GitHub usernames: ' + (data.users || []).join(', '),
                    unknown_users: 'GitHub does not know these usernames: ' + (data.users || []).join(', ') + '. Please check the spelling.',
                    exists: 'Your team already has a repository. If you did not request it, please write to {{ config('jam.email') }}.',
                    repo_taken: 'A repository of that name is already there. Please write to {{ config('jam.email') }}.',
                    github: 'GitHub did not answer as expected. Please try again in a minute.',
                    not_configured: 'Team repositories are not available right now. Please try again later.'
                };
                show(problems[data.error] || 'That did not work (' + result.status + '). Please try again.', 'error');
                return load();
            }
            done = true;
            form.classList.add('hidden');
            var link = document.getElementById('repo-link');
            link.href = data.url;
            link.textContent = data.url.replace('https://', '');
            var invitation = document.getElementById('repo-invitation');
            invitation.href = 'https://github.com/orgs/' + state.org + '/invitation';
            invitation.textContent = 'github.com/orgs/' + state.org + '/invitation';
            document.getElementById('repo-invited').textContent = 'Added: ' + data.invited.join(', ')
                + (data.failed.length ? '. Could not be added: ' + data.failed.join(', ') + '. Your team can invite them in the settings of the repository.' : '.');
            document.getElementById('repo-done').classList.remove('hidden');
            show('Done! Your repository is ready.', 'ok');
            load();
        }).catch(function () {
            submit.disabled = false;
            submit.textContent = 'Request the repository';
            show('That did not work. Please check your connection and reload the page: maybe the repository was created anyway.', 'error');
        });
    });

    load();
});
</script>
@endpush
