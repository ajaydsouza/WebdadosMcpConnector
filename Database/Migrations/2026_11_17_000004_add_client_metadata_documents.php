<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client ID Metadata Documents: the client_id is the URL of the app's document, so it needs more
 * room, and a fetched document is kept until its cache lifetime ends.
 */
class AddClientMetadataDocuments extends Migration
{
    const TABLES = [
        'webdadosmcpconnector_oauth_clients',
        'webdadosmcpconnector_oauth_codes',
        'webdadosmcpconnector_oauth_refresh_tokens',
        'webdadosmcpconnector_tokens',
    ];

    public function up()
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                // 191: the longest indexed string on utf8mb4 with older MySQL.
                $table->string('client_id', 191)->nullable($name == 'webdadosmcpconnector_tokens')->change();
            });
        }
        Schema::table('webdadosmcpconnector_oauth_clients', function (Blueprint $table) {
            $table->timestamp('metadata_expires_at')->nullable();
        });
    }

    public function down()
    {
        Schema::table('webdadosmcpconnector_oauth_clients', function (Blueprint $table) {
            $table->dropColumn('metadata_expires_at');
        });
    }
}
