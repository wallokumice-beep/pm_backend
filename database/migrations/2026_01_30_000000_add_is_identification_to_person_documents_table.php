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
        Schema::table('person_documents', function (Blueprint $table) {
            if (!Schema::hasColumn('person_documents', 'is_identification')) {
                $table->tinyInteger('is_identification')->default(0)->nullable()->after('document_size_kb');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('person_documents', function (Blueprint $table) {
            if (Schema::hasColumn('person_documents', 'is_identification')) {
                $table->dropColumn('is_identification');
            }
        });
    }
};
