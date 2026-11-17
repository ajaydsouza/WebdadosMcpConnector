<?php

namespace Modules\WebdadosMcpConnector\Entities;

use Illuminate\Database\Eloquent\Model;

class AuditEntry extends Model
{
    protected $table = 'webdadosmcpconnector_audit';

    public $timestamps = false;

    protected $dates = ['created_at'];
}
