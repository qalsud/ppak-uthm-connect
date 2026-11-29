<?php

use Illuminate\Support\Facades\Log;

test('csp reports are logged without authentication', function () {
    Log::spy();

    $this->postJson('/csp-report', [
        'csp-report' => [
            'document-uri' => 'https://ppakuthm.com/admin',
            'violated-directive' => 'script-src-elem',
            'effective-directive' => 'script-src-elem',
            'blocked-uri' => 'https://evil.example/x.js',
            'source-file' => 'https://ppakuthm.com/admin',
            'line-number' => 42,
            'disposition' => 'report',
        ],
    ])->assertNoContent();

    Log::shouldHaveReceived('warning')->once();
});

test('malformed csp reports are ignored', function () {
    Log::spy();

    $this->post('/csp-report', [], [], [], [
        'CONTENT_TYPE' => 'application/csp-report',
    ], 'not-json')
        ->assertNoContent();

    Log::shouldNotHaveReceived('warning');
});
