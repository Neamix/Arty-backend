<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->dateTime('due_date')->nullable();
            $table->timestamps();

            $table->index('workspace_id');
            $table->index(['project_id', 'created_at', 'id'], 'leads_project_created_index');
            $table->index(['project_id', 'due_date', 'id'], 'leads_project_due_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
