<?php

declare(strict_types=1);

use ZiraPHP\Orm\Migration\Migration;
use ZiraPHP\Orm\Schema\Blueprint;
use ZiraPHP\Orm\Schema\Builder;

/** Categories and tags ("terms"), and which posts they are attached to. */
return new class extends Migration {
    public function up(Builder $schema): void
    {
        $schema->create('terms', function (Blueprint $table): void {
            $table->id();
            $table->string('taxonomy', 20);
            $table->string('name', 100);
            $table->string('slug', 120);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['taxonomy', 'slug']);
        });

        $schema->create('post_terms', function (Blueprint $table): void {
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained('terms')->cascadeOnDelete();

            $table->primary(['post_id', 'term_id']);
            $table->index('term_id');
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('post_terms');
        $schema->dropIfExists('terms');
    }
};
