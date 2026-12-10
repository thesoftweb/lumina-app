<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reenrollment_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->comment('matrícula do ano atual')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->comment('ano da rematrícula')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 20);
            $table->string('outcome', 20);
            $table->date('next_contact_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reenrollment_contacts');
    }
};
