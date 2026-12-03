<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('master_sys')
            ->table('jabatan_unit', function (Blueprint $table) {
                $table->dropColumn('level');
            });
    }

    public function down(): void
    {
        Schema::connection('master_sys')
            ->table('jabatan_unit', function (Blueprint $table) {
                $table->unsignedBigInteger('level')->nullable();
            });
    }
};