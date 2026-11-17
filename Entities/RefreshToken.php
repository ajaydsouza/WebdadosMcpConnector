<?php

namespace Modules\WebdadosMcpConnector\Entities;

use Illuminate\Database\Eloquent\Model;

class RefreshToken extends Model
{
    protected $table = 'webdadosmcpconnector_oauth_refresh_tokens';

    protected $dates = ['expires_at', 'used_at', 'revoked_at'];
}
