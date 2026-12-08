<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_category_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'sort_order']);
        });

        Schema::table('expense_categories', function (Blueprint $table) {
            $table->foreignId('folder_id')
                ->nullable()
                ->after('name')
                ->constrained('expense_category_folders')
                ->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0)->after('folder_id');
            $table->index(['company_id', 'folder_id', 'sort_order']);
        });

        $companyIds = DB::table('expense_categories')->distinct()->pluck('company_id');
        foreach ($companyIds as $companyId) {
            $rows = DB::table('expense_categories')
                ->where('company_id', $companyId)
                ->orderBy('name')
                ->get(['id']);

            foreach ($rows as $index => $row) {
                DB::table('expense_categories')
                    ->where('id', $row->id)
                    ->update(['sort_order' => $index]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropForeign(['folder_id']);
            $table->dropIndex(['company_id', 'folder_id', 'sort_order']);
            $table->dropColumn(['folder_id', 'sort_order']);
        });

        Schema::dropIfExists('expense_category_folders');
    }
};
