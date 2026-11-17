<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWebdadosmcpconnectorAuditTable extends Migration
{
    /**
     * One row per write made through the connector: who, through which app, what, and the result.
     */
    public function up()
    {
        Schema::create('webdadosmcpconnector_audit', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id')->unsigned()->index();
            $table->integer('token_id')->unsigned()->nullable();
            $table->string('client', 191)->nullable();
            $table->string('tool', 64);
            $table->integer('conversation_id')->unsigned()->nullable()->index();
            $table->text('details')->nullable();
            $table->boolean('success');
            $table->string('message', 255)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down()
    {
        Schema::dropIfExists('webdadosmcpconnector_audit');
    }
}
