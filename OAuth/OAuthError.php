<?php

namespace Modules\WebdadosMcpConnector\OAuth;

class OAuthError extends \Exception
{
    /** @var string */
    public $error;

    /** @var int */
    public $status;

    /**
     * Whether the error may be sent back to the client's redirect URI. False until the client and
     * its redirect URI are known to be genuine.
     *
     * @var bool
     */
    public $redirect;

    public function __construct($error, $description, $status = 400, $redirect = true)
    {
        parent::__construct($description);
        $this->error = $error;
        $this->status = $status;
        $this->redirect = $redirect;
    }

    public function toArray()
    {
        return ['error' => $this->error, 'error_description' => $this->getMessage()];
    }
}
