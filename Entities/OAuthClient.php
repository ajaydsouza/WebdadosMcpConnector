<?php

namespace Modules\WebdadosMcpConnector\Entities;

use Illuminate\Database\Eloquent\Model;

class OAuthClient extends Model
{
    protected $table = 'webdadosmcpconnector_oauth_clients';

    protected $dates = ['last_used_at', 'metadata_expires_at'];

    protected $hidden = ['secret_hash'];

    /**
     * @return string[]
     */
    public function getRedirectUris()
    {
        return (array) json_decode((string) $this->redirect_uris, true);
    }

    /**
     * Exact match, as OAuth 2.1 requires. Loopback redirects (native apps such as Claude Code)
     * may use any port, per RFC 8252.
     */
    public function allowsRedirectUri($uri)
    {
        foreach ($this->getRedirectUris() as $registered) {
            if ($registered === $uri) {
                return true;
            }
            $a = parse_url($registered);
            $b = parse_url($uri);
            if (($a['scheme'] ?? '') === 'http' && ($b['scheme'] ?? '') === 'http'
                && in_array($a['host'] ?? '', ['127.0.0.1', 'localhost', '[::1]'], true)
                && ($a['host'] ?? '') === ($b['host'] ?? '')
                && ($a['path'] ?? '') === ($b['path'] ?? '')
                && ($a['query'] ?? '') === ($b['query'] ?? '')
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Origins of the redirect URIs, for the consent page's Content-Security-Policy. Loopback
     * redirects may use any port (RFC 8252).
     *
     * @return string[]
     */
    public function redirectOrigins()
    {
        $origins = [];
        foreach ($this->getRedirectUris() as $uri) {
            $parts = parse_url($uri);
            if (empty($parts['scheme']) || empty($parts['host'])) {
                continue;
            }
            $loopback = in_array($parts['host'], ['127.0.0.1', 'localhost', '[::1]'], true);
            $port = $loopback ? ':*' : (isset($parts['port']) ? ':'.$parts['port'] : '');
            $origins[] = strtolower($parts['scheme'].'://'.$parts['host']).$port;
        }

        return array_values(array_unique($origins));
    }

    /**
     * Host the user is sending access to, shown on the consent screen: the client's name is
     * chosen by the client, the redirect host is not.
     */
    public function redirectHosts()
    {
        return array_values(array_unique(array_filter(array_map(function ($uri) {
            return parse_url($uri, PHP_URL_HOST);
        }, $this->getRedirectUris()))));
    }

    /**
     * For an app identified by its metadata document (CIMD), the host that published it. The
     * name inside the document is the app's own claim; this host is not.
     *
     * @return string|null
     */
    public function documentHost()
    {
        return \Modules\WebdadosMcpConnector\OAuth\ClientMetadata::isUrl($this->client_id) ? parse_url($this->client_id, PHP_URL_HOST) : null;
    }
}
