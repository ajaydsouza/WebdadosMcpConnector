<?php

namespace Modules\WebdadosMcpConnector\Console\Commands;

use Illuminate\Console\Command;
use Modules\WebdadosMcpConnector\Support\DiscoveryFiles as Files;

class DiscoveryFiles extends Command
{
    protected $signature = 'webdadosmcpconnector:discovery-files';

    protected $description = 'Write the OAuth discovery documents into .well-known when FreeScout\'s root .htaccess hides it from Laravel.';

    public function handle()
    {
        if (!Files::needed()) {
            $this->info('Not needed: FreeScout\'s root .htaccess does not hide /.well-known, so the module\'s routes serve the documents.');

            return 0;
        }
        $written = Files::ensure();
        $this->info($written ? "Written:\n".implode("\n", $written) : 'Already up to date.');

        return 0;
    }
}
