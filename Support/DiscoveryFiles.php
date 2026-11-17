<?php

namespace Modules\WebdadosMcpConnector\Support;

use Modules\WebdadosMcpConnector\OAuth\OAuthServer;

/**
 * Static copies of the OAuth discovery documents, for installs where FreeScout's own root
 * .htaccess keeps /.well-known away from Laravel.
 *
 * When FreeScout's app root is the web root (common on shared hosting), its root .htaccess
 * rewrites everything into public/ except paths containing /.well-known, so the routes for
 * the discovery documents never run. Apache serves files from the app root's .well-known folder
 * instead, so the documents are written there, with a small .htaccess block that sends them as
 * JSON with open CORS. Installs whose web root is public/ do not need them; the files are only
 * written when that .htaccess rule is present.
 */
class DiscoveryFiles
{
    const MARKER_BEGIN = '# BEGIN Webdados MCP Connector';
    const MARKER_END = '# END Webdados MCP Connector';

    /**
     * @return array file name => JSON document
     */
    public static function documents()
    {
        $server = json_encode(OAuthServer::serverMetadata(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return [
            'oauth-protected-resource'   => json_encode(OAuthServer::resourceMetadata(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'oauth-authorization-server' => $server,
            'openid-configuration'       => $server,
        ];
    }

    /**
     * Whether FreeScout's root .htaccess hides /.well-known from Laravel.
     */
    public static function needed()
    {
        $htaccess = base_path('.htaccess');

        return is_readable($htaccess) && strpos((string) file_get_contents($htaccess), 'well\-known') !== false;
    }

    /**
     * Writes or refreshes the files when needed. Cheap when they are current: one read per file.
     *
     * @return string[] What was written, for the console command.
     */
    public static function ensure()
    {
        if (!self::needed()) {
            return [];
        }

        $dir = base_path('.well-known');
        if (!is_dir($dir) && !@mkdir($dir, 0755)) {
            return [];
        }

        $written = [];
        foreach (self::documents() as $name => $json) {
            $path = $dir.'/'.$name;
            if (!is_file($path) || file_get_contents($path) !== $json) {
                if (@file_put_contents($path, $json) !== false) {
                    $written[] = $path;
                }
            }
        }

        $htaccess = $dir.'/.htaccess';
        $block = implode("\n", [
            self::MARKER_BEGIN,
            '<FilesMatch "^(oauth-protected-resource|oauth-authorization-server|openid-configuration)$">',
            '    ForceType application/json',
            '    <IfModule mod_headers.c>',
            '        Header set Access-Control-Allow-Origin "*"',
            '        Header set Cache-Control "no-store"',
            '    </IfModule>',
            '</FilesMatch>',
            self::MARKER_END,
        ]);
        $current = is_file($htaccess) ? (string) file_get_contents($htaccess) : '';
        if (strpos($current, $block) === false) {
            // Replace an older version of our block, keep anything else in the file.
            $pattern = '/'.preg_quote(self::MARKER_BEGIN, '/').'.*?'.preg_quote(self::MARKER_END, '/').'\n?/s';
            $other = trim(preg_replace($pattern, '', $current));
            if (@file_put_contents($htaccess, ($other !== '' ? $other."\n\n" : '').$block."\n") !== false) {
                $written[] = $htaccess;
            }
        }

        return $written;
    }
}
