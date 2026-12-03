<?php

declare(strict_types=1);

namespace App\ReaderApi\Fever;

use Symfony\Component\HttpFoundation\Request;

/**
 * A Fever write: `mark=item|feed|group`, `as=read|unread|saved|unsaved`, `id` and, for feeds and groups, `before`
 * (unix time). Clients post these fields; the query string is read when the body lacks one.
 */
final readonly class FeverMark
{
    public function __construct(
        public string $type,
        public string $as,
        public int $id,
        public ?int $before = null,
    ) {
    }

    public static function fromRequest(Request $request): ?self
    {
        $type = self::field($request, 'mark');
        if ($type === '') {
            return null;
        }

        $before = self::field($request, 'before');

        return new self(
            $type,
            self::field($request, 'as'),
            (int) self::field($request, 'id'),
            $before === '' ? null : (int) $before,
        );
    }

    private static function field(Request $request, string $name): string
    {
        // all(): get() throws on an array (id[]=…)
        $value = $request->request->all()[$name] ?? $request->query->all()[$name] ?? null;

        return \is_scalar($value) ? trim((string) $value) : '';
    }
}
