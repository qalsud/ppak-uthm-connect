<?php

test('baseline security headers are present on web responses', function () {
    $this->get('/')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
});

test('baseline security headers are present on error responses too', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
});

test('the report-only csp carries a nonce and a reporting endpoint', function () {
    $response = $this->get('/')->assertOk();

    $policy = $response->headers->get('Content-Security-Policy-Report-Only');

    expect($policy)
        ->toBeString()
        ->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("script-src 'self' 'nonce-")
        ->toContain('report-uri');

    preg_match("/'nonce-([^']+)'/", (string) $policy, $matches);

    expect($matches[1] ?? null)->not->toBeNull()
        ->and($response->headers->get('Reporting-Endpoints'))->toContain('/csp-report');

    $response->assertSee('nonce="'.$matches[1].'"', false);
});

test('csp allows the configured reverb websocket origin', function () {
    config(['security.csp.reverb_ws' => 'wss://ws.example.test']);

    $policy = $this->get('/')
        ->assertOk()
        ->headers->get('Content-Security-Policy-Report-Only');

    expect($policy)
        ->toContain('wss://ws.example.test')
        ->toContain('https://ws.example.test');
});

test('csp switches to enforcement mode when report-only is disabled', function () {
    config(['security.csp.report_only' => false]);

    $this->get('/')
        ->assertOk()
        ->assertHeader('Content-Security-Policy');
});
