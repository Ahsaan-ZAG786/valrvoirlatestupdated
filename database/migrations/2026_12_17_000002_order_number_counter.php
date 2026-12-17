<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_number_counters', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->unsignedBigInteger('last_number');
        });

        DB::table('order_number_counters')->insert([
            'id' => 1,
            'last_number' => (int) DB::table('orders')->max('number'),
        ]);
    }
};
