@extends('layouts.app')

@push('meta')
<meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
@php
    $button = 'px-3 py-1 rounded border border-primary-600 text-sm cursor-pointer transition-colors hover:bg-gray-100 dark:hover:bg-gray-800 active:bg-gray-200 dark:active:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed';
    $field = 'rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1 text-sm';
@endphp

<section class="bg-primary-600 text-white py-12">
    <div class="container mx-auto px-4">
        <h1 class="text-3xl md:text-4xl font-bold mb-2">Team repositories {{ $year }}</h1>
        <p class="text-primary-200">Only organisers signed in through Cloudflare Access can see this page. Teams request their repository at <a class="underline" href="/repo">/repo</a>, and the contact of the chosen team gets a mail about it.</p>
    </div>
</section>

<section class="py-8">
    <div class="container mx-auto px-4">
        <div id="admin-summary" class="flex flex-wrap gap-4 mb-6" aria-live="polite"></div>

        <div class="flex flex-wrap gap-3 items-center mb-6">
            <button type="button" id="refresh" class="{{ $button }}">Refresh</button>
            <span class="text-sm text-gray-600 dark:text-gray-400 w-full">
                <strong>Repair</strong> finishes a request that is marked incomplete: it creates the GitHub team, gives it the repository and adds the people again.
                A team chose the wrong team in the list? <strong>Move</strong> gives the repository with its content and people to the right team: repository and GitHub team are renamed.
                Wrong username? <strong>Remove people</strong> takes it out of the team and ends its invitation, then <strong>Add people</strong> with the right one.
                <strong>Release</strong> frees a team for a new request: its repository and GitHub team are renamed to "…-released-N" and stay on GitHub, delete them there if they are of no use.
            </span>
        </div>

        <div id="admin-status" class="hidden rounded-lg p-4 mb-6 bg-green-100 dark:bg-green-900 text-green-900 dark:text-green-100" role="status" aria-live="polite"></div>
        <div id="admin-error" class="hidden rounded-lg p-4 mb-6 bg-red-100 dark:bg-red-900 text-red-900 dark:text-red-100" role="alert"></div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-gray-300 dark:border-gray-700">
                        <th class="py-2 pr-4">Team</th>
                        <th class="py-2 pr-4">Repository</th>
                        <th class="py-2 pr-4">Engine</th>
                        <th class="py-2 pr-4">People</th>
                        <th class="py-2 pr-4">Requested</th>
                        <th class="py-2">Actions</th>
                    </tr>
                </thead>
                <tbody id="repos"><tr><td colspan="6" class="py-4">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var body = document.getElementById('repos');
    var errorBox = document.getElementById('admin-error');
    var statusBox = document.getElementById('admin-status');
    var data = null;

    function element(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    function fail(text) {
        statusBox.classList.add('hidden');
        errorBox.textContent = text;
        errorBox.classList.remove('hidden');
    }

    function done(text) {
        errorBox.classList.add('hidden');
        statusBox.textContent = text;
        statusBox.classList.remove('hidden');
    }

    function button(text, handler, primary) {
        var node = element('button', '{{ $button }}' + (primary ? ' bg-primary-600 text-white hover:bg-primary-700' : ''), text);
        node.type = 'button';
        node.addEventListener('click', handler);
        return node;
    }

    function stat(label, value) {
        var box = element('div', 'rounded-lg px-4 py-2 bg-gray-100 dark:bg-gray-800');
        box.appendChild(element('div', 'text-2xl font-bold', String(value)));
        box.appendChild(element('div', 'text-sm text-gray-600 dark:text-gray-400', label));
        return box;
    }

    function act(payload, message) {
        return fetch('/api/admin/repos', { method: 'POST', cache: 'no-store', credentials: 'same-origin', headers: { 'content-type': 'application/json' }, body: JSON.stringify(payload) })
            .then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (result) { return { status: response.status, data: result }; });
            })
            .then(function (result) {
                if (result.status >= 300) {
                    var problems = {
                        target_has_repo: 'That team has a repository already. Release it first.',
                        repo_taken: 'GitHub already has a repository or team of that name. Rename or delete it on GitHub first.',
                        unknown_users: 'GitHub does not know: ' + (result.data.users || []).join(', '),
                        invalid_users: 'Not GitHub usernames: ' + (result.data.users || []).join(', '),
                        github: 'GitHub did not answer as expected. Please try again.',
                        repo_missing: 'The repository is not on GitHub anymore. Release the team, so it can request a new one.',
                        not_found: 'Not found. Please refresh.'
                    };
                    fail(problems[result.data.error] || 'That did not work (' + result.status + ').');
                } else {
                    done(message(result.data));
                }
                return load();
            })
            .catch(function () { fail('That did not work. Please check your connection.'); });
    }

    function actions(team, free) {
        var box = element('div', 'flex flex-wrap gap-2 items-center');
        if (!team.request) { return box; }

        if (team.request.status !== 'ready') {
            box.appendChild(button('Repair', function () {
                act({ action: 'repair', team: team.slug }, function (result) {
                    return result.status === 'ready' ? 'Repaired: the team of ' + team.name + ' has its repository and its people.'
                        : 'Still incomplete: ' + result.problem;
                });
            }, true));
        }

        var target = element('select', '{{ $field }}');
        target.appendChild(element('option', '', 'Move to…'));
        free.forEach(function (item) {
            var option = element('option', '', item.name);
            option.value = item.slug;
            target.appendChild(option);
        });
        box.appendChild(target);
        box.appendChild(button('Move', function () {
            if (!target.value) { fail('Choose the team to move the repository to.'); return; }
            var to = free.filter(function (item) { return item.slug === target.value; })[0];
            if (confirm('Give the repository of ' + team.name + ' to ' + to.name + '?')) {
                act({ action: 'move', team: team.slug, to: to.slug }, function (result) { return 'Moved: ' + to.name + ' now has ' + result.repo + '.'; });
            }
        }));
        box.appendChild(button('Release', function () {
            if (confirm('Release the repository of ' + team.name + '? It is renamed and stays on GitHub, and the team can request a new one.')) {
                act({ action: 'release', team: team.slug }, function (result) { return team.name + ' can request a new repository. The old one is now ' + result.repo + '.'; });
            }
        }));

        var users = element('input', '{{ $field }} w-40');
        users.placeholder = 'username, …';
        box.appendChild(users);
        box.appendChild(button('Add people', function () {
            if (!users.value.trim()) { return; }
            act({ action: 'invite', team: team.slug, users: users.value }, function (result) {
                return 'Added: ' + (result.invited.join(', ') || 'nobody') + (result.failed.length ? '. Failed: ' + result.failed.join(', ') : '');
            });
        }));
        box.appendChild(button('Remove people', function () {
            if (!users.value.trim()) { return; }
            if (confirm('Remove ' + users.value.trim() + ' from the team of ' + team.name + '? Their invitation ends, and who is in no other team leaves the organisation.')) {
                act({ action: 'remove', team: team.slug, users: users.value }, function (result) {
                    return 'Removed: ' + (result.removed.join(', ') || 'nobody') + (result.failed.length ? '. Failed: ' + result.failed.join(', ') : '');
                });
            }
        }));

        return box;
    }

    function render() {
        var withRepo = data.teams.filter(function (team) { return team.request; });
        var free = data.teams.filter(function (team) { return !team.request; });
        var summary = document.getElementById('admin-summary');
        summary.textContent = '';
        summary.appendChild(stat('teams with a repository', withRepo.length));
        summary.appendChild(stat('teams without', free.length));
        summary.appendChild(stat(data.open ? 'requests open' : 'requests closed', data.closes ? new Date(data.closes).toLocaleString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '–'));
        summary.appendChild(stat('organisation', data.org));

        body.textContent = '';
        data.teams.forEach(function (team) {
            var row = element('tr', 'border-b border-gray-200 dark:border-gray-800 align-top');
            row.appendChild(element('td', 'py-2 pr-4 font-semibold', team.name));
            var repo = element('td', 'py-2 pr-4');
            if (team.request) {
                var link = element('a', 'underline text-primary-600 dark:text-primary-400', team.request.repo);
                link.href = team.request.url;
                link.target = '_blank';
                link.rel = 'noopener';
                repo.appendChild(link);
                if (team.request.status === 'incomplete') {
                    repo.appendChild(element('div', 'text-red-700 dark:text-red-300 font-semibold', 'Incomplete: press Repair'));
                    if (team.request.problem) { repo.appendChild(element('div', 'text-xs text-red-700 dark:text-red-300', team.request.problem)); }
                } else if (team.request.status !== 'ready') {
                    repo.appendChild(element('div', 'text-amber-700 dark:text-amber-300', 'Still being created. If this stays, press Repair.'));
                }
            } else {
                repo.textContent = '–';
            }
            row.appendChild(repo);
            var engine = team.request ? data.engines.filter(function (item) { return item.key === team.request.engine; })[0] : null;
            row.appendChild(element('td', 'py-2 pr-4', engine ? engine.label : (team.request ? team.request.engine : '')));
            row.appendChild(element('td', 'py-2 pr-4 font-mono', team.request ? team.request.users.join(', ') : ''));
            row.appendChild(element('td', 'py-2 pr-4 whitespace-nowrap', team.request ? new Date(team.request.created_at).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : ''));
            var cell = element('td', 'py-2');
            cell.appendChild(actions(team, free));
            row.appendChild(cell);
            body.appendChild(row);
        });
    }

    function load() {
        return fetch('/api/admin/repos', { cache: 'no-store', credentials: 'same-origin' }).then(function (response) {
            if (response.status === 401) { fail('Not signed in through Cloudflare Access. Please reload the page.'); return null; }
            if (response.status === 503) { fail('Not configured: the site needs repos.org, and the secrets JAM_GITHUB_TOKEN and JAM_REPO_CODE.'); return null; }
            return response.json();
        }).then(function (result) {
            if (!result) { return; }
            data = result;
            render();
        }).catch(function () { fail('The repositories could not be loaded.'); });
    }

    document.getElementById('refresh').addEventListener('click', function () { statusBox.classList.add('hidden'); errorBox.classList.add('hidden'); load(); });
    load();
});
</script>
@endpush
