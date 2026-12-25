<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gr_repositories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            // Relative to GIT_REVIEW_REPOS_ROOT, e.g. "Marketplace".
            $table->string('path', 255)->unique();
            $table->string('default_base_branch', 255)->nullable();
            // User id from the host app; no foreign key so the module can move to its own project (D-017).
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gr_repositories');
    }
};
