<?php

namespace Modules\WebdadosMcpConnector\Entities;

use Illuminate\Database\Eloquent\Model;

class Token extends Model
{
    const TYPE_PERSONAL = 'personal';
    const TYPE_OAUTH = 'oauth';

    protected $table = 'webdadosmcpconnector_tokens';

    protected $dates = ['last_used_at', 'expires_at', 'revoked_at'];

    protected $hidden = ['secret_hash'];

    public function user()
    {
        return $this->belongsTo(\App\User::class);
    }

    /**
     * @return string[]
     */
    public function getScopesArray()
    {
        return array_values(array_filter(explode(' ', (string) $this->scopes)));
    }

    public function hasScope($scope)
    {
        return in_array($scope, $this->getScopesArray(), true);
    }

    public function isUsable()
    {
        if ($this->revoked_at) {
            return false;
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }
}
