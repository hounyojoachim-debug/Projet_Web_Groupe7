<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('school_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->string('name'); // Ex: 6e A, 1re F3
            $table->string('level'); // primary ou secondary
            $table->string('grade'); // Ex: CM2, 3e, Terminale
            $table->string('track')->nullable(); // general, technique ou série (C, F3...)
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['academic_year_id', 'name']);
            $table->index(['level', 'grade']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('school_classes');
    }
};
