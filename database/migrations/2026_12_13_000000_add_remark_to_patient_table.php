<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 患者基本信息增加“备注”，用于记录无法归入固定字段的补充信息。
// 未填写时保存为空字符串，与 patient 表其他文本字段的约定保持一致。
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('patient') || Schema::hasColumn('patient', 'remark')) {
            return;
        }

        Schema::table('patient', function (Blueprint $table): void {
            $table->text('remark')->nullable()->comment('备注')->after('linkrel3');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('patient') || ! Schema::hasColumn('patient', 'remark')) {
            return;
        }

        Schema::table('patient', function (Blueprint $table): void {
            $table->dropColumn('remark');
        });
    }
};
