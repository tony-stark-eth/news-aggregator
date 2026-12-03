<?php

declare(strict_types=1);

namespace App\ReaderApi\GoogleReader;

use Symfony\Component\HttpFoundation\Request;

/**
 * Request parameters that may repeat. Google Reader clients send `i=1&i=2` and `xt=…&xt=…`, which PHP's `$_GET` and
 * `$_POST` collapse to the last value, so the raw query string and the raw form body are parsed here (`i[]=` too).
 */
final readonly class RawParameters
{
    /**
     * @param array<string, list<string>> $values
     */
    private function __construct(
        private array $values,
    ) {
    }

    /**
     * Without a raw form body (multipart, or a body PHP already consumed) the parsed body is used.
     */
    public static function fromRequest(Request $request): self
    {
        $query = self::parse($request->server->getString('QUERY_STRING'));
        $content = $request->getContent();
        $body = $content !== '' && \in_array($request->getContentTypeFormat(), ['form', null], true)
            ? self::parse($content)
            : self::fromArray($request->request->all());

        $values = $query->values;
        foreach ($body->values as $name => $list) {
            $values[$name] = [...$values[$name] ?? [], ...$list];
        }

        return new self($values);
    }

    public static function parse(string ...$encoded): self
    {
        $values = [];
        foreach ($encoded as $source) {
            foreach (explode('&', $source) as $pair) {
                [$name, $value] = self::pair($pair);
                if ($name !== '') {
                    $values[$name][] = $value;
                }
            }
        }

        return new self($values);
    }

    /**
     * @return list<string>
     */
    public function all(string $name): array
    {
        return $this->values[$name] ?? [];
    }

    public function first(string $name): ?string
    {
        return $this->values[$name][0] ?? null;
    }

    /**
     * @return array{string, string} name without a trailing `[]`, value
     */
    private static function pair(string $pair): array
    {
        [$name, $value] = explode('=', $pair, 2) + [
            1 => '',
        ];
        $name = urldecode($name);

        return [str_ends_with($name, '[]') ? substr($name, 0, -2) : $name, urldecode($value)];
    }

    /**
     * @param array<array-key, mixed> $parsed
     */
    private static function fromArray(array $parsed): self
    {
        $values = [];
        foreach ($parsed as $name => $value) {
            $strings = array_filter(\is_array($value) ? $value : [$value], \is_string(...));
            foreach ($strings as $string) {
                $values[(string) $name][] = $string;
            }
        }

        return new self($values);
    }
}
