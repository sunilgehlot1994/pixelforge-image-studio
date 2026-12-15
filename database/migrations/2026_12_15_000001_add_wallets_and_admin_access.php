<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false);
            $table->bigInteger('balance_units')->default(0);
            $table->bigInteger('reserved_units')->default(0);
        });
        Schema::table('generations', function (Blueprint $table) {
            $table->bigInteger('reserved_units')->default(0);
        });
        Schema::create('credit_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount_units');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_purchases');
        Schema::table('generations', fn(Blueprint $table) => $table->dropColumn('reserved_units'));
        Schema::table('users', fn(Blueprint $table) => $table->dropColumn(['is_admin', 'balance_units', 'reserved_units']));
    }
};
