<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use HagenbergJams\JamEngine\Discord\HttpDiscordApi;

/** @param array<int, Response> $responses */
function discordHttp(array $responses, array &$history = []): HttpDiscordApi
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return new HttpDiscordApi('token', '42', 'jam:discord-setup', new Client(['handler' => $stack, 'http_errors' => false]));
}

it('waits and tries again when Discord limits the rate', function (): void {
    $history = [];
    $api = discordHttp([
        new Response(429, [], json_encode(['retry_after' => 0.01])),
        new Response(200, [], json_encode([['id' => '42', 'name' => '@everyone', 'position' => 0], ['id' => '7', 'name' => 'Team', 'position' => 1, 'managed' => true]])),
    ], $history);

    expect($api->roles())->toBe([
        ['id' => '42', 'name' => '@everyone', 'position' => 0, 'managed' => false, 'color' => 0, 'hoist' => false],
        ['id' => '7', 'name' => 'Team', 'position' => 1, 'managed' => true, 'color' => 0, 'hoist' => false],
    ])
        ->and($history)->toHaveCount(2)
        ->and((string) $history[1]['request']->getUri())->toBe('guilds/42/roles')
        ->and($history[1]['request']->getHeaderLine('X-Audit-Log-Reason'))->toBe('jam%3Adiscord-setup');
});

it('finds a member by id, and none when the user is not on the server', function (): void {
    $api = discordHttp([
        new Response(200, [], json_encode(['user' => ['id' => '5', 'username' => 'pete'], 'roles' => ['7']])),
        new Response(404, [], json_encode(['message' => 'Unknown Member'])),
    ]);

    expect($api->memberById('5'))->toBe(['user' => ['id' => '5', 'username' => 'pete', 'global_name' => null], 'nick' => null, 'roles' => ['7']])
        ->and($api->memberById('6'))->toBeNull();
});

it('explains what is wrong when Discord refuses', function (): void {
    $api = discordHttp([new Response(403, [], json_encode(['message' => 'Missing Permissions']))]);

    expect(fn() => $api->deleteRole('7'))->toThrow(RuntimeException::class, 'failed with 403 (Missing Permissions). The bot needs Administrator');
});
