<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWebdadosmcpconnectorOauthTables extends Migration
{
    /**
     * OAuth clients (registered dynamically), authorization codes and refresh tokens.
     * Codes, secrets and refresh tokens are stored as SHA-256 hashes only.
     */
    public function up()
    {
        Schema::create('webdadosmcpconnector_oauth_clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('client_id', 100)->unique();
            $table->string('secret_hash', 64)->nullable();
            $table->string('name', 191);
            $table->text('redirect_uris');
            $table->string('auth_method', 30)->default('none');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webdadosmcpconnector_oauth_codes', function (Blueprint $table) {
            $table->increments('id');
            $table->string('code_hash', 64)->unique();
            $table->string('client_id', 100);
            $table->integer('user_id')->unsigned();
            $table->text('redirect_uri');
            $table->string('code_challenge', 128);
            $table->string('scopes', 100);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webdadosmcpconnector_oauth_refresh_tokens', function (Blueprint $table) {
            $table->increments('id');
            $table->string('token_hash', 64)->unique();
            $table->string('family', 32)->index();
            $table->string('client_id', 100)->index();
            $table->integer('user_id')->unsigned()->index();
            $table->string('scopes', 100);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('webdadosmcpconnector_tokens', function (Blueprint $table) {
            $table->string('family', 32)->nullable()->index();
        });
    }

    public function down()
    {
        Schema::table('webdadosmcpconnector_tokens', function (Blueprint $table) {
            $table->dropColumn('family');
        });
        Schema::dropIfExists('webdadosmcpconnector_oauth_refresh_tokens');
        Schema::dropIfExists('webdadosmcpconnector_oauth_codes');
        Schema::dropIfExists('webdadosmcpconnector_oauth_clients');
    }
}
