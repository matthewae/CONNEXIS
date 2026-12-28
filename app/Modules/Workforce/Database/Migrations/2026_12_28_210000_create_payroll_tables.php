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
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('holiday_on')->unique();
            $table->string('name', 80);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('cash_advances', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('purpose', 200);
            $table->date('requested_on');
            $table->date('pay_on');
            $table->string('status', 20);
            $table->date('paid_on')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['worker_id', 'status']);
        });

        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('pay_on');
            $table->string('status', 20);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'starts_on']);
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->decimal('amount', 15, 2);
            $table->string('note', 200);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->decimal('attendance_earnings', 15, 2);
            $table->decimal('overtime_earnings', 15, 2);
            $table->decimal('other_earnings', 15, 2);
            $table->decimal('other_deductions', 15, 2);
            $table->decimal('cash_advance_cap', 5, 2);
            $table->decimal('cash_advance_before', 15, 2);
            $table->decimal('cash_advance_deduction', 15, 2);
            $table->decimal('net_pay', 15, 2);
            $table->date('paid_on')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['payroll_period_id', 'worker_id']);
        });

        Schema::create('payslip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payslip_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->foreignId('position_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 200);
            $table->decimal('quantity', 10, 4);
            $table->decimal('rate', 15, 2);
            $table->decimal('multiplier', 5, 2);
            $table->decimal('amount', 15, 2);
        });

        Schema::create('cash_advance_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_advance_id')->constrained()->restrictOnDelete();
            $table->foreignId('payslip_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('repaid_on');
            $table->string('note', 200)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['cash_advance_id', 'payslip_id']);
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->foreignId('payslip_id')->nullable()->after('note')->constrained()->restrictOnDelete();
        });

        Schema::table('overtime_candidates', function (Blueprint $table) {
            $table->foreignId('payslip_id')->nullable()->after('minutes')->constrained()->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('overtime_candidates', fn (Blueprint $table) => $table->dropConstrainedForeignId('payslip_id'));
        Schema::table('attendances', fn (Blueprint $table) => $table->dropConstrainedForeignId('payslip_id'));
        Schema::dropIfExists('cash_advance_repayments');
        Schema::dropIfExists('payslip_lines');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('cash_advances');
        Schema::dropIfExists('holidays');
    }
};
