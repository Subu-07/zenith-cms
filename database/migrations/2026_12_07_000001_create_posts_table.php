<?php

declare(strict_types=1);

use ZiraPHP\Orm\Migration\Migration;
use ZiraPHP\Orm\Schema\Blueprint;
use ZiraPHP\Orm\Schema\Builder;

/** Posts and pages share one table; "type" tells them apart. */
return new class extends Migration {
    public function up(Builder $schema): void
    {
        $schema->create('posts', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 20);
            $table->string('title', 200);
            $table->string('slug', 200);
            $table->text('excerpt')->nullable();
            $table->text('body')->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('featured_image', 500)->nullable();
            $table->string('seo_title', 200)->nullable();
            $table->string('seo_description', 300)->nullable();
            $table->timestamps();

            $table->unique(['type', 'slug']);
            $table->index(['type', 'status', 'published_at']);
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('posts');
    }
};
