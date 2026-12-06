<?php

declare(strict_types=1);

use ZiraPHP\Orm\Migration\Migration;
use ZiraPHP\Orm\Schema\Blueprint;
use ZiraPHP\Orm\Schema\Builder;

return new class extends Migration {
    public function up(Builder $schema): void
    {
        $schema->create('login_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('throttle_key', 64)->unique();   // sha256 of email + IP address
            $table->integer('attempts')->default(0);
            $table->bigInteger('last_attempt_at');
            $table->bigInteger('locked_until')->default(0);
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('login_attempts');
    }
};
