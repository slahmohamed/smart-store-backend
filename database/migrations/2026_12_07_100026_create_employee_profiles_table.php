<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل إنشاء جدول ملفات الموظفين (employee_profiles)
 * يرتبط بعلاقة واحد-لواحد مع جدول المستخدمين (users) مع عزل كامل على مستوى المتجر (store_id)
 * لتخزين البيانات الشخصية الكاملة، بيانات الهوية أو الجواز وتاريخ انتهائها، الصور، والراتب الأساسي.
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل وإنشاء جدول employee_profiles
     */
    public function up(): void
    {
        Schema::create('employee_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();

            // البيانات الشخصية الأساسية
            $table->string('full_name', 180);
            $table->string('gender', 20)->default('male'); // male | female
            $table->string('phone', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->unsignedSmallInteger('age')->nullable();
            $table->string('personal_photo_path', 255)->nullable();

            // بيانات إثبات الهوية (الرقم الوطني أو جواز السفر) وتاريخ انتهاء الصلاحية
            $table->string('id_type', 30)->nullable(); // national_id | passport
            $table->string('id_number', 80)->nullable();
            $table->date('id_expiry_date')->nullable();
            $table->string('id_photo_path', 255)->nullable();

            // الراتب الشهري الأساسي بدقة مالية
            $table->decimal('base_salary', 15, 2)->default(0);

            $table->timestamps();

            $table->index(['store_id', 'user_id']);
        });
    }

    /**
     * التراجع عن الترحيل وحذف الجدول
     */
    public function down(): void
    {
        Schema::dropIfExists('employee_profiles');
    }
};
