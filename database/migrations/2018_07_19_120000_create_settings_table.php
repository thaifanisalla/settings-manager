<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->increments('id');
            // Null means "not tenant scoped", which is how the upstream
            // package behaves when no tenant resolver is registered.
            $table->string('tenant_id', 64)->nullable();
            $table->string('bag', 100);
            $table->string('key');
            $table->enum('type', ['array', 'bool', 'float', 'integer', 'json', 'string'])->default('string');
            $table->text('value');

            $table->index(['tenant_id', 'bag']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
