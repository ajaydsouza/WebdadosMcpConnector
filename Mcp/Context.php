<?php

namespace Modules\WebdadosMcpConnector\Mcp;

use App\User;
use Modules\WebdadosMcpConnector\Entities\Token;

/**
 * Who is calling: the FreeScout user the token belongs to, and the token itself (for its scopes).
 */
class Context
{
    /** @var User */
    public $user;

    /** @var Token */
    public $token;

    public function __construct(User $user, Token $token)
    {
        $this->user = $user;
        $this->token = $token;
    }

    public function hasScope($scope)
    {
        return $this->token->hasScope($scope);
    }
}
