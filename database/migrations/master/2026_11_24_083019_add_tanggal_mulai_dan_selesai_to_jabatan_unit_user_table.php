<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'master_sys';

    public function up(): void
    {
        Schema::connection($this->connection)
            ->table('jabatan_unit_user', function (Blueprint $table) {
                $table->date('tanggal_mulai')->nullable();
                $table->date('tanggal_selesai')->nullable();
            });
    }

    public function down(): void
    {
        Schema::connection($this->connection)
            ->table('jabatan_unit_user', function (Blueprint $table) {
                $table->dropColumn([
                    'tanggal_mulai',
                    'tanggal_selesai',
                ]);
            });
    }
};