<?php

declare(strict_types=1);

use ZiraPHP\Orm\Migration\Migration;
use ZiraPHP\Orm\Schema\Blueprint;
use ZiraPHP\Orm\Schema\Builder;

/** Tokens for the content API. Only a SHA-256 hash of each token is stored. */
return new class extends Migration {
    public function up(Builder $schema): void
    {
        $schema->create('api_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('token_hash', 64)->unique();
            $table->string('prefix', 16);
            $table->dateTime('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('api_tokens');
    }
};
