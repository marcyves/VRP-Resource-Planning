<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        $now = now();
        $seen = [];
        $inserts = [];

        DB::table('expenses')
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->orderBy('id')
            ->select(['company_id', 'category'])
            ->get()
            ->each(function ($expense) use (&$seen, &$inserts, $now): void {
                $name = trim((string) $expense->category);
                if ($name === '') {
                    return;
                }

                $key = $expense->company_id.'|'.mb_strtolower($name);
                if (isset($seen[$key])) {
                    return;
                }

                $seen[$key] = true;
                $inserts[] = [
                    'company_id' => $expense->company_id,
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            });

        foreach (array_chunk($inserts, 100) as $chunk) {
            DB::table('expense_categories')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_categories');
    }
};
