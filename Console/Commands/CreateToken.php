<?php

namespace Modules\WebdadosMcpConnector\Console\Commands;

use App\User;
use Illuminate\Console\Command;
use Modules\WebdadosMcpConnector\Auth\Tokens;
use Modules\WebdadosMcpConnector\Entities\Token;

class CreateToken extends Command
{
    protected $signature = 'webdadosmcpconnector:create-token {email : The FreeScout user the token acts as}
        {--name=Personal token : A name to recognise the token by}
        {--scopes=read : Space or comma separated: read, write, send}
        {--days=0 : Days until it expires, 0 for never}';

    protected $description = 'Create a personal MCP access token for a user. The token is shown once.';

    public function handle()
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (!$user || $user->status != User::STATUS_ACTIVE) {
            $this->error('No active user with that email.');

            return 1;
        }

        $scopes = Tokens::normalizeScopes(preg_split('/[\s,]+/', (string) $this->option('scopes'), -1, PREG_SPLIT_NO_EMPTY));
        if (!$scopes) {
            $this->error('No valid scope given.');

            return 1;
        }
        $days = (int) $this->option('days');

        list($token, $plain) = Tokens::create($user->id, Token::TYPE_PERSONAL, $this->option('name'), $scopes, $days ? now()->addDays($days) : null);

        $this->info('Token for '.$user->email.' ('.implode(' ', $scopes).'):');
        $this->line($plain);

        return 0;
    }
}
