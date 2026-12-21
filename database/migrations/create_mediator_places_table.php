<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mediator_places', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->morphs('holder');
            $table->string('field', 100);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['media_id', 'holder_type', 'holder_id', 'field'], 'mediator_places_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mediator_places');
    }
};
