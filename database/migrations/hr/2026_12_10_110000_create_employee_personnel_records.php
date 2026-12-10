<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_personnel_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained();
            $table->string('kind', 24);
            $table->text('title');
            $table->date('recorded_on')->nullable();
            $table->longText('details')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['employee_id', 'kind', 'recorded_on']);
        });

        Schema::create('employee_rehires', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained();
            $table->foreignId('employment_contract_id')->unique()->constrained();
            $table->date('separated_on');
            $table->date('rehired_on');
            $table->string('separation_status', 24);
            $table->timestamps();
            $table->unique(['employee_id', 'rehired_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_rehires');
        Schema::dropIfExists('employee_personnel_records');
    }
};
