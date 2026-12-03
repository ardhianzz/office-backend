<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'master_sys';

    public function up(): void
    {
        Schema::connection($this->connection)->create('user_log', function (Blueprint $table) {
            $table->bigIncrements('id');

            // Pengguna yang melakukan aktivitas.
            // Nullable karena login gagal bisa berasal dari pengguna yang tidak dikenal.
            $table->unsignedBigInteger('user_id')->nullable();

            // Informasi aktivitas
            $table->string('activity', 100);
            $table->text('description')->nullable();
            $table->string('module', 100)->nullable();

            // Referensi data yang mengalami perubahan
            $table->string('reference_type', 150)->nullable();
            $table->string('reference_id', 100)->nullable();

            // Informasi request
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('method', 10)->nullable();
            $table->text('url')->nullable();
            $table->smallInteger('status_code')->nullable();

            // Audit perubahan data
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            // NIK atau username yang dicoba saat login
            $table->string('login_identifier', 150)->nullable();

            $table->timestamp('created_at')->useCurrent();

            // Index untuk pencarian log
            $table->index('user_id');
            $table->index('activity');
            $table->index('module');
            $table->index('created_at');
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)
            ->dropIfExists('user_log');
    }
};