<?php

declare(strict_types=1);

use ZiraPHP\Orm\Migration\Migration;
use ZiraPHP\Orm\Schema\Blueprint;
use ZiraPHP\Orm\Schema\Builder;

/** Earlier versions of a post's title, excerpt and body. */
return new class extends Migration {
    public function up(Builder $schema): void
    {
        $schema->create('revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->text('excerpt')->nullable();
            $table->text('body')->nullable();
            $table->timestamps();

            $table->index(['post_id', 'id']);
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('revisions');
    }
};
