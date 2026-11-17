<?php

namespace Modules\WebdadosMcpConnector\Entities;

use Illuminate\Database\Eloquent\Model;

class OAuthCode extends Model
{
    protected $table = 'webdadosmcpconnector_oauth_codes';

    protected $dates = ['expires_at'];
}
