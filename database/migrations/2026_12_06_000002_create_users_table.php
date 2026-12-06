<?php

declare(strict_types=1);

use ZiraPHP\Orm\Migration\Migration;
use ZiraPHP\Orm\Schema\Blueprint;
use ZiraPHP\Orm\Schema\Builder;

return new class extends Migration {
    public function up(Builder $schema): void
    {
        $schema->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('email', 190)->unique();
            $table->string('password_hash');
            $table->foreignId('role_id')->constrained('roles');
            $table->string('status', 20)->default('active')->index();
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('users');
    }
};
