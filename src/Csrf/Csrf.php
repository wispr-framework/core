<?php

declare(strict_types=1);

namespace Wispr\Csrf;

use Wispr\ErrorCatalogue;
use Wispr\Request;
use Wispr\Session\Session;

/**
 * Cross-site request forgery, for cookie-based sessions only.
 *
 * A request that arrives without a session cookie has no session state a forged
 * form could reuse, so it is left alone: that is what keeps the JSON API usable
 * without a token dance. A request that does carry the cookie must prove it
 * comes from the site itself.
 */
final class Csrf
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    private const HEADER = 'x-csrf-token';

    /** The one field name a form posts — here, and in every package that speaks CSRF. */
    public const FIELD = '_csrf_token';

    /**
     * The name `countersign` and the panel used before the two were unified. It is
     * still read for one release so an application that hand-writes its forms does not
     * break mid-deployment; nothing emits it any more.
     */
    public const LEGACY_FIELD = '_token';

    public function __construct(
        private readonly Session $session,
        private readonly string $key = self::FIELD,
    ) {
    }

    /** The hidden field's name, for a view that writes the input by hand. */
    public function fieldName(): string
    {
        return $this->key;
    }

    /**
     * The token a state-changing request carried: the configured field first, then the
     * legacy alias (`_token`) when the default name is in use.
     */
    public function posted(Request $request): mixed
    {
        $sent = $request->post[$this->key] ?? null;

        if ($sent === null && $this->key === self::FIELD) {
            $sent = $request->post[self::LEGACY_FIELD] ?? null;
        }

        return $sent;
    }

    /**
     * Refuses any state-changing request without a valid token — cookie or not.
     *
     * guard() deliberately lets a cookieless request through, so a cached public
     * page can post without a session. That is right for a contact form and
     * wrong for anything that writes a row somebody will see: a public pledge,
     * a comment, a vote. Use this one there.
     */
    public function guardStrict(Request $request): void
    {
        if (in_array($request->method, self::SAFE_METHODS, true)) {
            return;
        }

        $sent = $this->posted($request) ?? $request->header(self::HEADER);

        if (!$this->verify($sent)) {
            throw ErrorCatalogue::error('E_CSRF');
        }
    }

    /**
     * The token for this session, created on first use. Stable, so every form on
     * every page of one session carries the same value.
     */
    public function token(): string
    {
        $token = $this->session->get($this->key);

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set($this->key, $token);
        }

        return $token;
    }

    /** Constant-time comparison; anything that is not a string simply fails. */
    public function verify(mixed $token): bool
    {
        $expected = $this->session->get($this->key);

        if (!is_string($expected) || $expected === '') {
            return false;
        }

        return is_string($token) && hash_equals($expected, $token);
    }

    /** A ready-to-paste hidden input, escaped. */
    public function field(): string
    {
        return '<input type="hidden" name="' . e($this->key) . '" value="' . e($this->token()) . '">';
    }

    /**
     * Refuses a state-changing request that carries a session cookie but no valid
     * token. Called by the front controller before dispatch, so no handler can
     * forget it.
     */
    public function guard(Request $request): void
    {
        if (in_array($request->method, self::SAFE_METHODS, true)) {
            return;
        }

        if (!$this->session->fromCookie()) {
            return;
        }

        $sent = $this->posted($request) ?? $request->header(self::HEADER);

        if (!$this->verify($sent)) {
            throw ErrorCatalogue::error('E_CSRF');
        }
    }
}
