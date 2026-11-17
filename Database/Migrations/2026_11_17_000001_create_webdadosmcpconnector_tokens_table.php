<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWebdadosmcpconnectorTokensTable extends Migration
{
    /**
     * Access tokens: personal tokens created by a user, and OAuth access tokens.
     * Only a hash of the secret is stored; the selector finds the row.
     */
    public function up()
    {
        Schema::create('webdadosmcpconnector_tokens', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id')->unsigned()->index();
            $table->string('type', 20)->default('personal');
            $table->string('name', 100)->nullable();
            $table->string('selector', 32)->unique();
            $table->string('secret_hash', 64);
            $table->string('scopes', 100);
            $table->string('client_id', 100)->nullable()->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('webdadosmcpconnector_tokens');
    }
}
