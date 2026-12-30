<?php

declare(strict_types=1);

namespace Wispr;

/**
 * Every framework failure, in one place. `wispr explain CODE` reads this file,
 * and so does the HTTP error renderer: the message cannot drift from the code.
 */
final class ErrorCatalogue
{
    /** @var array<string, array{status: int, message: string, fix: string}> */
    public const CODES = [
        'E_ROUTE_NOT_FOUND' => [
            'status' => 404,
            'message' => 'No route matches this path.',
            'fix' => 'Run `wispr map` after adding an attribute, and check the path.',
        ],
        'E_METHOD_NOT_ALLOWED' => [
            'status' => 405,
            'message' => 'Wrong verb for this path.',
            'fix' => 'Use the verb declared in the attribute.',
        ],
        'E_MAP_STALE' => [
            'status' => 500,
            'message' => 'app.map.php is older than the code.',
            'fix' => 'Run `wispr map` and commit the result.',
        ],
        'E_MAP_SCAN_UNREADABLE' => [
            'status' => 500,
            'message' => 'A directory listed in boot.php cannot be read.',
            'fix' => 'Check the path and its permissions: a scan prefix must point at a readable directory.',
        ],
        'E_PACKAGE_NOT_INSTALLED' => [
            'status' => 500,
            'message' => 'A package named in boot.php is not installed.',
            'fix' => 'Run `composer require wispr/<name>`, then `composer dump-autoload`, or remove the package from boot.php.',
        ],
        'E_MAP_MISSING' => [
            'status' => 500,
            'message' => 'app.map.php is missing, and this is not a development boot.',
            'fix' => 'Run `wispr map`, or set APP_ENV=dev to discover the sources at boot.',
        ],
        'E_MAP_INVALID' => [
            'status' => 500,
            'message' => 'app.map.php is malformed: an entry is missing a field the kernel needs.',
            'fix' => 'Run `wispr map` to rebuild it, commit the result, and check nothing edited it by hand.',
        ],
        'E_REQUEST_TARGET' => [
            'status' => 400,
            'message' => 'The request target is not an absolute path.',
            'fix' => 'Send an origin-form request line, for example GET /bookings; a target such as //host/path is refused.',
        ],
        'E_REQUEST_NOT_JSON' => [
            'status' => 415,
            'message' => 'The request body is not declared as JSON.',
            'fix' => 'Send Content-Type: application/json with a JSON object as the body; a form post is refused.',
        ],
        'E_REQUEST_TOO_LARGE' => [
            'status' => 413,
            'message' => 'The request body is larger than this route accepts.',
            'fix' => 'Send a smaller body, or raise the maxBytes argument of Request::json() for this route.',
        ],
        'E_REQUEST_JSON_INVALID' => [
            'status' => 400,
            'message' => 'The request body is not a JSON object.',
            'fix' => 'Send a JSON object, for example {"device":"…"}; an array, a scalar or malformed text is refused.',
        ],
        'E_CSRF' => [
            'status' => 403,
            'message' => 'The form token is missing or does not match this session.',
            'fix' => 'Send the token from GET /csrf in the _csrf_token field or the X-CSRF-Token header.',
        ],
        'E_HANDLER_INVALID' => [
            'status' => 500,
            'message' => 'A route handler did not return a Response.',
            'fix' => 'A handler must return Wispr\\Response; check the return type.',
        ],
        'E_CONTAINER' => [
            'status' => 500,
            'message' => 'A dependency could not be built.',
            'fix' => 'Give the class a class-typed constructor, or no constructor at all.',
        ],
        'E_INTERNAL' => [
            'status' => 500,
            'message' => 'Internal error.',
            'fix' => 'Read the server log.',
        ],
    ];

    /** @return array{status: int, message: string, fix: string} */
    public static function of(string $code): array
    {
        return self::CODES[$code] ?? [
            'status' => 500,
            'message' => 'Unknown error code: ' . $code,
            'fix' => 'Declare it in Wispr\\ErrorCatalogue.',
        ];
    }

    /** @param array<string, mixed> $extra */
    public static function error(string $code, array $extra = []): HttpError
    {
        $entry = self::of($code);

        return new HttpError($entry['status'], $code, $entry['message'], $entry['fix'], $extra);
    }
}
