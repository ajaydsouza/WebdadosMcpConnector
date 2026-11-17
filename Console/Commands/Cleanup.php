<?php

namespace Modules\WebdadosMcpConnector\Console\Commands;

use Illuminate\Console\Command;
use Modules\WebdadosMcpConnector\Support\Cleanup as Run;

class Cleanup extends Command
{
    protected $signature = 'webdadosmcpconnector:cleanup';

    protected $description = 'Remove expired sign-in codes and tokens, and app registrations unused for 90 days with no connection left. Runs daily.';

    public function handle()
    {
        foreach (Run::run() as $kind => $count) {
            $this->line(str_pad($kind, 16).$count);
        }

        return 0;
    }
}
