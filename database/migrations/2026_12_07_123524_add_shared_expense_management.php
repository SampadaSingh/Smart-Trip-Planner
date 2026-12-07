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
        Schema::create('trip_expense_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 190);
            $table->string('status', 20)->default('pending');
            $table->timestamps();
            $table->unique(['trip_id', 'email']);
            $table->index(['user_id', 'status']);
        });
        Schema::table('expense_records', function (Blueprint $table) {
            $table->foreignId('paid_by_member_id')->nullable()->constrained('trip_expense_members')->restrictOnDelete();
            $table->json('split_details')->nullable();
            $table->uuid('request_key')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->softDeletes();
            $table->unique(['trip_id', 'request_key']);
        });
        Schema::create('trip_expense_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->char('currency', 3);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->unique(['trip_id', 'currency']);
        });
        Schema::create('expense_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_member_id')->constrained('trip_expense_members')->restrictOnDelete();
            $table->foreignId('to_member_id')->constrained('trip_expense_members')->restrictOnDelete();
            $table->char('currency', 3);
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->uuid('request_key');
            $table->timestamps();
            $table->unique(['trip_id', 'request_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('expense_settlements');
        Schema::dropIfExists('trip_expense_budgets');
        Schema::table('expense_records', function (Blueprint $table) {
            $table->dropForeign(['paid_by_member_id']);
            $table->dropUnique(['trip_id', 'request_key']);
            $table->dropColumn(['paid_by_member_id', 'split_details', 'request_key', 'revision', 'deleted_at']);
        });
        Schema::dropIfExists('trip_expense_members');
    }
};
