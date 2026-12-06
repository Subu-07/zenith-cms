<?php

declare(strict_types=1);

use ZiraPHP\Orm\Migration\Migration;
use ZiraPHP\Orm\Schema\Blueprint;
use ZiraPHP\Orm\Schema\Builder;

/** Uploaded files. The files themselves live in the media storage (public/uploads by default). */
return new class extends Migration {
    public function up(Builder $schema): void
    {
        $schema->create('media', function (Blueprint $table): void {
            $table->id();
            $table->string('path', 255)->unique();
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->json('sizes')->nullable();
            $table->string('alt', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['mime_type']);
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('media');
    }
};
