<?php

use Pest\Browser\ServerManager;

use function Amp\Socket\connect;

/*
 * The browser suite's HTTP server must end a 204 at its headers. amphp/http-server before 3.4.7
 * sent a Precognition 204 with `transfer-encoding: chunked` and then a separate `0\r\n\r\n`.
 * Chromium reads no body on a 204, so it could reuse the socket before those five bytes arrived
 * and read them as the start of the next response: the create page's reactive answer after a type
 * pick failed with net::ERR_INVALID_HTTP_RESPONSE, the record selector stayed disabled, and the
 * locked picker's create-page control timed out in fill() on CI.
 */
it('answers a Precognition 204 with no body framing, so a reused socket stays clean', function () {
    visit('/oriel-tasks-locked/create');

    $url = parse_url(ServerManager::instance()->http()->rewrite('/'));
    $body = '{"assignable_type":"App\\\\Models\\\\User","assignable_id":""}';

    $socket = connect("tcp://{$url['host']}:{$url['port']}");
    $socket->write("POST /oriel-tasks-locked HTTP/1.1\r\nHost: {$url['host']}\r\nConnection: keep-alive\r\n"
        ."Content-Type: application/json\r\nAccept: application/json\r\nPrecognition: true\r\n"
        ."Precognition-Validate-Only: assignable_type\r\nContent-Length: ".strlen($body)."\r\n\r\n{$body}"
        ."GET /up HTTP/1.1\r\nHost: {$url['host']}\r\nConnection: close\r\n\r\n");

    $raw = '';

    while (($chunk = $socket->read()) !== null) {
        $raw .= $chunk;
    }

    [$head, $rest] = explode("\r\n\r\n", $raw, 2);

    expect($head)->toStartWith('HTTP/1.1 204')
        ->and(strtolower($head))->not->toContain('transfer-encoding')
        // The positive control: the next response on the same socket starts right after.
        ->and($rest)->toStartWith('HTTP/1.1 200');
});
