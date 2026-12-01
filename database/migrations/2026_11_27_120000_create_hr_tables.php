<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The HR and Projects domains of the Filament demo, column for column, under an `hr_` prefix (the
 * demo's own models live in one HR namespace, and the playground already has `projects` and
 * `tasks`), so each foreign key names its table where the demo's infers it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('hr_departments')->cascadeOnDelete();
            // NOCASE on names and titles: the demo's MySQL sorts them ignoring case, SQLite compares bytes.
            $table->string('name')->collation('NOCASE');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->decimal('budget', 12, 2)->default(0);
            $table->integer('headcount_limit')->default(0);
            $table->string('color')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained('hr_departments')->nullOnDelete();
            $table->string('name')->collation('NOCASE');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->date('hire_date');
            $table->string('job_title');
            $table->string('employment_type')->default('full_time');
            $table->decimal('salary', 10, 2)->nullable();
            $table->decimal('hourly_rate', 8, 2)->nullable();
            $table->string('team_color')->nullable();
            $table->json('skills')->nullable();
            $table->json('metadata')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('hr_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('approver_id')->nullable()->constrained('hr_employees')->nullOnDelete();
            $table->string('type');
            $table->string('status')->default('pending');
            $table->date('start_date');
            $table->date('end_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->decimal('days_requested', 4, 1);
            $table->text('reason');
            $table->text('reviewer_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained('hr_departments')->nullOnDelete();
            $table->string('name')->collation('NOCASE');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('color')->nullable();
            $table->string('status')->default('planning');
            $table->string('priority')->default('medium');
            $table->decimal('budget', 12, 2)->default(0);
            $table->decimal('spent', 12, 2)->default(0);
            $table->decimal('estimated_hours', 8, 1)->default(0);
            $table->decimal('actual_hours', 8, 1)->default(0);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->json('plan')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('hr_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('hr_projects')->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('hr_employees')->nullOnDelete();
            $table->string('title')->collation('NOCASE');
            $table->text('description')->nullable();
            $table->string('status')->default('backlog');
            $table->string('priority')->default('medium');
            $table->decimal('estimated_hours', 6, 1)->nullable();
            $table->decimal('actual_hours', 6, 1)->default(0);
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('labels')->nullable();
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('hr_timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('hr_tasks')->nullOnDelete();
            $table->foreignId('project_id')->constrained('hr_projects')->cascadeOnDelete();
            $table->date('date');
            $table->decimal('hours', 4, 1);
            $table->integer('minutes')->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_billable')->default(true);
            $table->decimal('hourly_rate', 8, 2)->default(0);
            $table->decimal('total_cost', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('hr_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('hr_projects')->nullOnDelete();
            $table->string('expense_number')->unique();
            $table->string('status')->default('draft');
            $table->string('category');
            $table->text('description');
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->string('currency')->default('USD');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('hr_employees')->nullOnDelete();
            $table->string('receipt_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_expense_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained('hr_expenses')->cascadeOnDelete();
            $table->string('description');
            $table->decimal('amount', 10, 2);
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price', 10, 2);
            $table->date('date');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['hr_expense_lines', 'hr_expenses', 'hr_timesheets', 'hr_tasks', 'hr_projects', 'hr_leave_requests', 'hr_employees', 'hr_departments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
