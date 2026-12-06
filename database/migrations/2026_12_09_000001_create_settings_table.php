<?php

declare(strict_types=1);

use ZiraPHP\Orm\Migration\Migration;
use ZiraPHP\Orm\Schema\Blueprint;
use ZiraPHP\Orm\Schema\Builder;

/** Site settings changed in the admin panel, such as the active theme and the enabled plugins. */
return new class extends Migration {
    public function up(Builder $schema): void
    {
        $schema->create('settings', function (Blueprint $table): void {
            $table->string('key', 100)->primary();
            $table->text('value');
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('settings');
    }
};
