<?php

namespace Modules\WebdadosMcpConnector\Support;

/**
 * Admin switches, stored in FreeScout's options table.
 */
class Settings
{
    const OPTION_PREFIX = 'webdadosmcpconnector.';

    /**
     * Defaults: the endpoint is on once the module is active; changes and sending stay off until
     * an administrator turns them on (one switch, writes_enabled).
     */
    const DEFAULTS = [
        'enabled'         => true,
        'writes_enabled'  => false,
        'allowed_origins' => "https://claude.ai\nhttps://claude.com",
    ];

    public static function get($key)
    {
        return \Option::get(self::OPTION_PREFIX.$key, self::DEFAULTS[$key] ?? null);
    }

    public static function set($key, $value)
    {
        \Option::set(self::OPTION_PREFIX.$key, $value);
    }

    public static function enabled()
    {
        return (bool) self::get('enabled');
    }

    public static function writesEnabled()
    {
        return (bool) self::get('writes_enabled');
    }

    /**
     * Sending is allowed with the same switch as changes: each person still chooses, when
     * connecting, whether their assistant may send, and every email needs confirm_send.
     */
    public static function sendingEnabled()
    {
        return self::writesEnabled();
    }

    /**
     * Browser origins allowed to call the endpoint, besides FreeScout's own. Requests without an
     * Origin header (desktop and server-side clients) are not affected.
     *
     * @return string[]
     */
    public static function allowedOrigins()
    {
        $origins = preg_split('/[\s,]+/', (string) self::get('allowed_origins'), -1, PREG_SPLIT_NO_EMPTY);
        $origins[] = self::origin(config('app.url'));

        return array_values(array_unique(array_filter(array_map([self::class, 'origin'], $origins))));
    }

    /**
     * scheme://host[:port] of a URL, lowercase.
     */
    public static function origin($url)
    {
        $parts = parse_url(trim((string) $url));
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        return strtolower($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''));
    }
}
