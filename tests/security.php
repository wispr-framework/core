<?php

declare(strict_types=1);

/**
 * The security headers, proved without HTTP: build the policy, read the string.
 *
 * Run: php tests/security.php
 */

require __DIR__ . '/bootstrap.php';

use Wispr\Response;
use Wispr\Security\Headers;

$harness = new Harness();

echo "production policy\n";
$strict = Headers::production();
$policy = $strict->policy('/');

$harness->ok('default-src is self', str_contains($policy, "default-src 'self'"));
$harness->ok('script-src is self, nothing else', str_contains($policy, "script-src 'self';"));
$harness->ok('style-src is self, nothing else', str_contains($policy, "style-src 'self';"));
$harness->ok('img-src is self and data: by default', str_contains($policy, "img-src 'self' data:;"));
$harness->ok('forms stay on the origin', str_contains($policy, "form-action 'self'"));
$harness->ok('no base tag hijacking', str_contains($policy, "base-uri 'none'"));
$harness->ok('no framing', str_contains($policy, "frame-ancestors 'none'"));
$harness->ok('no plugins', str_contains($policy, "object-src 'none'"));
$harness->ok('no unsafe-inline in production', !str_contains($policy, 'unsafe-inline'));
$harness->ok('no nonce unless one was asked for', !str_contains($policy, 'nonce-'));

echo "\nheaders\n";
$headers = $strict->headers('/');
$harness->ok('nosniff', ($headers['X-Content-Type-Options'] ?? '') === 'nosniff');
$harness->ok('X-Frame-Options DENY', ($headers['X-Frame-Options'] ?? '') === 'DENY');
$harness->ok('Referrer-Policy no-referrer', ($headers['Referrer-Policy'] ?? '') === 'no-referrer');
$harness->ok('Permissions-Policy narrows the device APIs', str_contains($headers['Permissions-Policy'] ?? '', 'camera=()'));
$harness->ok('no HSTS until it is asked for', !isset($headers['Strict-Transport-Security']));
$harness->ok('hsts() adds it in production', isset($strict->hsts()->headers('/')['Strict-Transport-Security']));
$harness->ok('a custom max-age is carried', str_contains(Headers::production()->hsts(600)->headers('/')['Strict-Transport-Security'] ?? '', 'max-age=600'));
$harness->ok('a referrer policy can be chosen', (Headers::production()->referrer('strict-origin-when-cross-origin')->headers('/')['Referrer-Policy'] ?? '') === 'strict-origin-when-cross-origin');

echo "\nimages\n";
$shop = Headers::production()->allowImages('https:');
$harness->ok('https: is added to img-src only', str_contains($shop->policy('/'), "img-src 'self' data: https:;"));
$harness->ok('it does not loosen script-src', str_contains($shop->policy('/'), "script-src 'self';"));
$harness->ok('a source is not listed twice', substr_count($shop->allowImages('https:')->policy('/'), 'https:') === 1);

echo "\none page's exception\n";
$withBookmarklet = Headers::production()->allowInline('/bookmarklet');
$harness->ok('the page gets unsafe-inline in script-src', str_contains($withBookmarklet->policy('/bookmarklet'), "script-src 'self' 'unsafe-inline'"));
$harness->ok('a child path inherits it', str_contains($withBookmarklet->policy('/bookmarklet/install'), "script-src 'self' 'unsafe-inline'"));
$harness->ok('another page does not', str_contains($withBookmarklet->policy('/'), "script-src 'self';"));
$harness->ok('a prefix that only starts the same does not match', str_contains($withBookmarklet->policy('/bookmarkletx'), "script-src 'self';"));
$harness->ok('style-src is untouched by a script exception', str_contains($withBookmarklet->policy('/bookmarklet'), "style-src 'self';"));
$harness->ok('a style exception is its own call', str_contains(Headers::production()->allowInline('/report', 'style')->policy('/report'), "style-src 'self' 'unsafe-inline'"));
$harness->throws(
    'an unknown directive is refused',
    static fn () => Headers::production()->allowInline('/x', 'img'),
    \InvalidArgumentException::class,
);

echo "\nnonce\n";
$withNonce = Headers::production();
$nonce = $withNonce->nonce();
$noncePolicy = $withNonce->policy('/');
$harness->ok('the nonce is long enough to be unguessable', strlen($nonce) >= 20);
$harness->ok('the policy carries it in script-src', str_contains($noncePolicy, "script-src 'self' 'nonce-" . $nonce . "'"));
$harness->ok('no unsafe-inline next to a nonce', !str_contains($noncePolicy, 'unsafe-inline'));
$harness->ok('the nonce is stable within one response', $withNonce->nonce() === $nonce);
$harness->ok('two responses get two nonces', Headers::production()->nonce() !== Headers::production()->nonce());
$harness->ok('style-src does not take the script nonce', str_contains($noncePolicy, "style-src 'self';"));

echo "\nAPP_ENV decides the development allowance\n";
putenv('APP_ENV=dev');
$dev = Headers::fromEnvironment()->hsts();
$devPolicy = $dev->policy('/');
$harness->ok('dev allows inline scripts (the toolbar)', str_contains($devPolicy, "script-src 'self' 'unsafe-inline'"));
$harness->ok('dev allows inline styles', str_contains($devPolicy, "style-src 'self' 'unsafe-inline'"));
$harness->ok('hsts is not sent from a development host', !isset($dev->headers('/')['Strict-Transport-Security']));
putenv('APP_ENV=prod');
$prodPolicy = Headers::fromEnvironment()->policy('/');
$harness->ok('prod does not, and the path cannot change that', !str_contains($prodPolicy, 'unsafe-inline'));

echo "\napplying to a response\n";
$applied = Headers::production()->allowInline('/bookmarklet')->apply(Response::html('<p>ok</p>'), '/bookmarklet');
$sent = $applied->headers();
$harness->ok('the CSP lands on the response', str_contains($sent['Content-Security-Policy'] ?? '', "script-src 'self' 'unsafe-inline'"));
$harness->ok('the response keeps its own headers', ($sent['Content-Type'] ?? '') === 'text/html; charset=utf-8');
$harness->ok('the body is untouched', $applied->body() === '<p>ok</p>');
$harness->ok('the status is untouched', $applied->status() === 200);
$harness->ok('a redirect is dressed the same way', Headers::production()->apply(Response::redirect('/login'), '/login')->status() === 303);

exit($harness->report());
