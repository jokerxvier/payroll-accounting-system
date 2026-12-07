<?php

declare(strict_types=1);

namespace App\Support;

final class ContactReturnUrl
{
    public static function resolve(?string $candidate, ?int $contactId = null, ?string $host = null): string
    {
        $fallback = route('admin.contacts.index', absolute: false);
        if ($candidate === null || str_contains($candidate, '\\') || preg_match('/[\x00-\x1F\x7F]/', $candidate)) {
            return $fallback;
        }
        $parts = parse_url($candidate);
        if ($parts === false || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || (isset($parts['host']) && ($host === null || $parts['host'] !== $host))
            || (isset($parts['scheme']) && ! in_array($parts['scheme'], ['http', 'https'], true))) {
            return $fallback;
        }
        $path = $parts['path'] ?? '';
        $show = $contactId === null ? null : route('admin.contacts.show', $contactId, false);
        if ($path !== $fallback && ($show === null || $path !== $show)) {
            return $fallback;
        }
        parse_str($parts['query'] ?? '', $query);
        $keys = $path === $fallback ? ['search', 'role', 'page'] : ['tab', 'category', 'search', 'status', 'email', 'sort', 'direction', 'page', 'return_to'];
        $query = array_filter(array_intersect_key($query, array_flip($keys)), static fn ($value): bool => is_string($value));
        if (isset($query['return_to'])) {
            $query['return_to'] = self::resolve($query['return_to']);
        }

        return $path.($query === [] ? '' : '?'.http_build_query($query));
    }
}
